<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AssetStockInFormItem;
use App\Models\Category;
use App\Models\Company;
use App\Models\Location;
use App\Models\Statuslabel;
use App\Models\Supplier;
use Carbon\Carbon;
use League\Csv\Reader;

/**
 * 资产入库 CSV 解析器。
 *
 * 模板列与「单个资产入库」表单的字段名、顺序保持一致：资产号、序列号、
 * 设备类型、型号、状态为必填列（表头带「（必填）」标记），其余列均可留空。
 * 逐行做字典匹配与唯一性校验，任一行有误时由调用方拒绝整单，
 * 避免脏数据进入审批环节。图片与型号自定义字段不支持 CSV 导入。
 */
class AssetStockInCsvParser
{
    /** 单次导入最大行数。 */
    public const MAX_ROWS = 500;

    /**
     * 表头别名：规范化字段 => 可识别的表头写法（中英兼容）。
     * 匹配前会先剥离「（必填）」「*」等标记。
     *
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'asset_tag' => ['资产号', '资产标签', '资产编号', 'asset_tag', 'asset tag'],
        'serial' => ['序列号', 'serial', 'sn'],
        'category' => ['设备类型', '资产分类', '分类', 'category'],
        'model' => ['型号', '资产型号', '型号名称', 'model'],
        'status' => ['状态', '状态标签', 'status', 'status label'],
        'assigned_user' => ['领用人', '使用人', '领用人员', 'assigned_to', 'assigned user'],
        'name' => ['资产名称', '名称', 'name'],
        'company' => ['所属公司', '公司', 'company'],
        'current_location' => ['位置', '当前位置', 'current_location', 'current location'],
        'location' => ['默认位置', '位置', '存放位置', 'location', 'rtd_location'],
        'requestable' => ['可申领', '是否可申领', 'requestable'],
        'byod' => ['自带设备', 'byod'],
        'notes' => ['备注', 'notes'],
        'order_number' => ['采购订单号', '订单号', 'order_number'],
        'purchase_date' => ['采购日期', 'purchase_date', 'purchase date'],
        'purchase_cost' => ['采购成本', '采购价格', 'purchase_cost', 'purchase cost'],
        'supplier' => ['供应商', 'supplier'],
        'warranty_months' => ['保修月数', '保修时长', 'warranty_months'],
        'asset_eol_date' => ['报废期限', '报废期限（eol）', 'eol', 'asset_eol_date'],
        'next_audit_date' => ['下次盘点日期', '下次盘点', 'next_audit_date'],
        'expected_checkin' => ['预计归还日期', '预计归还', 'expected_checkin'],
    ];

    /** 必填列（与单个入库表单一致）。 */
    private const REQUIRED_FIELDS = ['asset_tag', 'serial', 'category', 'model', 'status'];

    /**
     * 字典查询缓存：大批量导入时避免每行重复查询相同的分类/型号/状态/用户等。
     *
     * @var array<string, mixed>
     */
    private array $dictCache = [];

    /**
     * 读取或写入字典缓存（可缓存 null 结果）。
     */
    private function cached(string $key, callable $resolver): mixed
    {
        if (! array_key_exists($key, $this->dictCache)) {
            $this->dictCache[$key] = $resolver();
        }

        return $this->dictCache[$key];
    }

    /**
     * CSV 模板表头：顺序与单个入库表单一致，必选项带标记。
     *
     * @return array<int, string>
     */
    public function templateHeaders(): array
    {
        return [
            '资产号（必填）',
            '序列号（必填）',
            '设备类型（必填）',
            '型号（必填）',
            '状态（必填）',
            '领用人',
            '位置',
            '资产名称',
            '所属公司',
            '默认位置',
            '可申领',
            '自带设备',
            '备注',
            '采购订单号',
            '采购日期',
            '采购成本',
            '供应商',
            '保修月数',
            '报废期限',
            '下次盘点日期',
            '预计归还日期',
        ];
    }

    /**
     * 解析 CSV 文件（表头自动映射，兼容固定模板直接上传）。
     *
     * @return array{rows: array<int, array<string, mixed>>, errors: array<int, string>}
     */
    public function parse(string $path, ?int $excludeFormId = null): array
    {
        try {
            [$headers, $records] = $this->readRecords($path);
        } catch (\Throwable $e) {
            return ['rows' => [], 'errors' => [0 => $e->getMessage()]];
        }

        // 自动映射（列索引 => 字段），与手动映射共用同一套行解析
        $mapping = [];

        foreach ($headers as $index => $header) {
            $field = $this->detectField($header);

            if ($field !== '' && ! in_array($field, $mapping, true)) {
                $mapping[$index] = $field;
            }
        }

        $missing = array_diff(self::REQUIRED_FIELDS, array_values($mapping));

        if ($missing !== []) {
            $labels = array_map(fn (string $field): string => self::HEADER_ALIASES[$field][0], $missing);

            return ['rows' => [], 'errors' => [0 => '文件缺少必需列：'.implode('、', $labels).'。请使用最新模板。']];
        }

        return $this->parseRecords($records, $headers, $mapping, $excludeFormId);
    }

    /**
     * 上传预览：返回原始表头、前 N 行数据与自动识别的映射建议（列索引 => 字段）。
     *
     * @return array{headers: array<int, string>, rows: array<int, array<string, string>>, mapping: array<int, string>}
     */
    public function preview(string $path, int $limit = 5): array
    {
        [$headers, $records] = $this->readRecords($path);

        $mapping = [];

        foreach ($headers as $index => $header) {
            $field = $this->detectField($header);

            if ($field !== '' && ! in_array($field, $mapping, true)) {
                $mapping[$index] = $field;
            } else {
                $mapping[$index] = '';
            }
        }

        return [
            'headers' => $headers,
            'rows' => array_slice($records, 0, $limit),
            'mapping' => $mapping,
        ];
    }

    /**
     * 按手动映射解析 CSV（映射向导提交）。
     *
     * @param  array<int|string, string>  $mapping  列索引 => 字段 key，空字符串表示忽略该列
     * @return array{rows: array<int, array<string, mixed>>, errors: array<int, string>}
     */
    public function parseWithMapping(string $path, array $mapping, ?int $excludeFormId = null): array
    {
        try {
            [$headers, $records] = $this->readRecords($path);
        } catch (\Throwable $e) {
            return ['rows' => [], 'errors' => [0 => $e->getMessage()]];
        }

        $mapping = array_filter($mapping, fn ($field): bool => is_string($field) && $field !== '');

        $missing = array_diff(self::REQUIRED_FIELDS, array_values($mapping));

        if ($missing !== []) {
            $labels = array_map(fn (string $field): string => self::HEADER_ALIASES[$field][0], $missing);

            return ['rows' => [], 'errors' => [0 => '必填字段未映射：'.implode('、', $labels).'。请在映射页为对应列选择字段。']];
        }

        return $this->parseRecords($records, $headers, $mapping, $excludeFormId);
    }

    /**
     * 读取 CSV：编码归一、去 BOM，返回原始表头与记录集。
     *
     * @return array{0: array<int, string>, 1: array<int, array<string, string>>}
     */
    private function readRecords(string $path): array
    {
        $contents = @file_get_contents($path);

        if ($contents === false || trim($contents) === '') {
            // 给出可操作的具体原因，便于网页端直接展示
            $reason = match (true) {
                ! is_file($path) => '服务器上找不到上传文件（暂存目录不可写或上传未成功）',
                ! is_readable($path) => '上传文件不可读（服务器目录权限不足）',
                default => '文件内容为空',
            };

            throw new \InvalidArgumentException('上传文件读取失败：'.$reason.'。');
        }

        if (! mb_check_encoding($contents, 'UTF-8')) {
            // 中文 Windows / Excel 导出的 CSV 多为 GBK / GB18030，
            // ForceUTF8 只会按 Latin-1 处理会产生乱码，这里显式按 GB18030 转换
            $encoding = mb_detect_encoding($contents, ['GB18030', 'Windows-1252'], true) ?: 'GB18030';
            $contents = mb_convert_encoding($contents, 'UTF-8', $encoding);
        }

        $contents = $this->stripBom($contents);

        try {
            $csv = Reader::createFromString($contents);
            $csv->setHeaderOffset(0);

            $headers = array_map(fn ($header): string => trim($this->stripBom((string) $header)), $csv->getHeader());
            $records = iterator_to_array($csv->getRecords(), false);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('CSV 解析失败：'.$e->getMessage(), 0, $e);
        }

        return [$headers, $records];
    }

    /**
     * 行解析公共逻辑：按「列索引 => 字段」取值并逐行校验。
     *
     * @param  array<int, array<string, string>>  $records
     * @param  array<int, string>  $headers
     * @param  array<int|string, string>  $mapping
     * @return array{rows: array<int, array<string, mixed>>, errors: array<int, string>}
     */
    private function parseRecords(array $records, array $headers, array $mapping, ?int $excludeFormId): array
    {
        if (count($records) > self::MAX_ROWS) {
            return ['rows' => [], 'errors' => [0 => sprintf('单次最多导入 %d 行，请拆分文件后重试。', self::MAX_ROWS)]];
        }

        $rows = [];
        $errors = [];
        $seenTags = [];
        $seenSerials = [];

        foreach ($records as $offset => $record) {
            $line = (int) $offset + 2;
            // 未映射的列统一补空字符串，避免可选列缺失时报未定义索引
            $values = array_fill_keys(array_keys(self::HEADER_ALIASES), '');

            foreach ($mapping as $index => $field) {
                if ($field === '' || ! isset(self::HEADER_ALIASES[$field])) {
                    continue;
                }

                $headerText = $headers[(int) $index] ?? null;

                if ($headerText === null) {
                    continue;
                }

                $values[$field] = trim((string) ($record[$headerText] ?? ''));
            }

            if (implode('', $values) === '') {
                continue;
            }

            $row = $this->normalizeRow($line, $values, $seenTags, $seenSerials, $excludeFormId);

            if ($row['error_message'] !== null) {
                $errors[$line] = $row['error_message'];
            }

            $rows[] = $row;
        }

        if ($rows === []) {
            return ['rows' => [], 'errors' => [0 => '文件中没有可导入的数据行。']];
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * 识别单个表头对应的字段 key，无法识别返回空字符串。
     */
    private function detectField(string $column): string
    {
        $normalized = trim((string) preg_replace('/[（(]\s*必填\s*[）)]|\*/u', '', trim($this->stripBom($column))));

        foreach (self::HEADER_ALIASES as $field => $aliases) {
            foreach ($aliases as $alias) {
                if (mb_strtolower($normalized) === mb_strtolower($alias)) {
                    return $field;
                }
            }
        }

        return '';
    }

    /**
     * 单行规范化 + 校验。必填列缺失/无法匹配即行级报错，可选列留空跳过。
     *
     * @param  array<string, string>  $values
     * @param  array<string, int>  $seenTags
     * @param  array<string, int>  $seenSerials
     * @return array<string, mixed>
     */
    private function normalizeRow(int $line, array $values, array &$seenTags, array &$seenSerials, ?int $excludeFormId): array
    {
        $problems = [];

        // 资产号：必填 + 文件内唯一 + 系统内唯一（含待审批单据）
        $assetTag = $values['asset_tag'];

        if ($assetTag === '') {
            $problems[] = '资产号不能为空';
        } elseif (mb_strlen($assetTag) > 191) {
            $problems[] = '资产号长度不能超过 191 个字符';
        } elseif (isset($seenTags[$assetTag])) {
            $problems[] = sprintf('资产号「%s」在文件内重复（第 %d 行已出现）', $assetTag, $seenTags[$assetTag]);
        } else {
            $seenTags[$assetTag] = $line;

            if (Asset::query()->where('asset_tag', $assetTag)->exists()) {
                $problems[] = sprintf('资产号「%s」已存在', $assetTag);
            } elseif ($this->pendingTagExists($assetTag, $excludeFormId)) {
                $problems[] = sprintf('资产号「%s」已在待审批的入库申请中', $assetTag);
            }
        }

        // 序列号：必填 + 文件内唯一 + 系统内唯一
        $serial = $values['serial'];

        if ($serial === '') {
            $problems[] = '序列号不能为空';
        } elseif (mb_strlen($serial) > 191) {
            $problems[] = '序列号长度不能超过 191 个字符';
        } elseif (isset($seenSerials[$serial])) {
            $problems[] = sprintf('序列号「%s」在文件内重复（第 %d 行已出现）', $serial, $seenSerials[$serial]);
        } else {
            $seenSerials[$serial] = $line;

            if (Asset::query()->where('serial', $serial)->exists()) {
                $problems[] = sprintf('序列号「%s」已存在', $serial);
            }
        }

        // 设备类型：必填，按名称匹配；不存在时按导入值自动创建（放开字典限制）
        $category = null;
        $categoryName = $values['category'];

        if ($categoryName === '') {
            $problems[] = '设备类型不能为空';
        } else {
            $category = $this->cached('category:'.mb_strtolower($categoryName), function () use ($categoryName) {
                return Category::query()
                    ->where('category_type', 'asset')
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($categoryName)])
                    ->first()
                    ?? Category::create([
                        'name' => $categoryName,
                        'category_type' => 'asset',
                        'created_by' => auth()->id(),
                    ]);
            });
        }

        // 型号：必填；不存在时自动创建并归属当行设备类型，已存在则校验分类归属
        $modelName = $values['model'];
        $model = null;

        if ($modelName === '') {
            $problems[] = '型号不能为空';
        } else {
            $model = $this->findModel($modelName);

            if (! $model && $category) {
                $model = AssetModel::create([
                    'name' => $modelName,
                    'category_id' => $category->id,
                    'created_by' => auth()->id(),
                ]);

                // 新型号写入缓存，避免后续同名行重复创建
                $this->dictCache['model:'.mb_strtolower($modelName)] = $model;
            }

            if ($model && $category && (int) $model->category_id !== (int) $category->id) {
                $problems[] = sprintf('型号「%s」不属于设备类型「%s」', $modelName, $categoryName);
            }
        }

        // 状态：必填。先按完整名称匹配，再兼容「已领用 已分配」这类「标签 + 说明」写法（取首个词）
        $status = null;
        $statusName = $values['status'];

        if ($statusName === '') {
            $problems[] = '状态不能为空';
        } else {
            $status = $this->findStatusLabel($statusName);

            if (! $status) {
                $problems[] = sprintf('状态标签「%s」不存在', $statusName);
            }
        }

        // 以下为可选列，留空即跳过
        $company = null;

        if ($values['company'] !== '') {
            $company = Company::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($values['company'])])
                ->first();

            if (! $company) {
                $problems[] = sprintf('所属公司「%s」不存在', $values['company']);
            }
        }

        $currentLocation = $this->findLocation($values['current_location'], '位置', $problems);
        $location = $this->findLocation($values['location'], '默认位置', $problems);
        $supplier = $this->findSupplier($values['supplier'], $problems);

        // 领用人：可选。支持「姓名 (员工号)」格式，找不到时按员工号自动创建用户
        $assignee = null;

        if ($values['assigned_user'] !== '') {
            $assignee = $this->cached('user:'.$values['assigned_user'], fn () => $this->findOrCreateAssignee($values['assigned_user']));

            if (! $assignee) {
                $problems[] = sprintf('领用人「%s」不存在且无法自动创建（缺少员工号）', $values['assigned_user']);
            }
        }

        $purchaseDate = $this->optionalDate($values['purchase_date'], '采购日期', $problems);
        $eolDate = $this->optionalDate($values['asset_eol_date'], '报废期限', $problems);
        $nextAuditDate = $this->optionalDate($values['next_audit_date'], '下次盘点日期', $problems);
        $expectedCheckin = $this->optionalDate($values['expected_checkin'], '预计归还日期', $problems);

        $purchaseCost = null;

        if ($values['purchase_cost'] !== '') {
            $rawCost = str_replace(['¥', '￥', ',', ' ', '元'], '', $values['purchase_cost']);

            if (! is_numeric($rawCost) || (float) $rawCost < 0) {
                $problems[] = sprintf('采购成本「%s」不是有效金额', $values['purchase_cost']);
            } else {
                $purchaseCost = number_format((float) $rawCost, 2, '.', '');
            }
        }

        $warrantyMonths = null;

        if ($values['warranty_months'] !== '') {
            if (! ctype_digit($values['warranty_months']) || (int) $values['warranty_months'] > 999) {
                $problems[] = sprintf('保修月数「%s」不是有效整数（0-999）', $values['warranty_months']);
            } else {
                $warrantyMonths = (int) $values['warranty_months'];
            }
        }

        return [
            'row_number' => $line,
            'asset_tag' => $assetTag,
            'name' => $values['name'] !== '' ? $values['name'] : null,
            'model_id' => $model?->id,
            'model_name' => $model?->name ?? ($modelName !== '' ? $modelName : null),
            'category_id' => $category?->id,
            'category_name' => $category?->name ?? ($categoryName !== '' ? $categoryName : null),
            'status_id' => $status?->id,
            'status_name' => $status?->name ?? ($statusName !== '' ? $statusName : null),
            'serial' => $serial !== '' ? $serial : null,
            'purchase_cost' => $purchaseCost,
            'purchase_date' => $purchaseDate,
            'supplier_id' => $supplier?->id,
            'supplier_name' => $supplier?->name ?? ($values['supplier'] !== '' ? $values['supplier'] : null),
            'rtd_location_id' => $location?->id,
            'location_name' => $location?->name ?? ($values['location'] !== '' ? $values['location'] : null),
            'location_id' => $currentLocation?->id,
            'current_location_name' => $currentLocation?->name ?? ($values['current_location'] !== '' ? $values['current_location'] : null),
            'order_number' => $values['order_number'] !== '' ? $values['order_number'] : null,
            'warranty_months' => $warrantyMonths,
            'asset_eol_date' => $eolDate,
            'expected_checkin' => $expectedCheckin,
            'next_audit_date' => $nextAuditDate,
            'requestable' => $this->parseBool($values['requestable'], '可申领', $problems),
            'byod' => $this->parseBool($values['byod'], '自带设备', $problems),
            'assigned_to' => $assignee?->id,
            'assigned_user_name' => $assignee?->name ?? ($values['assigned_user'] !== '' ? $values['assigned_user'] : null),
            'notes' => $values['notes'] !== '' ? $values['notes'] : null,
            'error_message' => $problems === [] ? null : implode('；', $problems),
        ];
    }

    private function findModel(string $name): ?AssetModel
    {
        return $this->cached('model:'.mb_strtolower($name), fn () => AssetModel::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->orderBy('id')
            ->first());
    }

    /**
     * 状态标签匹配：先按完整名称，再兼容「已领用 已分配」这类写法取首个词。
     */
    private function findStatusLabel(string $value): ?Statuslabel
    {
        return $this->cached('status:'.mb_strtolower($value), function () use ($value): ?Statuslabel {
            $status = Statuslabel::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($value)])
                ->first();

            if ($status) {
                return $status;
            }

            $firstWord = preg_split('/\s+/u', $value)[0] ?? $value;

            if ($firstWord !== $value) {
                return Statuslabel::query()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($firstWord)])
                    ->first();
            }

            return null;
        });
    }

    /**
     * 领用人匹配或自动创建。
     *
     * 支持「佳岚 李 (9900001)」格式：括号内为员工号，优先按 employee_num /
     * username 匹配；都不存在时以员工号为 username 自动创建用户，
     * 姓名按「名 姓」拆分（与系统导出的显示格式一致）。
     * 没有员工号且匹配不到时返回 null，由调用方记行级错误。
     */
    private function findOrCreateAssignee(string $raw): ?\App\Models\User
    {
        $displayName = $raw;
        $code = null;

        if (preg_match('/^(.*?)\s*[（(]([^）)]*)[）)]\s*$/u', $raw, $matches)) {
            $displayName = trim($matches[1]);
            $code = trim($matches[2]);
        }

        if ($code !== null && $code !== '') {
            $user = \App\Models\User::query()
                ->where('employee_num', $code)
                ->orWhere('username', $code)
                ->first();

            if ($user) {
                return $user;
            }
        }

        $lower = mb_strtolower($displayName);
        $user = \App\Models\User::query()
            ->where(function ($query) use ($lower): void {
                $query->whereRaw('LOWER(username) = ?', [$lower])
                    ->orWhereRaw('LOWER(email) = ?', [$lower])
                    ->orWhereRaw('LOWER(first_name) = ?', [$lower])
                    ->orWhereRaw('LOWER(last_name) = ?', [$lower])
                    ->orWhereRaw("LOWER(CONCAT_WS(' ', first_name, last_name)) = ?", [$lower]);
            })
            ->first();

        if ($user) {
            return $user;
        }

        if ($code === null || $code === '') {
            return null;
        }

        // 自动创建：员工号作为登录用户名与员工编号，姓名按「名 姓」拆分
        $parts = preg_split('/\s+/u', $displayName) ?: [];
        $lastName = count($parts) > 1 ? array_pop($parts) : '';
        $firstName = implode(' ', $parts);

        if ($firstName === '') {
            $firstName = $code;
        }

        return \App\Models\User::create([
            'username' => $code,
            'employee_num' => $code,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(16)),
            'activated' => 1,
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * @param  array<int, string>  $problems
     */
    private function findLocation(string $name, string $label, array &$problems): ?Location
    {
        if ($name === '') {
            return null;
        }

        $location = Location::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if (! $location) {
            $problems[] = sprintf('%s「%s」不存在', $label, $name);
        }

        return $location;
    }

    /**
     * @param  array<int, string>  $problems
     */
    private function findSupplier(string $name, array &$problems): ?Supplier
    {
        if ($name === '') {
            return null;
        }

        $supplier = Supplier::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if (! $supplier) {
            $problems[] = sprintf('供应商「%s」不存在', $name);
        }

        return $supplier;
    }

    /**
     * 可选日期列：留空返回 null，格式无法识别时记录行级错误。
     *
     * @param  array<int, string>  $problems
     */
    private function optionalDate(string $value, string $label, array &$problems): ?string
    {
        if ($value === '') {
            return null;
        }

        $date = $this->parseDate($value);

        if ($date === null) {
            $problems[] = sprintf('%s「%s」格式无法识别（建议 YYYY-MM-DD）', $label, $value);
        }

        return $date;
    }

    /**
     * 是/否列：留空按「否」处理。
     *
     * @param  array<int, string>  $problems
     */
    private function parseBool(string $value, string $label, array &$problems): int
    {
        if ($value === '') {
            return 0;
        }

        $normalized = mb_strtolower($value);

        if (in_array($normalized, ['1', '是', 'y', 'yes', 'true'], true)) {
            return 1;
        }

        if (in_array($normalized, ['0', '否', 'n', 'no', 'false'], true)) {
            return 0;
        }

        $problems[] = sprintf('%s「%s」无法识别（请填 是/否，留空为否）', $label, $value);

        return 0;
    }

    /**
     * 资产号是否已被待审批（含已退回待修改）的入库单占用。
     */
    private function pendingTagExists(string $assetTag, ?int $excludeFormId): bool
    {
        return AssetStockInFormItem::query()
            ->where('asset_tag', $assetTag)
            ->when(! is_null($excludeFormId), fn ($query) => $query->where('asset_stock_in_form_id', '!=', $excludeFormId))
            ->whereHas('form', function ($query): void {
                $query->whereIn('status', ['submitted', 'viewed', 'returned']);
            })
            ->exists();
    }

    private function parseDate(string $value): ?string
    {
        $normalized = str_replace(['/', '.', '年', '月', '日'], '-', $value);
        $normalized = trim($normalized, '-');

        try {
            return Carbon::parse($normalized)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function stripBom(string $value): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
    }
}

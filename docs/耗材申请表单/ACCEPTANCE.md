# 耗材申请表单 · 验收记录（ACCEPTANCE）

> 部署环境：NAS `192.168.109.128:8000`（容器 `snipeit-app`）｜ 验收设备：Android 模拟器 `snipeit-api34`

## 任务完成记录

### DB-1 建表迁移 ✅
- 产出：`database/migrations/2026_12_10_000001_create_consumable_request_forms_table.php`
- 容器内 `php artisan migrate --force`：`DONE`（105ms）

### BE-1 模型 + 枚举 ✅
- `app/Models/ConsumableRequestForm.php`、`app/Enums/ConsumableRequestFormState.php`

### BE-2 七个 Action ✅
- `app/Actions/ConsumableRequestForm/`（Submit/View/Assign/Sign/Approve/Return/Reject）

### BE-3 API ✅
- `ConsumableRequestFormController` + `ConsumableRequestFormsTransformer` + `routes/api.php` 12 个端点
- `show` 对审批人（非申请人）开放读取，避免审批 403

### WEB-1 Web 审批中心 ✅
- `Approvals\ApprovalController`（consumables / showConsumableRequestForm / consumableRequestFormAction）
- `resources/views/approvals/consumables.blade.php`、`consumable-request-form-detail.blade.php`
- 路由 `approvals.consumable-request-forms.show|action`
- php -l 全部通过；页面渲染待登录后人工确认

### APP-1~3 App 端 ✅
- `SnipeItApi` 新增 11 个方法；`ConsumableRequestFormActivity`、`ConsumableApprovalActivity` + 布局；申请/审批入口接线；Manifest 注册
- `assembleDebug` BUILD SUCCESSFUL

## 字段映射修订（2026-12-11）

> 2026-12-10 的 App 端到端结果仅证明旧字段方案的流程可运行；其中资产分类、`models` 型号和申请人「型号（选填）」均被本次修订取代，不作为新字段映射的验收证据。

- 「办公地点」→「耗材使用地点」，「申请设备类型」→「申请耗材类型」。
- 申请类型改为耗材分类（`categories.category_type='consumable'`，对应 `consumables.category_id`），服务端拒绝资产分类。
- 删除申请人型号字段及 `requested_model_*` 列；新增字段对齐迁移。
- 管理员分配改为耗材条目 `consumables.id/name`，数据库列为 `assigned_consumable_*`，API 响应为 `consumable_id/consumable_name/quantity`。
- 新增 `tests/Feature/Requests/Api/ConsumableRequestFormTest.php` 4 个回归用例；本机缺少 `vendor`，PHPUnit 尚待可运行环境执行。
- 后续 App 操作验收由用户自行完成，不再由 Agent 代替执行。

### 修订验证结果

| 检查项 | 结果 |
| :--- | :--- |
| 本地 PHP 语法 | ✅ 9 个相关 PHP 文件（含迁移与测试）全部通过 |
| NAS 部署与迁移 | ✅ `2026_12_11_000001_align_consumable_request_forms_with_consumables` 执行成功（119.29ms） |
| 数据库字段 | ✅ 4 个旧型号列均不存在，`assigned_consumable_id/name` 均存在 |
| 表单选项 | ✅ 控制器实际返回 7 个耗材分类、5 个耗材条目；不含 `models`，分类均为 `consumable` 类型 |
| 分配与 Transformer | ✅ 使用真实耗材 ID 1 验证，保存名称与 `consumables.name` 一致；响应无 `requested_model`，`assigned.consumable_id/name` 正确 |
| 测试数据回退 | ✅ `HCSQ20261210001` 已 `forceDelete`，`withTrashed()` 复查数量为 0；未改动其他单据、耗材条目或库存 |
| Android 构建 | ✅ `:app:assembleDebug` BUILD SUCCESSFUL；版本 `0.4.22 (25)`，APK 7,023,880 bytes，SHA256 `A061A109BDBFDCBE1C26578954CDF400EB3380C2B27C1929B682C25C504E8B18` |
| 服务可用性 | ✅ 缓存清理、容器重启完成，`/login` 返回 HTTP 200 |
| PHPUnit / Pint | ⏸️ 本机无 `vendor`，NAS 生产容器也未安装对应可执行文件；4 个回归用例待 CI/开发环境执行，未宣称通过 |

### 修订前端到端验收（App，2026-12-10，历史记录）

| 步骤 | 结果 |
| :--- | :--- |
| 申请人填写（信息自动带出 + 类型预填 + 数量 2 / 回收 1）提交 | ✅ 生成 `HCSQ20261210001`，状态「已提交（待查看）」 |
| 管理员查看 | ✅ 状态 → 已查看（待分配） |
| 管理员分配（Panasonic 360 × 2） | ✅ 状态 → 已分配（待签字），列表显示分配明细 |
| 申请人手写签名保存 | ✅ 状态 → 已签字（待终审） |
| 管理员终审通过 | ✅ 待办清空，状态 → 已发放 |
| 异常检查 | ✅ 全程无崩溃、无 500 |

## 遗留 / 待人工确认

1. Web 端「审批 → 耗材」列表与详情（含分配/终审）需登录后人工点击确认。
2. 「回收数量」输入框 hint 本次改为「回收的旧耗材数量」。
3. 测试单据 `HCSQ20261210001` 已彻底删除并复查不存在；未影响其他单据、耗材条目或库存。

## 二次修订（2026-12-11）

> App 0.4.22 与 Web 修订后，用户在 App / Web 两端验证发现以下问题，本轮一并修复并部署到 NAS。

### 修复清单

| # | 问题 | 修复 | 涉及文件 |
| :--- | :--- | :--- | :--- |
| 1 | Web 审批「耗材」分配下拉显示全部耗材，未按申请耗材类型筛选 | 控制器按 `requested_category_id` 过滤耗材选项；App 端 `ConsumableRequestFormActivity` / `ConsumableApprovalActivity` 同步按分类过滤下拉（该分类无耗材时给出提示） | `ApprovalController.php`、`ConsumableRequestFormActivity.kt`、`ConsumableApprovalActivity.kt` |
| 2 | 申请主页缺少耗材入口 | 顶部新增「耗材申请 / 耗材入库」双按钮，随 tab 切换显示（样式同资产申请/退还）；「耗材入库」先占位提示开发中 | `fragment_requests.xml`、`RequestsFragment.kt` |
| 3 | Web 审批「最近处理记录」显示申请人填写的申请数量 | 列头改为「分配数量」，值取 `assigned_quantity`（未分配的退回/拒绝单显示 `-`） | `approvals/consumables.blade.php` |
| 4 | 终审发放后耗材实际库存不减少 | `ApproveConsumableRequestFormAction` 在终审事务内按分配数量走原生耗材签出路径（锁行校验 `numRemaining` → 写 `consumables_users` 关联 → 事务外派发 `CheckoutableCheckedOut` 事件写 ActionLog）；库存不足抛 `InvalidArgumentException` 整体回滚，控制器映射 422 | `ApproveConsumableRequestFormAction.php` |
| 5 | 耗材库存列表字段名 | 「最少数量」→「预警阀值」，「剩余」→「库存」；仅改 Web 列表头（`ConsumablePresenter::dataTableLayout` 的 `title`），未改数据库字段与共享翻译键 | `ConsumablePresenter.php` |

### 部署与验证（NAS 2026-12-11）

| 检查项 | 结果 |
| :--- | :--- |
| 本地 PHP 语法 | ✅ `ApproveConsumableRequestFormAction.php`、`ConsumablePresenter.php` 通过 |
| 容器内语法 | ✅ 两个文件 `php -l` 通过 |
| 列表头生效 | ✅ 容器内 `ConsumablePresenter::dataTableLayout()` 实测 `min_amt=预警阀值`、`remaining=库存` |
| Action 加载 | ✅ `ApproveConsumableRequestFormAction` 类在容器内正常加载，无致命错误 |
| 缓存/重启 | ✅ `optimize:clear`（含 views）完成，`snipeit-app` 已重启 |
| Android 构建 | ✅ `:app:assembleDebug` 成功，版本 `0.4.23 (26)`，已覆盖安装到模拟器并启动 |
| App 安装核验 | ✅ 模拟器从 `0.4.21` 升至 `0.4.23`（此前界面未变化的根因是新 APK 未安装到设备） |

### 历史数据回补（2026-12-11）

本次修复前已终审发放的 2 张单据，旧代码未扣库存，经用户确认后回补签出记录（幂等：仅补缺失差额，事务包裹）：

| 单据 | 分配耗材 | 补写签出记录 | 回补前剩余 → 回补后剩余 |
| :--- | :--- | :--- | :--- |
| `HCSQ20261211001` | N705/P8中文加长色带（id=1） | 4 条 | 12 → 8 |
| `HCSQ20261211002` | CF287XC（HP 506dn）（id=11） | 2 条 | 5 → 3 |

回补写入 `consumables_users`（与原生耗材签出同表），`numRemaining = qty - numCheckedOut` 随之减少；未删除或改动其他单据、耗材条目。从本日起新发放的单据由代码自动扣减，无需手工处理。

### 待人工确认

1. Web 端「审批 → 耗材」最近处理记录列名与数值、耗材库存列表表头（预警阀值 / 库存）与库存数值，请登录后刷新确认。
2. 发起一张新耗材申请并终审发放，确认该耗材「库存」列实时减少（验证代码路径，区别于上方历史回补）。
3. 「耗材入库」按钮为占位，点击提示「耗材入库功能开发中」；正式入库功能需单独走需求分析/设计再开发。

## 四端统一流程验收（2026-12-12）

> 本节为最新验收记录；上方 2026-12-11 的待人工确认项保留作历史追溯。本轮服务端已验证新申请终审扣库存与库存不足回滚，但页面显示、设备触屏和浏览器点击仍按下方边界执行人工验收。

### 对齐结果

| 范围 | 验收结论 |
| :--- | :--- |
| 状态机 | ✅ 与资产统一：申请人仅 `draft/submitted/returned` 可编辑，`viewed` 后锁定，`assigned` 仅向前签字；`signed` 退回到 `assigned` 并清签名 |
| 退回/拒绝 | ✅ 审批员可将 `submitted/viewed/assigned` 退回到 `returned`，将 `signed` 退回到 `assigned`；`submitted/viewed/assigned/signed/returned` 均可拒绝；终态禁止再操作 |
| 分配 | ✅ 下拉与服务端 Assign Action 均强制 `requested_category_id` 分类；跨分类 ID 返回 422，状态与 `assigned_*` 不写入 |
| 权限 | ✅ App API 与 Web 审批统一使用 `consumables.create`，不再混用 `assets.create`；申请人、跨模块用户与审批员权限隔离 |
| 库存回写 | ✅ 只有 `signed → approved` 写 `consumables_users`；库存减少严格等于分配数量，回收数量不回补；重复终审不重复扣减，库存不足整体回滚 |
| 四端 | ✅ Android App、访客 H5、Web 审批与耗材 API 的可编辑、签字、退回、拒绝和终态规则已对齐；审批列表保留 `returned` 供拒绝关闭 |
| 验证 skill | ✅ `apply-flow-verify` 已将规则转为正向、逆向、权限、UI 一致性和清理用例，要求同时断言响应、数据库、签出记录与库存 |

### 构建、部署与事务冒烟

| 检查项 | 结果与证据 |
| :--- | :--- |
| PHP 语法 / Android 构建 | ✅ 本轮相关 PHP 与新增测试语法检查通过；`assembleDebug` 返回 `BUILD SUCCESSFUL`，本轮未重新安装或发布 APK |
| NAS 部署 | ✅ 15 个资产/耗材共用运行时文件部署成功，43 条 `request-form` 相关路由可见，Blade 编译、缓存清理和容器重启成功；见 [20261212-142333.log](../../storage/logs/remote/20261212-142333.log) |
| 状态机冒烟 | ✅ `STATE_MACHINE_SMOKE_PASS assertions=52` |
| 统一业务冒烟 | ✅ `BUSINESS_SMOKE_PASS assertions=118 run_id=f14255158 cleanup=PASS`；118 为资产与耗材共用脚本的最终累计断言数，不与 52 相加；见 [20261212-143345.log](../../storage/logs/remote/20261212-143345.log) |
| 耗材关键断言 | ✅ 完整申请到终审、退回重签、活跃/终态守卫、跨分类拒绝、权限隔离、库存减少 2、新增 2 条签出记录，以及库存不足时状态/库存/签出记录不变 |
| 清理 | ✅ 外层事务回滚并复核 `cleanup=PASS`，未保留本轮测试单、签出记录或库存变更 |
| PHPUnit / Pint | ⏸️ 本地无 `vendor/autoload.php`，NAS 生产容器缺少对应可执行文件，故未执行；不能将语法检查或事务冒烟记为 PHPUnit/Pint 通过 |

### 验证边界与待人工项

1. 冒烟在 Laravel 内直接调用状态、Action 与控制器；事件和通知使用 fake，数据库写入在事务中真实执行后回滚。它不是每个 HTTP 端点的完整网络/中间件测试，也不替代 UI 自动化。
2. Android 与访客 H5 的视觉、触屏签字、按钮点击，以及 Web 浏览器中的列表、详情和库存列显示仍需人工验收。
3. 「耗材入库」仍为占位功能，不属于本轮申请到发放流程对齐范围。

## Web 耗材二级目录与耗材记录页（2026-12-12）

> 在申请到发放流程对齐之后，完善 Web 端「耗材」导航结构并落地耗材记录页。已部署 NAS，路由与 Blade 编译通过；页面显示与人工点击待用户确认。

### 实现与验证

| # | 项 | 结果 | 证据 |
| :--- | :--- | :--- | :--- |
| 1 | 耗材菜单改二级目录（5 子项） | ✅ | `layouts/default.blade.php` 耗材由单级 li 改为 treeview；高亮判断覆盖 `consumables*`、`consumable-records*`、`consumable-stockin*`、`consumable-purchase*`、`consumable-report*` |
| 2 | 占位页（入库/采购申请/报表）可访问不 404 | ✅ | `Consumables\PlaceholderController` + `consumables/placeholder.blade.php`，3 条 GET 路由含面包屑 |
| 3 | 耗材记录页 3 个页签 | ✅ | `consumable-records/index.blade.php` 参照资产记录页；申请记录显示全部状态耗材申请单并按角色过滤，分页 30；采购/入库记录占位 |
| 4 | 详情「返回列表」按入口回跳 | ✅ | 详情页读 `return_to`（校验本站 URL），默认回耗材记录页；耗材记录页带当前完整 URL，审批中心耗材列表带 `approvals.consumables` |
| 5 | NAS 部署与编译 | ✅ | `optimize:clear` + `view:cache` 通过；`route:list` 确认 4 条新路由（`consumables.records`/`.stockin`/`.purchase`/`.report`）解析到对应控制器；日志 `storage/logs/remote/20261212-160822.log`、`20261212-161439.log` |
| 6 | PHPUnit / Pint | ⏸️ 未执行 | 本地无 `vendor`，NAS 生产容器缺可执行文件；本轮为视图/路由/控制器增量，沿用现有资产记录页模式 |

### 待人工确认

1. 左侧「耗材」菜单展开后二级项与高亮是否正确，占位页显示是否正常。
2. 「耗材记录 → 申请记录」列表是否正确显示耗材申请单，普通用户只看本人记录、管理员看全部。
3. 从耗材记录点「查看」→「返回列表」是否回到耗材记录页并保留 tab/分页；从审批中心耗材点查看是否仍回审批中心。


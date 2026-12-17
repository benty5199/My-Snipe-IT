# 验收记录 - 资产领用与退还表单化（ARF）

> 设计依据：[QUICK_SPEC.md](./QUICK_SPEC.md)
> 阶段：已部署；2026-12-12 四端统一流程与服务端验收见第七节，早期 Build 记录保留作追溯

## 一、环境说明（重要）

本地开发环境**无 `vendor/`、`无 `composer`、无 `.env`**，`php artisan` 不可用：

- 已完成：全部代码编写 + `php -l` 语法校验（0 失败）
- **已于 2026-12-09 部署到 NAS 并验证**：`migrate` 两表建成（`asset_request_forms` 24 列）、15 条 API 路由注册成功、`view:cache` Blade 编译通过、容器已重启。
- 早期实时 API 验证缺口已由后续迭代补齐；2026-12-12 统一状态机/权限/业务回写冒烟见第七节。

## 二、已完成任务

### Database Layer ✅

| 文件 | 说明 |
|---|---|
| `database/migrations/2026_12_09_000001_create_asset_request_forms_table.php` | 申请单表（含 company_id、签名 mediumText、软删、索引） |
| `database/migrations/2026_12_09_000002_create_asset_return_forms_table.php` | 退还单表（同上） |

### DAO Layer ✅

| 文件 | 说明 |
|---|---|
| `app/Enums/AssetRequestFormState.php` | 8 态枚举 + label/color/isTerminal/isEditableByApplicant/isAwaitingAdmin |
| `app/Enums/AssetReturnFormState.php` | 6 态枚举 |
| `app/Models/AssetRequestForm.php` | 模型 + 关系 + scope(forUser/awaitingAdmin/forCompany/approvedForAsset) + assertCanTransitionTo |
| `app/Models/AssetReturnForm.php` | 同上 |
| `database/factories/AssetRequestFormFactory.php` | 含 submitted/viewed/signed/approved/returned/rejected 状态 |
| `database/factories/AssetReturnFormFactory.php` | 含 submitted/viewed/approved/returned/rejected 状态 |

### Business Layer ✅

| 文件 | 说明 |
|---|---|
| `app/Exceptions/InvalidAssetFormTransition.php` | 非法流转异常（映射 409） |
| `app/Actions/AssetRequestForm/SubmitAssetRequestFormAction.php` | 草稿/退回 → 已提交 |
| `app/Actions/AssetRequestForm/ViewAssetRequestFormAction.php` | 已提交 → 已查看 |
| `app/Actions/AssetRequestForm/AssignAssetRequestFormAction.php` | 已查看 → 已分配（校验资产未签出，写快照） |
| `app/Actions/AssetRequestForm/SignAssetRequestFormAction.php` | 已分配 → 已签字 |
| `app/Actions/AssetRequestForm/ApproveAssetRequestFormAction.php` | 已签字 → 已发放 |
| `app/Actions/AssetRequestForm/ReturnAssetRequestFormAction.php` | 审批前段 → returned；signed → assigned 并清签名（理由必填） |
| `app/Actions/AssetRequestForm/RejectAssetRequestFormAction.php` | submitted/viewed/assigned/signed/returned → rejected（理由必填；终态除外） |
| `app/Actions/AssetReturnForm/SubmitAssetReturnFormAction.php` | 提交 |
| `app/Actions/AssetReturnForm/ViewAssetReturnFormAction.php` | 已提交 → 已查看 |
| `app/Actions/AssetReturnForm/ApproveAssetReturnFormAction.php` | 已查看 → 已回收（写 returned_at） |
| `app/Actions/AssetReturnForm/ReturnAssetReturnFormAction.php` | 退回 |
| `app/Actions/AssetReturnForm/RejectAssetReturnFormAction.php` | 拒绝 |

### API Layer ✅

| 文件 | 说明 |
|---|---|
| `app/Http/Transformers/AssetRequestFormsTransformer.php` | 列表不含签名，详情含 |
| `app/Http/Transformers/AssetReturnFormsTransformer.php` | 同上 |
| `app/Support/SignatureValidator.php` | base64 + ≤200KB + PNG/WEBP 魔数校验 |
| `app/Http/Controllers/Api/AssetRequestFormController.php` | index/formOptions/store/show/update/submit/sign/review/pendingCount |
| `app/Http/Controllers/Api/AssetReturnFormController.php` | index/returnableAssets/store/show/update/submit/review |
| `routes/api.php` | 新增 15 条路由（固定路径在 {id} 前） |

### Web Layer ✅（角标待补）

| 文件 | 说明 |
|---|---|
| `app/Http/Controllers/AssetHistoryController.php` | 资产领用/退还历史 |
| `app/Http/Controllers/AssetFormsTodoController.php` | 待办列表 |
| `resources/views/hardware/history.blade.php` | 历史视图（含签名缩略图） |
| `resources/views/asset-forms/todo.blade.php` | 待办视图 |
| `routes/web/hardware.php` | `hardware.history` 路由 |
| `routes/web.php` | `asset-forms.todo` 路由 |
| `resources/views/hardware/view.blade.php` | 资产详情页新增「领用/退还历史」按钮 |

### LANG ✅

`resources/lang/zh-CN/` 下 9 个文件、「资产标签」→「资产号」（保留 `label_logo_size` 的打印标签语义）；
App 端 `InventoryFragment.kt`、`dialog_draft_submit.xml`、`fragment_inventory.xml` 硬编码同步替换。

## 三、未完成 / 待验证

| 项 | 状态 | 说明 |
|---|---|---|
| MOB-1 申请页资产二级入口 | ✅ 已完成 | 资产 Tab 显示「资产申请/资产退还」两个按钮 |
| MOB-2 SignatureView 触屏签名 | ✅ 已完成 | 自绘 Canvas，导出 ≤600px PNG（>60KB 转 WebP），≤200KB |
| MOB-3 资产申请表单页 | ✅ 已完成 | 表单 + 下拉型号 + 提交 + 历史 + 签字对话框 |
| MOB-4 资产退还表单页 | ✅ 已完成 | 选择本人已领用资产自动带出型号/资产号/SN + 内嵌签名 + 提交 + 历史 |
| MOB-5 我的申请历史 | ✅ 已完成 | 申请页内历史列表 + 状态 + assigned 状态签字 |
| MOB-6 管理员待办角标 | ✅ 已完成 | 资产 Tab 的「资产申请」按钮显示待处理总数（如「资产申请（3）」） |
| Web 顶部导航待办红点 | 🔲 未开始 | WEB-2 角标部分 |
| NAS 迁移 + 测试 | ✅ 迁移通过 | 两表已建；`db:table` 因容器缺 intl 扩展无法格式化，但已确认 24 列 |
| API 实时请求实测 | 🔲 当轮未执行 | 早期 Build 缺口；2026-12-12 已完成事务内状态/Action/控制器冒烟，覆盖范围与边界见第七节 |

## 四、已知边界与技术债

1. **退还审核不自动 checkin**：`Asset` 无 `checkin()`，逻辑在控制器且副作用多；本轮只做表单状态核准 + 留痕，资产实际回收由管理员在资产页操作。
2. **枚举 label() 中文直出**：便于当前中文用户，后续如需国际化再迁移到 `trans()`。
3. **签名格式**：视图按 PNG/WEBP 魔数判断 MIME；客户端应尽量输出 PNG。
4. **FMCS**：`company_id` 已入库，审核时通过 `Company::isCurrentUserHasAccess()` 校验；列表未做公司过滤（仅本人数据）。
5. **api 参数名**：路由模型绑定使用 `{asset_request_form}` / `{asset_return_form}`，与 Laravel 默认一致。

## 五、下一步

1. 将变更同步到 NAS，执行 `php artisan migrate` 并验证表结构。
2. 在 NAS 跑语法/路由检查（`php artisan route:list`、`view:cache`）。
3. 完成后端 API 实测（state machine / 权限 / 签名校验）。
4. 再进入 App（MOB-1~6）开发。

## 六、迭代记录（表单预填 / 设备类型）

### 2026-12-09 表单自动预填 + 申请设备类型改为分类

**背景**：App 表单只能手输、未关联数据库；且「申请设备类型」应取资产分类而非型号。

| 项 | 变更 |
| :--- | :--- |
| 预填接口 | `GET /api/v1/asset-request-forms/my-profile` 返回部门/姓名/员工号/手机/办公地点 |
| 姓名顺序 | 改为「姓+名」，中文连写（张三），西文保留空格（Smith John） |
| 申请设备类型 | `form-options` 改为返回 `categories`（`category_type=asset`），新增 `requested_category_id` / `requested_category_name` |
| 数据库 | 新迁移 `2026_12_09_000003_add_category_to_asset_request_forms_table.php`；`requested_model_id` 改为可空（保留历史） |
| Web 标签 | 仅资产模块「分类」→「设备类型」（资产列表列、资产详情信息面板、领用/退还页），新增语言键 `general.device_type` |
| 遗留 | `requested_model_id` 历史数据仍保留；`requested_category_name` 为空时视图回退显示 `requested_model_name` |

**验证状态**：PHP 语法检查通过、Android `assembleDebug` 通过；NAS 迁移与端到端联调待执行。

### 2026-12-09 必填校验 + 审批后回写主数据（0.4.3）

| 项 | 变更 |
| :--- | :--- |
| 必填校验 | 部门名称/姓名/员工号/手机号/办公地点改为 `required`（后端校验 + App 提交前逐项提示） |
| 主数据回写 | `ApproveAssetRequestFormAction` 终审通过时：部门/办公地点按名称+公司查找，不存在则自动补建；再回写申请人 `department_id`/`location_id`/`employee_num`/`mobile` |
| 不处理项 | 姓名不拆分回写 `users.first_name`/`last_name`（表单只存合并姓名，避免拆错） |
| APK | 0.4.3 / versionCode 6，SHA256 `4AEB1406…42B40` |

### 2026-12-09 手机号 11 位校验 + 历史记录查看详情（0.4.4）

| 项 | 变更 |
| :--- | :--- |
| 手机号校验 | 后端 `digits:11`；App 提交前校验 11 位纯数字，不符合提示「手机号码必须为 11 位数字」 |
| 历史详情 | App 历史记录卡片可点击，弹窗展示完整申请单（状态/设备类型/申请人信息/补充说明/管理员意见/分配资产号与序列号/电子签名图片），数据取 `GET /api/v1/asset-request-forms/{id}` |
| APK | 0.4.4 / versionCode 7，SHA256 `019C4104…06952` |

### 2026-12-09 申请单编号 + 详情空值修复（0.4.5）

| 项 | 变更 |
| :--- | :--- |
| 申请单编号 | 迁移 `2026_12_09_000004` 新增 `form_no`（唯一索引），格式 `ZCSQ`+`yyyymmdd`+3 位当日顺序号（如 `ZCSQ20261209001`）；存量记录按 `created_at` 补号 |
| 生成规则 | 创建草稿时在事务内取当日最大号 +1，`withTrashed()` 计入已删记录避免重号 |
| 展示位置 | App 历史卡片标题、详情弹窗标题；Web 待办表「申请单编号」列、资产历史表「申请单编号」列 |
| 空值修复 | 详情弹窗/历史卡片不再显示 `null`（补充说明、管理员意见、签字时间等） |
| APK | 0.4.5 / versionCode 8，SHA256 `786CAA31…5C6E89` |

### 2026-12-09 申请人可修改窗口（0.4.6）

| 项 | 变更 |
| :--- | :--- |
| 可编辑状态 | `isEditableByApplicant()` 增加 `submitted`：已提交但管理员未查看前仍可修改；`viewed` 之后锁定，仅 `returned` 退回后恢复可编辑 |
| App 入口 | 历史记录详情弹窗在可编辑状态下显示「修改申请」按钮，点击把内容载入上方表单、进入修改模式（按钮变「保存并重新提交」），保存走 PATCH + 提交 |
| 锁定态 | `viewed/assigned/signed/approved/rejected` 状态只显示详情，无修改入口 |
| APK | 0.4.6 / versionCode 9，SHA256 `07D36160…5BE5DBF` |

### 2026-12-09 全局时区改为东八区

| 项 | 变更 |
| :--- | :--- |
| 配置 | `APP_TIMEZONE` 由 `UTC` 改为 `Asia/Shanghai`（`.env.docker` 模板 + 容器 `.env`） |
| 影响 | 表单提交时间、查看/签字/审批时间、申请单编号日期均按北京时间生成与展示 |
| 历史数据 | 按用户选择**不做迁移**：改动前的记录仍显示旧 UTC 值（比北京时间早 8 小时） |

### 2026-12-09 Web 本地化设置新增时区选项

| 项 | 变更 |
| :--- | :--- |
| 现状确认 | 原系统设置首页仅**只读展示** `config('app.timezone')`，本地化设置页无可编辑时区项 |
| 新增 | 迁移 `2026_12_09_000005` 给 `settings` 加 `timezone`；「更新本地化设置」页新增按区域分组的时区下拉 |
| 生效机制 | `SettingsServiceProvider::boot()` 读取该设置，覆盖 `config('app.timezone')` 并 `date_default_timezone_set()`；留空则沿用 `.env` 的 `APP_TIMEZONE` |
| 校验 | `StoreLocalizationSettings` 使用 `timezone` 规则校验合法时区标识 |
| 注意 | 只影响此后新产生的时间，历史记录不自动换算 |

### 2026-12-09 资产退还单与申请单逻辑对齐（0.4.7）

| 项 | 变更 |
| :--- | :--- |
| 退还单编号 | 迁移 `2026_12_09_000006` 新增 `form_no`（唯一索引），格式 `ZCTH`+`yyyymmdd`+3 位当日序号（如 `ZCTH20261209001`），存量按创建日期补号 |
| 必填校验 | 后端 `department`/`applicant_name`/`employee_number`/`phone`/`office_location` 全部 required，手机号 `digits:11`；App 同步逐项拦截 |
| 可修改窗口 | `AssetReturnFormState::isEditableByApplicant()` 增加 `submitted`；`viewed` 后锁定，`returned` 恢复 |
| App 历史 | 卡片显示退还单编号、修复 `null` 文案；点击打开详情弹窗（含签名图），可编辑状态显示「修改退还单」，载入表单修改后走 PATCH + 提交（未重新手写则沿用原签名） |
| Web | 待办页「退还单编号」列、资产历史页「退还单编号」列 |
| APK | 0.4.7 / versionCode 10，SHA256 `68AB8848…5D3029` |

### 2026-12-09 Web 审批中心（资产 / 配件 / 耗材 / 组件）

| 项 | 变更 |
| :--- | :--- |
| 入口 | 侧边栏新增一级菜单「审批」，二级 4 个：资产、配件、耗材、组件；`/approvals` 默认跳转资产 |
| 权限 | 按模块分开：资产审批需 `assets.create`，配件/耗材/组件分别需各自 `create` 权限（菜单与页面均校验） |
| 资产审批 | 领用申请单：查看 → 选同类可用资产分配 → 等签字 → 通过；退还单：查看 → 通过并回收；两类均支持退回（附意见）/拒绝 |
| 自动回收 | `ApproveAssetReturnFormAction` 通过时在同一事务内清空使用人、写 `last_checkin`、必要时切回可领用状态，并派发 `CheckoutableCheckedIn` 写资产历史 |
| 占位页 | 配件/耗材/组件暂无表单，显示「暂无待办，表单待定义」 |
| 路由 | `approvals.assets` / `approvals.accessories` / `approvals.consumables` / `approvals.components` / `approvals.request-forms.action` / `approvals.return-forms.action`，均带面包屑 |

### 2026-12-09 App 审批分类入口（0.4.8）

| 项 | 变更 |
| :--- | :--- |
| 入口 | 底部「审批」页顶部新增 4 个按钮：资产审批 / 配件审批 / 耗材审批 / 组件审批；原页面快速申请列表逻辑保持不变 |
| 资产审批 | 新 Activity：领用申请单 + 退还单待办，支持 查看 / 分配（弹窗选同分类未签出资产）/ 通过 / 退回 / 拒绝；退还单通过即后端自动回收资产 |
| 占位页 | 配件/耗材/组件各自打开占位页，提示表单未定义 |
| 后端新增 | `GET api/v1/asset-request-forms/pending`、`GET api/v1/asset-request-forms/{id}/assignable-assets`、`GET api/v1/asset-return-forms/pending`（均校验 `assets.create`） |
| APK | 0.4.8 / versionCode 11 |

### 2026-12-09 审批复用表单 + 管理员分配区（0.4.9）

| 项 | 变更 |
| :--- | :--- |
| 申请表单 | 新增「分配信息（由资产管理员填写）」：设备型号（型号下拉）、资产号（按型号过滤的未签出资产下拉）、序列号（选中资产后自动带出）；申请人侧默认禁用灰显 |
| 审批入口 | 审批页申请单卡片可点击，复用资产申请表单进入「审批模式」；保留列表上的快捷按钮 |
| 审批模式 | 申请人填写内容只读（超级管理员 `is_superuser` 可全程修改）；分配区可选型→选资产→保存分配；按状态启用「通过」（仅已签字）/「退回」/「拒绝」 |
| 后端 | `my-profile` 增加 `can_approve`、`is_superuser`；`form-options` 增加 `models`（含 `category_id`）；新增 `GET api/v1/asset-request-forms/assignable-assets?model_id=` |
| APK | 0.4.9 / versionCode 12 |

### 2026-12-09 修复：申请/审批页闪退与预填覆盖（0.4.12）

| 问题 | 原因 | 修复 |
| :--- | :--- | :--- |
| 打开资产申请页、点击审批记录闪退 | `activity_asset_request_form.xml` 的 `historyDivider` 缺少 `layout_width`，InflateException | 补回 `layout_width="match_parent"` |
| 表单出现 "null" 文字 | `optString` 对 JSON null 返回字符串 "null" | 改用空值安全的 `jsonText()`（申请/退还两处） |
| 审批表单部门/员工号/手机/地点被清空 | 审批模式仍用当前管理员 profile 覆盖表单 | 审批模式跳过 profile 预填，仅读取 `can_approve`/`is_superuser` |
| APK | 0.4.12 / versionCode 15，已验证无闪退 |

### 2026-12-09 分配下拉修正（0.4.13 → 0.4.15）

| 问题 | 原因 | 修复 |
| :--- | :--- | :--- |
| 型号下拉为空 | 控制器缺少 `use App\Models\AssetModel;`，接口 500 | 补 import；当时增加三级回退（分类有库存 → 全库有库存 → 分类全部型号）。**历史行为，2026-12-12 已取消跨分类回退，现行规则见第七节** |
| 资产需按可领用过滤 | 原查询只判空未判状态 | `assignable-assets` 增加 `status.deployable = 1` |
| 序列号填到了资产号框 | 资产下拉标签为「资产号 / 序列号」合成串 | 标签只显示资产号，序列号单独回填到序列号输入框 |
| 打开审批表单需再点「查看」 | 未自动流转 | 打开即自动调用 view，状态变「已查看（待分配）」 |
| APK | 0.4.15 / versionCode 18 |

### 2026-12-09 表单内嵌电子签名区（0.4.16）

| 项 | 变更 |
| :--- | :--- |
| 表单结构 | 申请表单固定包含「电子签名（申请人签字）」区（180dp 签名板 + 状态文案） |
| 未到环节 | 显示灰色占位「签名区（流程到达签字环节后可手写签名）」 |
| 待签字 | 状态「已分配」时，历史记录点「签字确认」打开表单，签名区启用：手写、清除签名、保存签字 |
| 已签字 | 显示签名图片 + 「已签字（yyyy-MM-dd HH:mm:ss）」 |
| 审批查看 | 审批模式打开同一表单即可看到签名图片与签字时间（终审前可见） |
| APK | 0.4.16 / versionCode 19，模拟器实测 ZCSQ20261209001 显示「已签字（2026-12-09 10:05:55）」 |

### 2026-12-09 终审自动签出资产 + 资产列表列名（后端）

| 项 | 变更 |
| :--- | :--- |
| 终审通过 | `ApproveAssetRequestFormAction` 在事务内对分配的资产执行 `Asset::checkOut()`（锁行、校验可领用、公司一致、状态切换、写 `assigned_to` / `last_checkout`、派发 `CheckoutableCheckedOut` 留痕），App 与 Web 资产状态实时一致 |
| 失败处理 | 资产被占用、公司不一致、签出失败时抛 `InvalidArgumentException`（API 返回 422，事务回滚，单据保持待终审） |
| Web 列名 | 资产列表「已签出至」列改为「领用人」（`AssetPresenter` 使用新键 `general.holder`，仅资产列表受影响） |
| 语言 | zh-CN `holder = 领用人`，en-US `holder = Assigned to` |
















### 2026-12-09 终审 422 诊断增强 + App 错误信息透出（0.4.17）

| 项 | 变更 |
| :--- | :--- |
| 问题 | 终审「通过」返回 422，App 只显示「操作失败（422）」，看不到服务端原因 |
| 根因（App 侧） | 服务端 `Helper::formatStandardApiResponse` 把原因放在 `messages`（字符串），App `messageOf()` 只识别 `message` 或 `messages` 对象，取不到即回落成「操作失败（422）」 |
| App 修复 | `AssetRequestFormActivity` / `AssetReturnFormActivity` / `AssetApprovalActivity` 的 `messageOf()` 支持 `messages` 字符串、对象、数组，直接显示服务端中文原因 |
| 后端增强 | `ApproveAssetRequestFormAction` 的「不可领用 / 签出失败」消息附带资产号、签出状态、资产状态、归档标记与校验错误明细 |
| 后端日志 | `AssetRequestFormController::review()` 捕获 `InvalidArgumentException` 时写 `Log::warning('资产领用申请单审批被拒绝', {form_id, form_no, status, assigned_asset_id, action, reason})` |
| 版本 | APK 0.4.17 / versionCode 20（含错误信息透出） |
| 待验证 | 重新部署后端后重试终审「通过」，依据 laravel.log 的 `资产领用申请单审批被拒绝` 定位具体拒绝原因并修复 |

#### 422 结论（2026-12-09）

| 项 | 内容 |
| :--- | :--- |
| 日志证据 | `production.WARNING: 资产领用申请单审批被拒绝 {"form_id":2,"form_no":"ZCSQ20261209002","status":"signed","assigned_asset_id":117,"action":"approve","reason":"资产与申请人不 在同一公司，无法领用。"}` |
| 根因 | FMCS 开启时 `canCheckoutTo()` 走 `User::canReceiveFromCompany()`，判定依据是 `company_user` 关联表（含父子公司），不是 `users.company_id`；申请人不在资产所属公司的成员范围内 → 拒绝 |
| 处理 | 数据侧修正：将申请人调整到资产所在公司目录下（`company_user` 归属一致）后终审通过 |
| 未做代码改动 | 未放宽 FMCS 校验，保持安全语义不变 |
| 可选优化（待定） | 分配下拉 `assignable-models` / `assignable-assets` 按资产所属公司过滤，或在「分配」环节即校验公司一致，避免到终审才 422 |

### 2026-12-09 APK 0.4.18：422 原因透出 + 姓名/员工号放大镜查询

| 项 | 变更 |
| :--- | :--- |
| 422 原因透出 | `AssetRequestFormActivity` / `AssetReturnFormActivity` / `AssetApprovalActivity` 的 `messageOf()` 解析 `messages`（字符串/对象/数组），失败时直接显示服务端中文原因，不再只显示「操作失败（422）」；例：`资产与申请人不 在同一公司，无法领用。` |
| 后端日志 | `AssetRequestFormController::review()` 捕获 `InvalidArgumentException` 时写 `Log::warning('资产领用申请单审批被拒绝', …)`，含 form_no/status/assigned_asset_id/action/reason |
| 新增接口 | `GET /api/v1/asset-request-forms/lookup-user?keyword=…` → `AssetRequestFormController::lookupUser()`；员工号前缀匹配，姓名/用户名模糊匹配（含 `CONCAT(last_name, first_name)` 中文连写），FMCS 下自动受公司范围约束，最多 20 条 |
| 返回字段 | `id`、`name`（中文连写/西文空格）、`employee_number`、`phone`（mobile 优先）、`department`、`office_location` |
| App 入口 | 申请表单「姓名」「员工号」输入框右侧新增放大镜 end icon（`drawable/ic_search.xml`）；命中 1 条直接回填部门/姓名/员工号/手机/办公地点，多条弹选择框，0 条红字提示；审批/签字模式下图标自动隐藏 |
| 版本 | APK 0.4.18 / versionCode 21，`app-debug.apk` 6,970,339 bytes，SHA256 `878352A8C53BD6AAE61E107663D069F21129DDC667A301A6DF220C0D1EC2855F` |
| 待执行 | PHP 三文件（Controller/Action/routes）部署 + APK 双通道同步（`/apk/internal`、`/apk/external`） |

### 2026-12-09 退还单：姓名/工号放大镜 + 按员工带出领用设备（代填，0.4.19）

| 项 | 变更 |
| :--- | :--- |
| App 入口 | 退还单「姓名」「员工号」同样加放大镜 end icon（复用 `lookup-user`），命中 1 条回填部门/姓名/工号/手机/办公地点，多条弹「选择员工」，0 条红字提示 |
| 工号联动 | 工号输入 ≥2 字符后防抖 700ms 自动查询；命中唯一员工则回填并**载入该员工名下已领用资产**到「选择要退还的资产」下拉，选中即填 设备型号/资产号/序列号（三者仍只读自动带出） |
| 新接口 | `GET /api/v1/asset-return-forms/user-assets?user_id=` → 指定员工 `assigned_to + assigned_type=User` 的资产清单（`asset_id/asset_tag/serial/device_model`，最多 500） |
| 代填归属 | 新增 `asset_return_forms.created_by`（迁移 `2026_12_09_000007`）：`user_id` 记被退还员工，`created_by` 记实际提交账号 |
| 校验调整 | `store/update` 改为按 `target_user_id`（未传则用单据 `user_id`/当前账号）校验资产归属，错误文案「所选资产不属于该员工的已领用资产。」 |
| 权限调整 | `show/submit/update/index` 允许被退还员工本人**或代填人**访问，`index` 同含 `created_by = 当前账号` |
| 防误触发 | 预填与修改模式不触发工号自动查询，避免覆盖已选设备 |
| 版本 | APK 0.4.19 / versionCode 22，6,974,507 bytes，SHA256 `57BC8D5C0F4003439AE56A81638DCA90BD6BF777BAE6C132D8736DDAB4111336`；已安装到 emulator-5554 |
| 待执行 | 部署 4 个 PHP 文件 + `php artisan migrate --force`（新增 created_by 列）+ `optimize:clear` + 重启 |

#### 0.4.20 修复：退还单设备选择改为「设备型号」下拉

| 项 | 内容 |
| :--- | :--- |
| 问题 | 原布局把资产选择放在「选择退还资产（本人已领用）」下拉，而「设备型号」是下方只读框；用户点「设备型号」无反应，看不到候选资产 |
| 修复 | 合并为单个「设备型号（点击选择退还资产）」ExposedDropdownMenu；点击即弹出该员工名下资产（`型号 · 资产号`），选中后自动填资产号/序列号并绑定 `asset_id` |
| 说明 | 纯客户端调整，无后端改动；仅需重装 APK |
| 版本 | APK 0.4.20 / versionCode 23，6,974,455 bytes，已安装到 emulator-5554 |

### 2026-12-09 退还单：审批卡片可点开审批详情（0.4.21）

| 项 | 变更 |
| :--- | :--- |
| 新增页面 | `AssetReturnApprovalActivity` + `activity_asset_return_approval.xml`：展示单号/状态/申请人/资产/补充说明/时间，并显示**电子签名图片**（无签名显示「申请人尚未签字」） |
| 交互 | App 审批 → 资产 → 待处理退还单卡片点击即进入审批详情（与资产申请单一致）；返回后 `onResume` 自动刷新待办 |
| 审批动作 | 按状态展示：`submitted` → 标记已查看；`viewed` → 通过并回收；始终提供 退回（填意见）/ 拒绝（填原因），完成后关闭并刷新列表 |
| 后端 | `AssetReturnFormController::show()` 放行具备 `assets.create` 权限的管理员（审批详情需要读取 `signature_data`），本人/代填人仍可读 |
| 版本 | APK 0.4.21 / versionCode 24，6,982,974 bytes，SHA256 `11A4A45A901C7F9F38A9D509CEADF12DB95B6F97E17208159DA1B3B7A57C83A4`，已安装到 emulator-5554 |
| 待执行 | 部署 `AssetReturnFormController.php` + `optimize:clear` + 重启（仅 1 个文件，无迁移） |

### 2026-12-09 Web 审批中心：查看 → 打开表单整体详情

| 项 | 变更 |
| :--- | :--- |
| 新增页面 | `GET approvals/request-forms/{id}` → `approvals/request-form.blade.php`；`GET approvals/return-forms/{id}` → `approvals/return-form.blade.php` |
| 内容 | 单号/状态/提交时间、申请人五项信息、设备类型与期望型号、分配信息、补充说明、管理员意见、**电子签名图片 + 签字时间**（未签显示「尚未签字」） |
| 审批动作 | 详情页内直接操作：标记已查看（submitted）/ 分配资产（viewed，下拉列该分类可领用资产）/ 通过（signed）/ 通过并回收（viewed，退还单）/ 退回 / 拒绝 |
| 自动查看 | 打开申请单或退还单详情时若状态为 `submitted` 自动置 `viewed`（与 App 端一致），状态已推进则忽略 |
| 列表 | 审批中心两张表的「查看」由 POST 动作改为链接，点击进入详情页 |
| 路由 | `approvals.request-forms.show`、`approvals.return-forms.show`（均带面包屑） |
| 说明 | 纯 Web 改动，无迁移、无 App 改动；部署后需 `optimize:clear` 清视图缓存 |

### 2026-12-09 Web：资产 → 资产申领/退还记录（二级导航）

| 项 | 变更 |
| :--- | :--- |
| 侧边栏 | `layouts/default.blade.php` 资产菜单新增二级项「资产申领/退还记录」→ `/asset-records`，父菜单保持展开高亮 |
| 路由 | `GET asset-records` → `assets.records`，面包屑挂在 `hardware.index` 下 |
| 控制器 | 新增 `AssetFormRecordsController@index`：`?tab=returns` 切换退还记录；有 `assets.create` 权限看全部，其他账号只看本人（退还单含代填 `created_by`） |
| 页面 | `asset-records/index.blade.php`：顶部两个 nav-pills（资产领用记录 / 资产退还记录），表格列单号/申请人/部门/设备类型或退还设备/状态/提交时间/查看，分页 30 条 |
| 详情复用 | 点「查看」跳 `approvals.request-forms.show` / `approvals.return-forms.show` |
| 权限放宽 | 两个详情页改为「申请人本人（只读）或审批人（可操作）」均可访问；自动置 `viewed` 与审批操作区仅对审批人生效（`$isApprover`） |
| 说明 | 纯 Web 改动，无迁移、无 App 改动 |

### 2026-12-09 调整：侧边栏顺序与详情页返回目标

| 项 | 变更 |
| :--- | :--- |
| 侧边栏 | 「资产申领/退还记录」从「全部资产」下方移到「快速扫描」之前，并改为与「快速扫描」一致的纯文字样式（无图标） |
| 返回列表 | 申请单详情「返回列表」→ `/asset-records`（资产领用记录）；退还单详情「返回列表」→ `/asset-records?tab=returns`（资产退还记录） |

### 2026-12-09 Web 资产列表：状态标签缩小 + 行内「记录」按钮（资产维度历史）

| 项 | 变更 |
| :--- | :--- |
| 状态标签 | `bootstrap-table.blade.php` 状态列「已分配」`label` 缩小 50%（`font-size: 50%; padding: 1px 4px`） |
| 新按钮 | 资产列表的签出/签入按钮后追加「记录」按钮（`btn btn-sm bg-teal` + `fas fa-clipboard-list`），与后续操作按钮同尺寸、颜色区分 |
| 跳转 | 点击进入 `/asset-records/{asset}`，展示该资产历史「资产领用记录 / 资产退还记录」两个页签，均按提交时间倒序 |
| 数据 | 领用记录取 `asset_request_forms.assigned_asset_id = 资产`，退还记录取 `asset_return_forms.asset_id = 资产`；无审批权限账号仅见本人 |
| 文件 | 新增 `asset-records/asset.blade.php`、`AssetFormRecordsController@asset`、路由 `assets.records.asset` |
| 说明 | 纯 Web 改动，无迁移、无 App 改动，需 `optimize:clear` 清视图与路由缓存 |

#### 0.4.30 调整：资产列表「记录」按钮视觉

| 项 | 内容 |
| :--- | :--- |
| 问题 | 记录按钮原为 `btn-sm` 且与签出按钮换行，图标偏大 |
| 修复 | 改为 `btn-xs`（`padding: 2px 5px; line-height: 1`），图标 `font-size: 50%`，外层 `<nobr>` 保证与签出/签入同一行 |

#### 0.4.31 调整：资产列表 6 个行内按钮统一缩小

| 项 | 内容 |
| :--- | :--- |
| 统一 | 签出/签入、记录、克隆、审计、编辑、删除 6 个按钮共用 `.asset-row-actions` |
| 尺寸 | `.btn` 内边距 `1px 5px`、`line-height: 1.5`；图标统一 `font-size: 50%` |
| 记录按钮 | 恢复为与后 4 个操作按钮相同的 `btn btn-sm bg-teal` + `fa-clipboard-list fa-fw`，尺寸随组统一 |

#### 0.4.32 调整：详情页「返回列表」回跳到来源页

| 项 | 内容 |
| :--- | :--- |
| 来源保留 | 资产维度记录页（`/asset-records/{asset}`）的「查看」链接追加 `return_to=当前页地址` |
| 返回逻辑 | 申请单/退还单详情页「返回列表」优先取 `return_to`（仅接受同站 URL，防开放跳转），无该参数时回退到原默认（记录总表 / 退还记录总表） |
| 兼容 | 从审批中心进入的详情页无 `return_to`，行为不变 |

## 七、2026-12-12 四端统一流程验收

### 7.1 本轮对齐结果

| 范围 | 验收结论 |
| :--- | :--- |
| 状态机 | ✅ 资产与耗材统一为 `draft → submitted → viewed → assigned → signed → approved`；仅提交/查看允许同状态幂等，重复分配、签字、终审、退回、拒绝均受状态守卫约束 |
| 申请人规则 | ✅ 仅 `draft/submitted/returned` 可编辑；`viewed` 后锁定；`assigned` 只能向前签字；申请人无退回、拒绝、终审权限 |
| 审批员规则 | ✅ 前段退回到 `returned`，`signed` 退回到 `assigned` 并清签名；活跃状态及 `returned` 可拒绝；`approved/rejected` 为终态 |
| 资产分配 | ✅ 型号与资产均受申请分类约束，资产还须未签出且可部署；跨分类、已签出或不可部署资产均不能分配，无数据库写入 |
| 资产终审 | ✅ 仅 `signed → approved` 签出资产并写领用留痕；重复终审被拒绝，不重复回写 |
| 四端表现 | ✅ Android App、访客 H5、Web 审批与资产 API 的编辑、签字、退回、拒绝和终态规则已对齐；H5 新增资产重提与清签名路由 |
| 权限与详情 | ✅ 资产审批使用 `assets.create`；审批员可读取公司范围内详情，其他申请人不可读取；超级管理员不能解锁申请快照 |
| 验证 skill | ✅ `apply-flow-verify` 已落地，包含正向、退回、拒绝/终态、非法流转、权限、UI 一致性与清理用例 |

### 7.2 构建、部署与自动化证据

| 检查项 | 结果与证据 |
| :--- | :--- |
| PHP 语法 | ✅ 本轮变更及新增 PHPUnit 文件均通过 `php -l`；不以此替代 PHPUnit 执行 |
| Android 构建 | ✅ `.\gradlew.bat assembleDebug --console=plain` 返回 `BUILD SUCCESSFUL`；本轮未重新安装或发布 APK |
| NAS 部署 | ✅ 15 个运行时 PHP/Blade/路由文件已上传并解压到 `snipeit-app:/var/www/html`；见 [20261212-142333.log](../../storage/logs/remote/20261212-142333.log) |
| 路由与缓存 | ✅ `route:list --path=request-form --except-vendor` 显示 43 条相关路由，含资产 H5 `resubmit/clear-signature`；Blade 编译、`optimize:clear` 与容器重启成功 |
| 状态机冒烟 | ✅ 日志输出 `STATE_MACHINE_SMOKE_PASS assertions=52` |
| 业务与权限冒烟 | ✅ 日志最终输出 `BUSINESS_SMOKE_PASS assertions=118 run_id=f14255158 cleanup=PASS`；118 为最终累计断言数，不与 52 相加；见 [20261212-143345.log](../../storage/logs/remote/20261212-143345.log) |
| 数据清理 | ✅ 外层事务回滚成功，`cleanup=PASS`；未保留本轮测试单、测试签出或库存变更 |
| PHPUnit / Pint | ⏸️ 未执行：本地缺少 `vendor/autoload.php`，NAS 生产容器报告 `PHPUNIT_MISSING`、`PINT_MISSING`；新增测试已做语法检查，但不能记为 PHPUnit 通过 |

### 7.3 118 项累计断言覆盖

- 资产与耗材完整正向链路、签字后退回重签、活跃状态退回/拒绝、`returned` 重提与拒绝关闭、终态及重复动作拒绝。
- 资产跨分类与不可部署分配拒绝、严格型号选项过滤、审批员详情读取、模块权限隔离、`submitted` 可编辑而 `viewed` 后锁定。
- 资产终审后签出对象与领用结果正确；耗材终审库存严格减少 2、对应新增 2 条签出记录；库存不足时状态与业务写入整体回滚。
- 冒烟同时覆盖耗材共享规则，因此上述 118 项是资产与耗材统一流程的合计断言，并非资产单模块数量。

### 7.4 验证边界与后续人工项

1. NAS 冒烟是在 Laravel 内直接验证状态、Action 与控制器，数据库业务写入真实发生于事务内并回滚；`CheckoutableCheckedOut` 事件与通知使用 fake。它不等同于每个 HTTP 端点的完整网络/中间件测试，也不替代浏览器或设备 UI 验收。
2. `tests/Unit/Models/RequestFormFlowStateTest.php` 与 `tests/Feature/Requests/Api/RequestFormAssignmentTest.php` 已补齐回归用例；待具有 Composer 依赖的开发/CI 环境执行 PHPUnit 与 Pint。
3. Android 与访客 H5 的视觉效果、触屏签字、按钮实际点击及 Web 浏览器交互仍需人工验收；本轮只声明代码、构建与服务端事务冒烟通过，不声明设备端 UI 已全部验收。

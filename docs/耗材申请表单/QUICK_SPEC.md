# 耗材申请表单（App + Web）QUICK_SPEC

> 阶段：已完成 ｜ 状态：已部署，App 与 Web 操作验收均已通过（含 2026-12-11 二次修订）
> 参照实现：资产领用申请表单（`asset_request_forms`，2026-12-09 落地）

## 1. 需求概述

在 Android App「申请 → 耗材」与「审批 → 耗材」中新增耗材申请表单，Web「审批中心 → 耗材」同步落地审批与分配。
结构与交互完全对齐资产申请表单：**新建申请（申请人填写）→ 分配信息（耗材管理员填写）→ 电子签名（申请人签字）→ 管理员终审**。

### 1.1 表单分区

| 分区 | 填写人 | 字段 |
| :--- | :--- | :--- |
| 新建申请 | 申请人 | 部门名称*、姓名*（放大镜查询）、员工号*（放大镜查询）、手机号码*（11 位）、耗材使用地点*、申请耗材类型*（下拉）、申请数量*（≥1）、回收数量（≥0，旧耗材回收记录，默认 0） |
| 分配信息 | 耗材管理员 | 耗材型号*（下拉）、数量*（≥1）、补充说明（非标准信息，选填 ≤2000 字） |
| 电子签名 | 申请人 | 手写签名（压缩 base64），流程到达「已分配」后才可签 |

- 申请耗材类型 = 耗材分类（`categories.category_type='consumable'`，对应 `consumables.category_id`）；管理员「耗材型号」选项 = 耗材条目名称（`consumables.name`）。
- 申请人「型号（选填）」字段已取消，数据库、API、Web 与 App 均不再保留该输入项。
- 「回收数量」**只作为申请单记录字段**，审批通过时**不回补**任何库存。
- **分配按申请耗材类型约束**：下拉仅展示该申请单 `requested_category_id` 下的耗材条目（App 与 Web 一致）；服务端 Assign Action 同时校验分类，直接提交其他分类 ID 返回 422，不能只依赖前端过滤。
- 下拉「请选择占位」+ 必填校验；手机号 11 位数字校验；数量为正整数校验。

### 1.2 状态机（与资产完全一致）

`draft → submitted → viewed → assigned → signed → approved`。

- 申请人仅 `draft/submitted/returned` 可修改；`viewed` 后锁定；`assigned` 只能向前签字到 `signed`。
- 审批员退回：`submitted/viewed/assigned → returned`；`signed → assigned` 并清空原签名。
- 审批员拒绝：`submitted/viewed/assigned/signed/returned → rejected`；`approved/rejected` 均为终态。
- 只有 `signed → approved` 可扣减库存；重复分配、签字、终审、退回、拒绝均失败，仅提交和查看允许同状态幂等重试。

### 1.3 权限

- 申请人：自己的单据创建/修改/提交/签字/查看历史，无退回、拒绝或终审权限。
- 耗材管理员：查看待办、置 viewed、分配（型号+数量+补充说明）、终审通过/退回/拒绝。
- App API 与 Web 审批统一使用 `auth()->user()->can('create', Consumable::class)`（`consumables.create`），不再混用资产权限。

## 2. 数据设计

新表 `consumable_request_forms`（迁移 `2026_12_10_000001_create_consumable_request_forms_table.php`，无外键，幂等）；字段纠正迁移 `2026_12_11_000001_align_consumable_request_forms_with_consumables.php` 删除申请人型号列并重命名分配耗材列：

| 列 | 类型 | 说明 |
| :--- | :--- | :--- |
| id | bigIncrements | |
| user_id / company_id | unsignedInteger | 申请人 / 公司 |
| department, applicant_name, employee_number, phone, office_location | string | 申请人信息快照（必填） |
| requested_category_id / requested_category_name | uint / string | 申请耗材类型（耗材分类） |
| requested_quantity | unsignedSmallInteger | 申请数量 |
| recycle_quantity | unsignedSmallInteger default 0 | 回收数量（仅记录） |
| status | string(32) default draft | 状态 |
| assigned_consumable_id / assigned_consumable_name | uint nullable / string | 分配耗材快照（`consumables.id/name`） |
| assigned_quantity | unsignedSmallInteger nullable | 分配数量 |
| extra_note | text nullable | 补充说明（管理员） |
| signature_data / signed_at | mediumText / datetime | 电子签名 |
| review_note / reviewed_by / reviewed_at | text / uint / datetime | 审批记录 |
| timestamps / softDeletes | | |
| 索引 | | `idx_crf_user`、`idx_crf_company`、`idx_crf_user_status`、`idx_crf_status_created` |

单号：`HCSQ` + `yyyyMMdd` + 3 位序号（如 `HCSQ20261211001`），按前缀 `lockForUpdate` 取最大号自增。

## 3. 后端设计

| 层 | 交付物 |
| :--- | :--- |
| 模型 | `app/Models/ConsumableRequestForm.php`（fillable + 关联 user/requestedCategory/assignedConsumable + 快照字段） |
| 枚举 | `app/Enums/ConsumableRequestFormState.php`（draft/submitted/viewed/assigned/signed/approved/returned/rejected + label/color/isTerminal/isEditableByApplicant/isAwaitingAdmin） |
| Action（`app/Actions/ConsumableRequestForm/`） | Submit / View / Assign / Sign / Approve / Reject / Return（各单一职责，事务内保证状态合法 + 冲突抛 409） |
| API 控制器 | `app/Http/Controllers/Api/ConsumableRequestFormController.php` |
| Transformer | `app/Http/Transformers/ConsumableRequestFormsTransformer.php`（列表不含签名，详情含 `signature_data`） |
| 路由 | `routes/api.php`：`consumable-request-forms/*`（固定路径先于 `{id}`） |

API 清单（均挂 `auth:api`）：

```
GET  consumable-request-forms/form-options      // 耗材分类 categories + 耗材条目 consumables
GET  consumable-request-forms/my-profile
GET  consumable-request-forms/lookup-user?keyword=
GET  consumable-request-forms/pending
GET  consumable-request-forms/pending-count
GET  consumable-request-forms                   // 我的历史
POST consumable-request-forms                   // 创建草稿
GET  consumable-request-forms/{id}
PATCH consumable-request-forms/{id}
POST consumable-request-forms/{id}/submit
POST consumable-request-forms/{id}/sign
POST consumable-request-forms/{id}/review       // action=view|assign|approve|return|reject
```

`review.assign` 载荷：`assigned_consumable_id`、`assigned_quantity`、`extra_note`（均校验；assign 后状态 → assigned）。响应 `assigned` 使用 `consumable_id/consumable_name/quantity`，不再返回申请人 `requested_model`。

### 3.1 Web 审批

- `ApprovalController@consumables` 为真实列表；`showConsumableRequestForm`、`consumableRequestFormAction` 提供详情与审批操作，分配下拉来自 `Consumable` 且按申请单 `requested_category_id` 过滤（与 App 端一致）。「最近处理记录」表格列名「分配数量」，值取 `assigned_quantity`（未分配单显示 `-`）。
- 新视图 `resources/views/approvals/consumables.blade.php` + `resources/views/approvals/consumable-request-form-detail.blade.php`（复用 assets 视图结构与样式：状态徽章、整表详情、签名图、页内操作）。
- 路由：`approvals/consumable-request-forms/{id}`、`POST .../{action}`；面包屑沿用「审批 → 耗材」。

## 4. App 设计

| 交付物 | 说明 |
| :--- | :--- |
| `ConsumableRequestFormActivity.kt` | 三模式：申请（新建/编辑历史）、签字、审批详情；分区渲染、放大镜查询、耗材类型选择、数量校验、内嵌签名；无申请人型号字段 |
| `ConsumableApprovalActivity.kt` | 审批列表（待处理 + 已分配待签字），点击进入审批详情；替换 `PlaceholderApprovalActivity("耗材")` |
| 布局 | `activity_consumable_request_form.xml`、`activity_consumable_approval.xml`、`item_consumable_approval.xml`；签名弹窗复用 `dialog_signature.xml` |
| `SnipeItApi.kt` | 新增 11 个方法（formOptions/myProfile/lookupUser/pending/pendingCount/create/update/submit/sign/review/listMine） |
| 入口 | 申请 Tab「耗材」列表点击「申请」→ 打开表单（可预填耗材类型）；审批 Tab「耗材」→ `ConsumableApprovalActivity` |

## 5. 验收标准

1. 申请人：填写 5 项信息 + 申请耗材类型/申请数量/回收数量 → 提交，服务器落库且单号 `HCSQ + yyyyMMdd + 3 位序号` 正确；缺项/手机号非 11 位/数量为 0 → 前端拦截 + 后端 422；接口不包含申请人型号字段。
2. 管理员（App 与 Web）：查看 → 分配（从 `consumables.name` 选择耗材型号，填写数量/补充说明）→ 状态变 `assigned`；退回/拒绝可用。
3. 申请人：已分配后打开记录 → 手写签名保存 → 状态 `signed`；详情显示签名图。
4. 管理员终审通过 → `approved`；历史列表状态、时间正确。
5. 全流程无 500；**终审通过按分配数量扣减耗材实际库存**（写 `consumables_users` 签出记录，`numRemaining = qty - numCheckedOut` 随之减少；库存不足时整体回滚、单据状态不变，控制器返回 422）；回收数量仅记录、不回补库存。

## 6. 任务清单（Build 顺序）

| ID | 层 | 任务 | 依赖 |
| :--- | :--- | :--- | :--- |
| DB-1 | Database | 建表迁移（幂等） | - |
| DB-2 | Database | 删除申请人型号列，分配列改为 `assigned_consumable_*` | DB-1 |
| BE-1 | DAO | 模型 + 枚举 | DB-2 |
| BE-2 | Business | 7 个 Action | BE-1 |
| BE-3 | Presentation | Transformer + API 控制器 + 路由 | BE-2 |
| WEB-1 | Presentation | 审批中心耗材列表/详情/动作 | BE-3 |
| APP-1 | Presentation | SnipeItApi 方法 | BE-3 |
| APP-2 | Presentation | 表单 Activity + 布局 + 入口 | APP-1 |
| APP-3 | Presentation | 审批列表/详情 Activity + 入口 | APP-2 |
| DEP-1 | 部署 | NAS 打包部署 + 迁移 + 清理测试单 `HCSQ20261210001` + 缓存清理 + APK 构建 | 全部 |
| VER-1 | 验证 | Web 与 App 端到端验收（含 422/409 分支）；App 操作由用户自行完成 | DEP-1 |

## 7. 待验证风险（已关闭）

- Web 审批视图复用资产样式时 Bootstrap 3 组件兼容性 → ✅ 已验证（纯表单 POST，无 JS 依赖）。
- App 审批列表沿用资产审批的接口分页与状态过滤口径 → ✅ 已验证。
- 后续变更仍需按 `php artisan migrate --force` + `optimize:clear` + 容器重启的流程部署。

## 8. 二次修订（2026-12-11）

> 初版与字段映射修订部署后，用户在 App / Web 两端验证发现以下问题，本轮修复并完成服务端核验；用户已确认功能实现。

### 8.1 修复项

| # | 问题 | 修复 | 涉及文件 |
| :--- | :--- | :--- | :--- |
| 1 | Web 审批「耗材」分配下拉显示全部耗材，未按申请耗材类型筛选 | 控制器按 `requested_category_id` 过滤耗材选项；App 端 `ConsumableRequestFormActivity` / `ConsumableApprovalActivity` 同步按分类过滤（该分类无耗材时提示） | `ApprovalController.php`、`ConsumableRequestFormActivity.kt`、`ConsumableApprovalActivity.kt` |
| 2 | 申请主页缺少耗材入口 | 顶部新增「耗材申请 / 耗材入库」双按钮，随 tab 切换显示（样式同资产申请/退还）；「耗材入库」先占位提示「耗材入库功能开发中」 | `fragment_requests.xml`、`RequestsFragment.kt` |
| 3 | Web 审批「最近处理记录」显示申请人填写的申请数量 | 列头改为「分配数量」，值取 `assigned_quantity`（未分配的退回/拒绝单显示 `-`） | `approvals/consumables.blade.php` |
| 4 | 终审发放后耗材实际库存不减少 | `ApproveConsumableRequestFormAction` 在终审事务内按分配数量走原生耗材签出路径（锁行校验 `numRemaining` → 写 `consumables_users` 关联 → 事务外派发 `CheckoutableCheckedOut` 事件写 ActionLog）；库存不足抛 `InvalidArgumentException` 整体回滚，控制器映射 422 | `ApproveConsumableRequestFormAction.php` |
| 5 | 耗材库存列表字段名 | 「最少数量」→「预警阀值」，「剩余」→「库存」；仅改 Web 列表头（`ConsumablePresenter::dataTableLayout` 的 `title`），未改数据库字段与共享翻译键 | `ConsumablePresenter.php` |

### 8.2 行为变更说明（重要）

- **库存扣减口径**：Snipe-IT 耗材「库存」不是存储字段，而是 `Consumable::numRemaining() = qty - numCheckedOut()`（签出记录数）计算得出。扣减必须写 `consumables_users` 签出记录，不能直接改 `qty`。本模块终审发放时与原生耗材签出（`ResolveCheckoutRequestAction::writeConsumableCheckout` / `ConsumablesController@checkout`）走同一写入路径，保证库存列表「库存」列实时一致。
- **回收数量**：仍仅作为申请单记录字段，不回补库存（与修订前一致）。
- **Android 版本**：本修订构建为 `0.4.23 (26)`；此前用户反馈"界面没变化"的根因是新 APK 未安装到模拟器，已通过覆盖安装 + 核对 versionCode 解决。

### 8.3 历史数据回补

本次修复前已终审发放的 2 张单据（旧代码不扣库存），经用户确认后幂等回补签出记录（仅补缺失差额，事务包裹）：

| 单据 | 分配耗材 | 补写签出记录 | 回补前剩余 → 回补后剩余 |
| :--- | :--- | :--- | :--- |
| `HCSQ20261211001` | N705/P8中文加长色带（id=1） | 4 条 | 12 → 8 |
| `HCSQ20261211002` | CF287XC（HP 506dn）（id=11） | 2 条 | 5 → 3 |

回补写入 `consumables_users`，未删除或改动其他单据、耗材条目。从本日起新发放的单据由代码自动扣减。

## 9. Web 耗材二级目录与耗材记录页（2026-12-12）

> 在既有耗材申请/审批全流程基础上，完善 Web 端「耗材」导航结构，并落地「耗材记录」页，样式参照资产申领/退还记录页。括号内为后续开发的功能说明，当前先占位。

### 9.1 耗材菜单改为二级目录

原耗材为单级链接直接跳 `url('consumables')`，现改为可展开的 treeview（`resources/views/layouts/default.blade.php`），5 个二级子项，菜单可见权限沿用 `view Consumable`：

| 二级菜单 | 路由 | 状态 |
| :--- | :--- | :--- |
| 耗材库存列表 | `url('consumables')`（原耗材列表页） | ✅ 已有 |
| 耗材入库 | `consumables.stockin`（`/consumable-stockin`） | 🔲 占位（后续：入库登记） |
| 耗材采购申请 | `consumables.purchase`（`/consumable-purchase`） | 🔲 占位（后续：含可打印采购单） |
| 耗材记录 | `consumables.records`（`/consumable-records`） | ✅ 已实现 |
| 耗材报表 | `consumables.report`（`/consumable-report`） | 🔲 占位（后续：耗材报表） |

占位页由 `Consumables\PlaceholderController` + `resources/views/consumables/placeholder.blade.php` 承载，显示「功能开发中」，均带面包屑（parent 为 `consumables.index`），点击菜单不会 404。

### 9.2 耗材记录页

- 控制器 `app/Http/Controllers/ConsumableFormRecordsController.php`，视图 `resources/views/consumable-records/index.blade.php`，路由 `consumables.records`。
- 顶部 3 个页签（`?tab=requests|purchases|stockins`，默认 requests）：
  - **申请记录**：展示**全部状态**的耗材申请单（`ConsumableRequestForm`），按 `created_at` 倒序、分页 30 条；具备 `consumables.create` 的管理员看全部，普通用户只看本人（`user_id`）的记录；列含申请单编号（扫码来源带「扫码」标）/ 申请人 / 部门 / 耗材类型 / 申请数量 / 分配耗材 / 状态 / 提交时间 / 查看。
  - **采购记录 / 入库记录**：显示「该功能开发中」占位，后续对应功能上线后填充。
- 点「查看」跳现有审批详情页 `approvals.consumable-request-forms.show`，并携带 `return_to = 当前完整 URL`，返回时保留 tab 与分页。

### 9.3 详情页「返回列表」动态回跳

耗材申请单详情页（`approvals/consumable-request-form-detail.blade.php`）的「返回列表」原硬编码回审批中心，现改为与资产记录页一致的动态逻辑：

- 读 `return_to` 查询参数（校验必须是本站 URL，防开放重定向）；无参数时默认回 `consumables.records`。
- 耗材记录页的「查看」链接带 `return_to = request()->fullUrl()`（保留 tab/分页）；审批中心耗材列表的两处「查看」带 `return_to = route('approvals.consumables')`，保证各入口返回来源页。


## 10. 四端统一流程基线（2026-12-12）

第 1.2、1.3 节的状态与权限规则为现行唯一基准，适用于 Android App、访客 H5、Web 审批与耗材 API，并与资产申请保持一致；仅分配字段和终审业务回写不同。

| 端 | 对齐结果 |
| :--- | :--- |
| Android App | 审批模式不允许超级管理员修改已锁定的申请快照；退回覆盖 `submitted/viewed/assigned/signed`，拒绝额外覆盖 `returned`；申请人仅在 `draft/submitted/returned` 修改，`assigned` 只签字 |
| 访客 H5 | 通过 `form_token`（参数 `t`）访问；`submitted` 保存不改变状态，`returned` 重提至 `submitted` 并清除旧退回理由；`viewed` 后锁定，`assigned` 仅签字/清除签名，无退回或拒绝入口 |
| Web 审批 | 待处理列表保留 `returned`，可拒绝关闭申请人已放弃的单据；`signed` 退回到 `assigned` 并清签名；退回/拒绝理由必填，终态无操作按钮 |
| 耗材 API | 所有审批动作仅使用 `consumables.create`；审批员可读取详情；非法状态迁移返回 409、越权返回 403、业务校验失败返回 422 |

- 分配必须满足 `consumables.category_id = requested_category_id` 且数量 ≥1；直接提交其他分类 ID 同样返回 422，不能依赖下拉隐藏代替服务端校验。
- 只有 `signed → approved` 可写 `consumables_users` 签出记录；库存减少量必须等于分配数量。库存不足时单据状态、签出记录和库存整体不变；重复终审不得重复扣减。
- 可重复验证使用 [apply-flow-verify](../../.trae/skills/apply-flow-verify/SKILL.md) 与 [验证用例集](../../.trae/skills/apply-flow-verify/references/test-cases.md)，覆盖正向、退回、拒绝/终态、非法流转、权限、UI 一致性和数据清理；每条用例必须核对数据库与库存，不得只看 HTTP 200。

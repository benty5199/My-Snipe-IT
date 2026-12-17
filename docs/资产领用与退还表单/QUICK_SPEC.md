# 快速规格说明 - 资产领用与退还表单化（ARF）

> 阶段：Analyze / Design（待用户确认后进入 Build）
> 日期：2026-12-09
> 前置：本设计与现有「快速申请（CheckoutRequest）」并存，**不替换、不删除**原四类快速申请。

## 一、需求概述

将 App 端「资产申请 / 资产退还」从"点选快速申请"升级为**完整表单 + 电子签名 + 多状态审批流 + 留痕**：

- 申请人填写完整表单（个人信息 + 设备信息）并手写电子签名；
- 资产管理员按状态流转查看、分配库存设备、终审或退回；
- 全流程状态对申请人可见，形成可追溯的领用/退还记录；
- Web 端可在每个资产上查看其领用与退还历史。

### 已确认的关键决策

| # | 决策点 | 结论 |
|---|---|---|
| 1 | 「资产标签」→「资产号」 | **仅改中文显示文案**（`resources/lang/zh-CN/*` + App 硬编码文本）；数据库字段 `asset_tag`、API 契约、路由均不变 |
| 2 | 建模方式 | **新建 `asset_request_forms` / `asset_return_forms`**，与 `CheckoutRequest` 并存；待所有类型迁移完成后再清理快速申请 |
| 3 | 电子签名存储 | **存数据库**；App 本地优先缓存；**必须压缩控体积**（详见 §5.3） |
| 4 | 申请页入口 | 原四类快速申请页面**保留**；在「资产」页内新增**二级入口**：资产申请（表单）/ 资产退还（表单） |
| 5 | 表单个人信息 | 从当前登录用户资料**自动带出 + 可修改** |
| 6 | 管理员分配设备 | **从库存待发放资产中选择**，自动带出型号/资产号/序列号 |
| 7 | 提交通知 | **App 与 Web 均有待办事项 + 角标提醒** |

## 二、功能清单

### 核心功能

| ID | 功能 | 描述 | 优先级 |
|---|---|---|---|
| F1 | 资产申请表单 | 申请人填部门/姓名/员工号/手机/办公地点/申请设备类型/补充说明，一条申请只含一个设备 | P0 |
| F2 | 电子签名 | App 触屏手写签名，压缩后存库，表单内展示 | P0 |
| F3 | 申请状态机 | 未查看→已查看待分配→已分配待签字→已签字待终审→已发放；含退回/拒绝 | P0 |
| F4 | 管理员查看/分配 | 管理员查看表单→从库存选择资产（型号/资产号/SN 自动带出） | P0 |
| F5 | 资产退还表单 | 申请人填完整信息（含型号/资产号/SN）+ 签名，提交审批 | P0 |
| F6 | 退还审批流 | 未查看→已查看→核准回收；含退回/拒绝 | P0 |
| F7 | 我的申请历史 | App 内查看本人申请/退还单及当前状态 | P0 |
| F8 | 资产领用/退还留痕 | Web 资产详情页新增按钮 → 查看该资产领用与退还历史 | P0 |
| F9 | 待办与角标 | App 审批 Tab 角标 + Web 待办列表/红点 | P1 |
| F10 | 资产标签→资产号 | zh-CN 显示文案调整 | P1 |

### 功能边界

**包含**：
- App 端资产申请/退还表单、签名、历史、状态展示；
- 管理员在 App 与 Web 查看/分配/退回/拒绝/终审；
- Web 资产详情页历史入口；
- 待办计数与角标；
- 中文文案"资产号"替换。

**不包含（本轮）**：
- 耗材/配件/组件的表单化（后续按同模式扩展，表单字段不同）；
- 移除或改造现有四类快速申请；
- 数据库字段 `asset_tag` 改名；
- 推送通知（极光/FCM 等）、邮件通知；
- 正式发布签名、公网部署。

## 三、技术方案

| 层次 | 选型 | 说明 |
|---|---|---|
| 后端框架 | Laravel 12（现有） | 沿用现有结构，不引入新框架 |
| 数据库 | MariaDB 11.4（现有） | 新增 2 张表 + 状态枚举列 |
| 状态管理 | PHP 8.1+ `enum`（backed string）+ 状态机 Action | 参考现有 `CheckoutRequestState` 与 `assertCanTransitionTo` 模式 |
| 授权 | Policy + `assets.create`（审核/分配）、`app.login`（申请人） | 沿用 `CheckoutablePermissionsPolicy` 风格；FMCS 公司范围 |
| App 签名 | 自实现 `SignatureView`（`Canvas`+`Path`+`MotionEvent`） | 不引入第三方库；导出 PNG/WebP 压缩 |
| App 网络 | 现有 `SnipeItApi`（`HttpURLConnection`+`org.json`） | 不引入 Gson/OkHttp/Retrofit |
| App UI | `Fragment` + `StateFlow` + `MaterialAlertDialog`（现有模式） | 新增 Activity/Fragment |
| Web | Blade + AdminLTE2（现有） | 资产详情页加按钮 + 新路由 |

**技术约束**：必须沿用现有项目技术栈与代码规范；不改现有依赖。

## 四、架构设计

### 分层

```
Presentation (App Fragment/Activity + Web Blade)
        ↓
Business (状态机 Action + 留痕查询)
        ↓
DAO (Eloquent Model + Enum + Factory)
        ↓
Database (asset_request_forms / asset_return_forms)
```

### 模块划分

| 模块 | 职责 | 层次 |
|---|---|---|
| `AssetRequestForm` 模型/枚举 | 申请单数据与状态 | DAO |
| `AssetReturnForm` 模型/枚举 | 退还单数据与状态 | DAO |
| `AssetRequestFormService` / Actions | 提交/查看/分配/签字/终审/退回/拒绝 | Business |
| `AssetReturnFormService` / Actions | 提交/查看/核准/退回/拒绝 | Business |
| `AssetLifecycleHistory` | 汇总资产领用/退还留痕 | Business |
| `Api\AssetRequestFormController` | App JSON API | Presentation |
| `Api\AssetReturnFormController` | App JSON API | Presentation |
| Web 资产历史视图 | 资产详情页历史入口 | Presentation |
| App `AssetRequestFormFragment` / `AssetReturnFormFragment` / `SignatureView` | 表单 + 签名 | Presentation |

### 与现有系统集成

- **复用**：`User`（部门/员工号/手机/地点自动带出）、`Asset`/`AssetModel`/`Statuslabel`（库存选择与分配）、Policy 体系、`SnipeItApi` 网络层、语言包。
- **新增**：2 张表、2 个 Model、2 个枚举、若干 Action、API 控制器、Web 路由与视图、App 页面。
- **扩展**：资产详情页（加历史按钮）、App 申请页（资产 Tab 内加二级入口）、审批 Tab（角标）。

## 五、数据模型设计

### 5.1 ER 图

```mermaid
erDiagram
    users ||--o{ asset_request_forms : "提交"
    users ||--o{ asset_return_forms : "提交"
    assets ||--o{ asset_request_forms : "分配(assigned_asset_id)"
    assets ||--o{ asset_return_forms : "退还(asset_id)"
    asset_models ||--o{ asset_request_forms : "分配型号"

    asset_request_forms {
        bigint id PK
        bigint user_id FK
        string department
        string applicant_name
        string employee_number
        string phone
        string office_location
        bigint requested_model_id FK
        string requested_model_name
        string status
        bigint assigned_asset_id FK
        bigint assigned_model_id FK
        string assigned_asset_tag
        string assigned_serial
        mediumtext signature_data
        datetime signed_at
        text extra_note
        text review_note
        bigint reviewed_by FK
        datetime reviewed_at
        timestamps
        softDeletes
    }

    asset_return_forms {
        bigint id PK
        bigint user_id FK
        string department
        string applicant_name
        string employee_number
        string phone
        string office_location
        bigint asset_id FK
        string device_model
        string asset_tag
        string serial
        mediumtext signature_data
        datetime signed_at
        text extra_note
        text review_note
        bigint reviewed_by FK
        datetime reviewed_at
        datetime returned_at
        string status
        timestamps
        softDeletes
    }
```

### 5.2 表结构

**asset_request_forms**

| 字段 | 类型 | 空 | 说明 |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | 主键 |
| user_id | BIGINT UNSIGNED | NOT NULL | 申请人（FK users） |
| department | VARCHAR(191) | NULL | 部门名称（自动带出可改） |
| applicant_name | VARCHAR(191) | NOT NULL | 姓名 |
| employee_number | VARCHAR(191) | NULL | 员工号 |
| phone | VARCHAR(50) | NULL | 手机号 |
| office_location | VARCHAR(191) | NULL | 办公地点 |
| requested_model_id | BIGINT UNSIGNED | NOT NULL | 申请设备类型（FK models，下拉选择） |
| requested_model_name | VARCHAR(191) | NULL | 申请型号名称快照 |
| status | VARCHAR(32) | NOT NULL | 状态枚举，默认 `draft` |
| assigned_asset_id | BIGINT UNSIGNED | NULL | 管理员分配的资产（FK assets） |
| assigned_model_id | BIGINT UNSIGNED | NULL | 分配资产型号（FK models，冗余快照） |
| assigned_asset_tag | VARCHAR(191) | NULL | 资产号快照 |
| assigned_serial | VARCHAR(191) | NULL | 序列号快照 |
| signature_data | MEDIUMTEXT | NULL | 电子签名（base64 压缩图） |
| signed_at | DATETIME | NULL | 签字时间 |
| extra_note | TEXT | NULL | 补充说明（非标准信息） |
| review_note | TEXT | NULL | 管理员意见/退回理由 |
| reviewed_by | BIGINT UNSIGNED | NULL | 处理管理员（FK users） |
| reviewed_at | DATETIME | NULL | 处理时间 |
| created_at / updated_at | TIMESTAMP | NULL | |
| deleted_at | TIMESTAMP | NULL | 软删 |

索引：`(user_id, status)`、`(status, created_at)`、`(assigned_asset_id)`。

**asset_return_forms**

| 字段 | 类型 | 空 | 说明 |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | 主键 |
| user_id | BIGINT UNSIGNED | NOT NULL | 申请人（FK users） |
| department / applicant_name / employee_number / phone / office_location | 同上 | | 表单信息 |
| asset_id | BIGINT UNSIGNED | NOT NULL | 退还的资产（FK assets） |
| device_model | VARCHAR(191) | NULL | 型号（可从 asset 带出，可改） |
| asset_tag | VARCHAR(191) | NOT NULL | 资产号（必填） |
| serial | VARCHAR(191) | NULL | 序列号 |
| signature_data | MEDIUMTEXT | NULL | 电子签名 base64 |
| signed_at | DATETIME | NULL | 签字时间 |
| extra_note | TEXT | NULL | 补充说明 |
| review_note | TEXT | NULL | 管理员意见/退回理由 |
| reviewed_by | BIGINT UNSIGNED | NULL | 处理管理员 |
| reviewed_at | DATETIME | NULL | 处理时间 |
| returned_at | DATETIME | NULL | 回收完成时间 |
| status | VARCHAR(32) | NOT NULL | 默认 `draft` |
| created_at / updated_at / deleted_at | TIMESTAMP | NULL | |

索引：`(user_id, status)`、`(status, created_at)`、`(asset_id)`。

### 5.2b 表单字段来源映射（已核实现有表）

> 核实方式：读取 `database/migrations/` 定义（非猜测）。

| 表单字段 | 现有来源 | 字段 | 备注 |
|---|---|---|---|
| 部门名称 | `users` → `departments` | `users.department_id` → `departments.name` | 关联，需 join 取名称 |
| 姓名 | `users` | `first_name`/`last_name`（另有 `display_name`） | 取 display_name 或拼接 |
| 员工号 | `users` | `employee_num`（text） | |
| 手机号码 | `users` | `phone`（varchar35）/ `mobile`（text） | 优先 `mobile`，空则 `phone` |
| 办公地点 | `users` | `location_id` → `locations.name` | 关联 |
| 设备型号 | `assets` | `model_id` → `models.name` | 分配时自动带出 |
| 资产号 | `assets` | `asset_tag` | 分配时自动带出 |
| 序列号 | `assets` | `serial`（varchar2048） | 分配时自动带出 |

**结论**：现有 `users` + `departments` + `locations` + `assets` 表已完整覆盖表单所需的源数据，**无需修改任何现有表结构**；新表单表仍需存入上列的"快照字段"，用于留痕提交时的原始信息（资料/归属后续可变）。

### 5.3 电子签名方案（压缩 + 存库）

- **采集**：App 自实现 `SignatureView`（`Canvas` + `Path` + `MotionEvent`），画布逻辑尺寸 600×300，透明背景。
- **压缩**：导出 `Bitmap` → 缩放到最长边 ≤ 600px → `PNG` 无损（签名线条少，通常 8–30KB）；若仍 > 60KB 则转 `WEBP_LOSSY 80`。
- **上限**：导出后 > 200KB 拒绝提交并提示重签。
- **传输**：base64 字符串（`signature_data`）。
- **服务端校验**：base64 解码后校验 ≤ 200KB 且魔数为 PNG/WEBP；否则 422。
- **本地缓存**：App 在提交前把签名临时缓存到 App 私有目录，提交成功后可清；失败可重试避免重签。
- **容量评估**：MEDIUMTEXT 上限 16MB，单条 30KB base64≈40KB，1 万条≈400MB 理论上限；实际按业务量远低于此。后续若膨胀，可迁移为文件存储（预留接口）。

### 5.4 状态枚举与流转

**资产申请单 `AssetRequestFormState`**

```php
enum AssetRequestFormState: string {
    case Draft     = 'draft';      // 草稿
    case Submitted = 'submitted';  // 已提交（管理员未查看）
    case Viewed    = 'viewed';     // 已查看待分配
    case Assigned  = 'assigned';   // 已分配（待申请人签字）
    case Signed    = 'signed';     // 已签字（待终审）
    case Approved  = 'approved';   // 终审通过（已发放，生成领用留痕）
    case Returned  = 'returned';   // 退回修改
    case Rejected  = 'rejected';   // 拒绝
}
```

合法流转：

```
Draft → Submitted
Submitted → Viewed | Returned | Rejected
Viewed → Assigned | Returned | Rejected
Assigned → Signed | Returned | Rejected
Signed → Approved | Assigned(退回签字并清签名) | Rejected
Returned → Submitted | Rejected
Approved / Rejected = 终态
```

**资产退还单 `AssetReturnFormState`**

```php
enum AssetReturnFormState: string {
    case Draft, Submitted, Viewed, Approved, Returned, Rejected;
}
```

合法流转：

```
Draft → Submitted
Submitted → Viewed | Returned | Rejected
Viewed → Approved(回收完成) | Returned | Rejected
Returned → Submitted
Approved / Rejected = 终态
```

## 六、接口设计

### 6.1 App API（`/api/v1`，Bearer 认证）

| ID | 方法 | 路径 | 功能 | 权限 |
|---|---|---|---|---|
| A1 | GET | `/asset-request-forms` | 我的申请列表（分页） | `app.login` |
| A2 | POST | `/asset-request-forms` | 创建/保存草稿 | `app.login` |
| A2b | GET | `/asset-request-forms/form-options` | 下拉数据：models（分类/型号） | `app.login` |
| A3 | GET | `/asset-request-forms/{id}` | 详情 | 本人或管理员 |
| A4 | PATCH | `/asset-request-forms/{id}` | 修改草稿/被退回单 | 本人 |
| A5 | POST | `/asset-request-forms/{id}/submit` | 提交（草稿→submitted；退回→submitted） | 本人 |
| A6 | POST | `/asset-request-forms/{id}/sign` | 上传签名+补充说明（assigned→signed） | 本人 |
| A7 | POST | `/asset-request-forms/{id}/review` | 管理员动作（view/assign/approve/return/reject） | `assets.create` |
| A8 | GET | `/asset-request-forms/pending-count` | 管理员待办数（角标） | `assets.create` |
| A9 | GET | `/asset-return-forms` | 我的退还列表 | `app.login` |
| A9b | GET | `/asset-return-forms/returnable-assets` | 可选退还资产（限本人已领用） | `app.login` |
| A10 | POST | `/asset-return-forms` | 创建/保存草稿 | `app.login` |
| A11 | GET | `/asset-return-forms/{id}` | 详情 | 本人或管理员 |
| A12 | PATCH | `/asset-return-forms/{id}` | 修改 | 本人 |
| A13 | POST | `/asset-return-forms/{id}/submit` | 提交 | 本人 |
| A14 | POST | `/asset-return-forms/{id}/review` | 管理员动作（view/approve/return/reject） | `assets.create` |
| A15 | GET | `/asset-return-forms/pending-count` | 待办数 | `assets.create` |

**A7 请求体**（`review`）：

```json
{ "action": "view" }
{ "action": "assign", "asset_id": 123 }
{ "action": "approve" }
{ "action": "return", "review_note": "手机号有误请修正" }
{ "action": "reject", "review_note": "不符合领取条件" }
```

- `assign` 由服务端按 `asset_id` 读取资产的 `model_id/asset_tag/serial` 写入快照，并强制校验资产属于申请分类、未签出且状态可领用。
- `view`：`submitted → viewed`。
- `approve`：仅 `signed → approved`，并生成领用留痕；终态不可重复终审。
- `return`：`submitted/viewed/assigned → returned`；`signed → assigned` 并清空签名，`review_note` 必填。
- `reject`：`submitted/viewed/assigned/signed/returned → rejected`，`review_note` 必填；`approved/rejected` 不可再操作。

**A14 请求体**：`{ "action": "view" }` / `{ "action": "approve" }` / `{ "action": "return", "review_note": "..." }` / `{ "action": "reject", "review_note": "..." }`。

**错误码**：

| code | 含义 | HTTP |
|---|---|---|
| 1001 | 参数错误/字段缺失 | 422 |
| 1002 | 资源不存在 | 404 |
| 1003 | 状态不允许该操作 | 409 |
| 1004 | 签名过大/格式非法 | 422 |
| 1005 | 无权限 | 403 |

### 6.2 Web 路由

| ID | 方法 | 路径 | 功能 | 权限 |
|---|---|---|---|---|
| W1 | GET | `/hardware/{asset}/history` | 资产领用/退还历史（或弹窗） | `assets.view` |
| W2 | GET | `/requests/asset-forms` | 管理员待办列表（Web） | `assets.create` |

- W1 在资产详情页加按钮「领用/退还历史」→ 打开新页面或 modal，展示：
  - 领用记录：`asset_request_forms` 中 `assigned_asset_id = asset` 且 `status = approved` 的单据（申请人、时间、签名缩略）。
  - 退还记录：`asset_return_forms` 中 `asset_id = asset` 且 `status = approved` 的单据。
- 软删单据默认不显示，但提供"显示已删除"开关用于审计。

## 七、验收标准

### 功能验收

- [ ] App「申请 → 资产」页内出现二级入口「资产申请」「资产退还」，原快速申请仍可用。
- [ ] 资产申请表单可创建草稿、提交；个人信息默认带出且可改；一条申请仅一个设备。
- [ ] 电子签名可触屏手写、可清除重签、压缩后 ≤ 200KB 并成功入库与回显。
- [ ] 管理员可查看（状态变"已查看待分配"）→ 从库存选择资产（型号/资产号/SN 自动带出）。
- [ ] 管理员可退回（必填理由）→ 申请人可修改再提交。
- [ ] 申请人签字+补充说明后提交 → 管理员终审通过 → 状态"已发放"。
- [ ] 资产退还表单可提交、编号/签名完整；管理员可查看→核准回收→状态"已回收"。
- [ ] App「我的申请」可看到本人申请/退还单与各状态。
- [ ] Web 资产详情页可查看该资产领用与退还历史。
- [ ] App 审批 Tab 与 Web 待办显示角标/数量，处理后减少。
- [ ] zh-CN 界面中资产字段显示为「资产号」。

### 质量验收

- [ ] 项目编译通过（`php -l` / 单测 / `assembleDebug`）。
- [ ] 状态机非法流转被拒绝（409），越权被拒（403）。
- [ ] 签名超大/格式非法被拒（422）。
- [ ] 软删单据不出现在常规列表，审计开关可见。
- [ ] 无密钥泄漏；不修改现有快速申请逻辑。

## 八、任务清单

### 开发顺序（强制执行）

`Database → DAO → Business → Presentation(App/Web) → LANG`

### Database Layer

| ID | 任务 | 产出 | 依赖 |
|---|---|---|---|
| DB-1 | 建 `asset_request_forms` 表及索引 | 迁移 | - |
| DB-2 | 建 `asset_return_forms` 表及索引 | 迁移 | - |

### DAO Layer

| ID | 任务 | 产出 | 依赖 |
|---|---|---|---|
| DAO-1 | `AssetRequestForm` Model + `AssetRequestFormState` 枚举 + factory | 类 | DB-1 |
| DAO-2 | `AssetReturnForm` Model + `AssetReturnFormState` 枚举 + factory | 类 | DB-2 |

### Business Layer

| ID | 任务 | 产出 | 依赖 |
|---|---|---|---|
| BIZ-1 | 申请状态机 + 提交/查看/分配/签字/终审/退回/拒绝 Action（事务 + 状态守卫） | Service/Actions + 测试 | DAO-1 |
| BIZ-2 | 退还状态机 + 提交/查看/核准/退回/拒绝 Action | Service/Actions + 测试 | DAO-2 |
| BIZ-3 | 资产领用/退还留痕查询（供 Web 与 API） | 查询类 + 测试 | BIZ-1, BIZ-2 |
| BIZ-4 | 待办计数（App/Web 共用） | 查询方法 | BIZ-1, BIZ-2 |

### Presentation Layer（API）

| ID | 任务 | 产出 | 依赖 |
|---|---|---|---|
| API-1 | 申请单 CRUD + submit/sign + review + pending-count | Controller + Transformer + 测试 | BIZ-1, BIZ-4 |
| API-2 | 退还单 CRUD + submit + review + pending-count | Controller + Transformer + 测试 | BIZ-2, BIZ-4 |

### Presentation Layer（Web）

| ID | 任务 | 产出 | 依赖 |
|---|---|---|---|
| WEB-1 | 资产详情页「领用/退还历史」按钮 + 视图 | Blade + 路由 | BIZ-3 |
| WEB-2 | Web 待办列表 + 角标 | Blade + 路由 | BIZ-4 |

### Presentation Layer（App）

| ID | 任务 | 产出 | 依赖 |
|---|---|---|---|
| MOB-1 | 申请页「资产」Tab 内二级入口（资产申请/退还） | 布局 + 导航 | API-1 |
| MOB-2 | `SignatureView` 触屏签名 + 压缩导出 | 自定义 View | - |
| MOB-3 | 资产申请表单页（自动带出 + 校验 + 提交 + 签名） | Fragment + ViewModel + 布局 | API-1, MOB-2 |
| MOB-4 | 资产退还表单页 | Fragment + ViewModel + 布局 | API-2, MOB-2 |
| MOB-5 | 我的申请/退还历史 + 状态展示 | 列表 + 状态标签 | API-1, API-2 |
| MOB-6 | 管理员待办角标（审批 Tab） | 角标 + 轮询 | API-1, API-2 |

### LANG

| ID | 任务 | 产出 | 依赖 |
|---|---|---|---|
| LANG-1 | zh-CN「资产标签」→「资产号」（语言包 + App 硬编码文本） | 文案改动 | - |

### 任务统计

| 层次 | 任务数 |
|---|---|
| Database | 2 |
| DAO | 2 |
| Business | 4 |
| API | 2 |
| Web | 2 |
| App | 6 |
| LANG | 1 |
| **合计** | **19** |

> 预估工作量按任务粒度而非时间；本需求跨 DB/API/Web/App 四端，建议分阶段交付：先 **DB+DAO+BIZ+API**（后端闭环）→ 再 **App 表单/签名** → 再 **Web 历史/待办** → 最后 **LANG**。

## 九、已确认细节（原待确认项，均已拍板）

| # | 事项 | 结论 |
|---|---|---|
| 1 | 申请设备类型 | **从分类/型号下拉选择**（`requested_model_id`，存名称快照；API `A2b` 提供 models 下拉） |
| 2 | 退还单资产选择 | **限本人已领用资产**（API `A9b` 从本人 checkout 资产中返回，型号/资产号/SN 自动带出） |
| 3 | 管理员权限 | **复用 `assets.create`**（与建档审核一致，不新增权限项） |
| 4 | 历史签名 | **Web 历史列表展示签名缩略图**（点击看大图） |
| 5 | Web 待办红点 | 顶部导航加红点，与 App 角标对称 |

## 十、风险与边界

| 风险 | 说明 | 缓解 |
|---|---|---|
| 签名存库膨胀 | 长期大量单据导致表变大 | 压缩 + 200KB 上限；预留迁移到文件存储的接口 |
| 与快速申请并存混淆 | 两套流程同时在申请页 | 二级入口明确分组；快速申请保留但不再扩展 |
| 状态机遗漏 | 非法流转导致数据错乱 | 服务端强制 `assertCanTransitionTo` + 单测覆盖 |
| 资产分配并发 | 两个管理员同时分配同一资产 | 分配时事务 + 校验资产未被签出 |
| 改名遗漏 | 其他界面仍显示"资产标签" | LANG-1 全量搜索 zh-CN 与 App 硬编码，逐处替换 |

---

## 附录 A：实现对齐（as-built，2026-12-09）

> 本附录记录实际落地与初版设计的差异，作为交付基线。

### A.1 数据模型（已建）

| 表 | 关键列 |
| :--- | :--- |
| `asset_request_forms` | `form_no`(ZCSQ+年月+序号)、`user_id`、`company_id`、`department`、`applicant_name`、`employee_number`、`phone`、`office_location`、`requested_category_id/name`、`requested_model_id/name`、`status`、`assigned_asset_id/model_id/asset_tag/serial`、`signature_data`、`signed_at`、`extra_note`、`review_note`、`reviewed_by/at` |
| `asset_return_forms` | `form_no`(ZCTH…)、`user_id`、`created_by`、`company_id`、申请人五项、`asset_id`、`device_model`、`asset_tag`、`serial`、`signature_data`、`signed_at`、`returned_at`、`extra_note`、`review_note`、`reviewed_by/at`、`status` |
| `settings` | 新增 `timezone`（默认 Asia/Shanghai） |

### A.2 状态机（枚举 `App\Enums\AssetRequestFormState` / `AssetReturnFormState`）

`draft → submitted → viewed → assigned → signed → approved`；分支 `returned`（可再编辑）/ `rejected`（终态）。

### A.3 API 清单（`routes/api.php` 103–152 行）

- 申请：`form-options`、`my-profile`、`lookup-user`、`pending`、`pending-count`、`assignable-models`（仅申请分类，无跨分类回退）、`assignable-assets`（按 model）、CRUD、`submit`、`sign`、`review`
- 退还：`returnable-assets`、`user-assets`（按 user_id，代填用）、`pending`、CRUD、`submit`、`review`
- 统一响应 `{status, messages, payload}`；错误码映射：409（非法状态迁移）/422（业务校验）/403（权限）

### A.4 Web 页面

| 页面 | 路由 | 说明 |
| :--- | :--- | :--- |
| 审批中心 | `approvals/assets` | 待处理申请单/退还单 + 快捷操作 |
| 申请单详情 | `approvals/request-forms/{id}` | 整表 + 签名 + 分配/通过/退回/拒绝；打开自动置 viewed（仅审批人） |
| 退还单详情 | `approvals/return-forms/{id}` | 同上，通过即回收资产 |
| 记录总表 | `asset-records` | 四个页签（资产领用 / 资产退还 / 入库占位 / 盘点），时间倒序；2026-12-12 由「资产申领/退还记录」改名为「资产记录」并扩页签 |
| 单资产记录 | `asset-records/{asset}` | 从资产列表「记录」按钮进入，支持 `return_to` 回跳 |

### A.5 App（Mobile 0.4.21 / versionCode 24）

申请与退还表单、内嵌签名区、姓名/工号放大镜、按员工带出资产、审批详情（含签名图）、终审自动签出/回收、422 原因透出。

### A.6 与初版设计的差异

1. 签名位置：由弹窗改为**表单内固定区域**，未到环节置灰
2. 补充「代填」：退还单支持查询任意员工并以其名义提交（新增 `created_by`）
3. 初版曾采用分配下拉三级回退；2026-12-12 已取消跨分类回退，以附录 B 的统一流程为准
4. 新增时区设置项与 Web 记录页、资产维度记录页

---

## 附录 B：四端统一申请审批流程（2026-12-12）

> 本附录是资产领用申请单的现行流程基准，资产退还单不在本次对齐范围内。Android App、访客 H5、Web 审批与 API 必须遵守同一状态、权限、退回和拒绝规则；耗材申请仅分配字段与业务回写方式不同。此前记录与本附录冲突时，以本附录为准。

### B.1 状态与角色规则

| 规则 | 现行行为 |
| :--- | :--- |
| 主流程 | `draft → submitted → viewed → assigned → signed → approved` |
| 申请人编辑 | 仅 `draft/submitted/returned` 可编辑；`submitted` 保存不推进状态，`returned` 重提后到 `submitted` 并清除旧退回理由；审批员查看后锁定申请快照 |
| 待签字 | `assigned` 仅允许申请人向前签字到 `signed`，不得修改、退回或关闭 |
| 审批员退回 | `submitted/viewed/assigned → returned`；`signed → assigned` 并清空 `signature_data/signed_at`，保留分配快照，理由必填 |
| 审批员拒绝 | `submitted/viewed/assigned/signed/returned → rejected`，理由必填；`returned` 可关闭申请人已放弃的单据 |
| 终审与业务回写 | 只有 `signed → approved` 可签出资产；重复终审失败且不得重复签出 |
| 终态 | `approved/rejected` 不允许修改、签字、分配、退回、拒绝或再次终审 |
| 幂等边界 | 仅 `submitted → submitted`、`viewed → viewed` 允许同状态重试；重复分配、签字、终审、退回、拒绝均按非法流转处理 |

### B.2 资产分配与权限约束

- 分配资产必须同时满足：资产型号属于 `requested_category_id`、资产未签出、`availableForCheckout()` 为真（含可部署且未归档状态）。跨分类或不可部署资产返回 422，状态与 `assigned_*` 字段均不得写入。
- `assignable-models` 只返回申请分类内型号，不再回退到其他分类；Web 与 API 的资产选项均校验可部署状态，Assign Action 再做服务端硬校验。
- 申请人只能操作本人单据；审批操作统一要求 `assets.create`。具有该权限且公司范围可访问的审批员可读取审批详情，其他申请人不得读取或操作。
- 超级管理员可以审批，但不能绕过 `viewed` 后的申请快照锁定。

### B.3 四端行为对齐

| 端 | 对齐结果 |
| :--- | :--- |
| Android App | 审批模式不再因超级管理员身份开放申请快照编辑；退回按钮仅出现在 `submitted/viewed/assigned/signed`，拒绝按钮额外覆盖 `returned`；移除跨类型型号提示与逻辑 |
| 访客 H5 | 使用 `form_token`（参数 `t`）鉴权；`submitted` 可保存、`returned` 可编辑重提，`viewed` 后锁定；`assigned` 仅签字或清除签名，无申请人退回/拒绝入口；新增 `POST /m/request-form/{id}/resubmit` 与 `POST /m/request-form/{id}/clear-signature` |
| Web 审批 | 列表与详情采用相同按钮条件；`signed` 退回文案为“退回签字”；`returned` 可拒绝关闭；退回/拒绝理由必填；终态无流程操作 |
| 资产 API | 状态守卫、权限、严格分类分配与终审签出为最终服务端约束；待审批列表保留 `returned` 以便关闭，审批员可读取详情 |

### B.4 可重复验证基准

使用 [apply-flow-verify](../../.trae/skills/apply-flow-verify/SKILL.md) 及 [验证用例集](../../.trae/skills/apply-flow-verify/references/test-cases.md)：正向 `P-01`～`P-12`、退回 `R-01`～`R-08`、拒绝/终态 `X-01`～`X-09`、非法流转 `I-01`～`I-10`、权限 `A-01`～`A-10`、UI 一致性 `U-01`～`U-10`、清理 `D-01`～`D-04`。判定必须同时核对响应码、数据库状态、资产签出与留痕，不得只凭 HTTP 200 通过。

# 快速规格说明 - 导航栏管理与 Android 用户端

> 阶段：Analyze 已确认；Design 详细设计已补充，尚未进入 Build。编写依据：用户逐项确认的业务规则、`routes/web.php`、`routes/api.php`、`resources/views/layouts/default.blade.php`、`resources/views/settings/index.blade.php`、`app/Models/CheckoutRequest.php`、`app/Enums/CheckoutRequestState.php`、`app/Http/Controllers/Api/AssetsController.php` 等。本文中的“拟新增”接口和字段均为方案，**不是现有实现**。

## 一、需求概述

面向管理员增加全站统一的导航显示设置，面向员工、审批员和盘点员规划 Android App。App 复用 Snipe-IT 现有身份、权限、资产和申请体系，支持申请与按资源权限即时发放、摄像头扫码盘点、缺失资产待审建档以及内外网服务器切换。此任务横跨 Web、API、数据库及新 Android 客户端，本文已完成 Analyze 与 Design 文档，**不代表已经实现或已验证可部署**。

## 二、功能清单与已确认的业务边界

| ID | 功能 | 确认的行为 | 优先级 |
| :--- | :--- | :--- | :--- |
| F1 | 导航栏管理 | 在 `Admin Settings` 页面新增入口；Superuser 全站统一配置左侧菜单和顶部导航图标的显示/隐藏；不改变服务端权限 | P0 |
| F2 | App 登录 | 首次通过系统浏览器 OAuth/SSO 验证；保存账号和安全 Token，后续自动登录，失效时重新验证 | P0 |
| F3 | App 申请 | 普通 `app用户` 可申请 Asset、Consumable、Accessory、Component；Component 申请时选定目标 Asset | P0 |
| F4 | App 审批即发放 | 按资源对应的 `checkout` 权限（Group 可授予）核验；同意即执行 Checkout/发放，拒绝即取消申请 | P0 |
| F5 | 摄像头盘点 | 扫描 SN 或 Asset Tag 的一维码/二维码；先查资产，展示主要信息，人工确认/按权限编辑后提交 Audit | P0 |
| F6 | 未命中待审建档 | 扫码查不到则可提交新增 Asset 草稿；仅有 `assets.create` 权限者审核通过后生成正式 Asset，拒绝记录理由 | P0 |
| F7 | 内外网模式 | App 可配置内网服务器地址、外网域名地址并切换；各地址独立管理会话与 Token | P0 |
| F8 | Group 模板与 App 权限 | 预置“系统管理员”（`superuser`）和“app用户”（App 登录和四类申请）两个 Group 模板，不自动改现有用户；增加 App 相关权限选项 | P0 |

**权限边界**：仅属于 `app用户` 且无管理权限者不得访问业务 Web 页面；必须允许 OAuth 登录/授权/回跳所需页面；兼属其他管理 Group 时管理权限优先。盘点需单独授权 `assets.audit`，修改普通资产字段另需 `assets.edit`，新增草稿审核需 `assets.create`。Web 菜单隐藏不得作为鉴权手段；API/Policy 必须重新校验。

**暂不包含**：iOS 客户端、离线盘点及离线同步、自动覆盖数据库字段、App 直接创建正式 Asset、独立 `approved/rejected` 请求状态、按用户/组分别定制导航、把 Component 直接分配给用户。

## 三、现状核查与可行性

| 能力 | 源码现状 | 结论 |
| :--- | :--- | :--- |
| 管理设置入口 | `resources/views/settings/index.blade.php` 的卡片；路由在 `routes/web.php` 的 `admin` + `authorize:superuser` 组 | 可扩展设置卡片、路由和页面 |
| 导航 | `resources/views/layouts/default.blade.php` 同时渲染顶部图标与左侧菜单，已有 `@can` 判断 | 可加全局开关，但要保留原权限判断和必需导航入口 |
| Group | `permission_groups` + `users_groups`，权限存于 JSON；配置定义见 `config/permissions.php` | 可预置 Group 模板；需遵循配置文件生成/维护约定，不能直接盲改生成配置 |
| 申请 | 已有 Asset、Consumable、Component、License 的申请 API、`GET /api/v1/requests`、可申请列表；Accessory 在 Web 可申请，但无同等专用申请 API | 大部分可复用，需补 Accessory API 和 Component 目标 Asset 的申请上下文 |
| 审批 | `CheckoutRequestState` 仅有 `pending/fulfilled/canceled`；已有 Checkout 和取消能力，不存在独立 Approve | 可做“原子化同意+发放 / 拒绝+取消”；需新增**按 request ID** 的服务端处理入口以防错发、重复发放与并发竞态 |
| 盘点 | `POST /api/v1/hardware/audit`、`/{asset}/audit`、`audit/bulk`；资产可按 Tag/SN 查询；Audit 修改盘点时间和可选地点，**不直接修改 `status_id`** | 基础能力可复用；人工编辑其他字段须走现有 Update 校验、权限和变更日志，不能把状态字段直接塞进 Audit |
| 登录 | 已有 Passport/OIDC 的 Bearer API、OAuth 相关路由、`POST /api/v1/logout`；存在 2FA/SAML/LDAP | Android 可行；须在 Design 验证当前授权码 + PKCE、浏览器回跳、2FA/SAML 和内外网切换与 OAuth 配置的兼容性 |
| Android 项目 | 已新增 `android/` Kotlin 工程（AppAuth + 安全存储 + 双地址与最小联调界面）；Android 14 模拟器已完成 OAuth PKCE、四类申请、审批发放/拒绝、列表解析与 Token 撤销端到端验收（证据见 `ACCEPTANCE.md`） | Android 工程位于本仓库 `android/`；构建、签名与设备端联调均已验证 |

**重要限制**：用户已确认 SN 和 Asset Tag 在**包含软删除记录的全表范围**唯一；现有 `unique_serial` 是可选设置，资产现有数据库只有普通索引。实施前先只读检查存量重复、空值、大小写/归一化、软删除及并发写入，**禁止在有冲突数据时直接加索引**。

## 四、技术方案与架构设计

| 层次 | 候选选型 | 版本/依据 | 理由 |
| :--- | :--- | :--- | :--- |
| 后端 | Laravel / PHP | 项目 `composer.json`：^12 / ^8.2 | 沿用现有 Controllers、Policies、Requests、Actions 与 Transformers |
| Web | Blade + AdminLTE + Bootstrap | 项目现有 | 配置页和菜单沿用现有样式 |
| 身份 | Laravel Passport / OIDC | 项目现有 | 首次系统浏览器授权、后续 Token 会话；具体 PKCE 配置待验证 |
| 数据库 | 现有站点数据库 | 以部署环境为准 | 沿用 migrations 和现有模型，具体数据库版本需部署前核对 |
| Android | Kotlin + Android 原生 UI（建议） | 待 Design 确认最低 API Level 与依赖 | 相机扫码与系统浏览器登录均适用 |

分层调用：Android UI / Blade → Web/API Controllers + Form Requests / Policies → CheckoutRequest Actions / Asset 服务 → Eloquent Models → 数据库。API 响应遵循现有 Transformer 与标准 envelope；不暴露原始 Model。增加移动端端点时必须遵守 `api` middleware、FMCS 和逐条实例授权。

**导航设计**：建议在 `settings` 单例中增加 `navigation_visibility` JSON（固定 key 的 allowlist；默认未配置即按旧版显示）；配置页按“左侧一级/二级”“顶部快捷图标”分区。隐藏项只影响 UI，必须保留可恢复设置的入口和账户/退出等必要操作。顶部搜索、通知、菜单折叠等非业务控件的可配置范围将在 Design 逐项列清。

**审批设计**：用户已确认针对申请 ID 增加服务端的“同意并**整单**发放”和“拒绝”动作，基于现有 `pending → fulfilled/canceled`，事务内锁定请求及库存，核查对应 `checkout` 权限、目标用户、Component 目标 Asset、FMCS、余量及幂等性；借出仍复用原有 Checkout 和 Actionlog/通知逻辑。库存不足保持 `pending`，不得部分发放。不得仅依靠客户端顺序调用“先查申请、再单独 Checkout”。

**盘点设计**：条码内容只用于定位，不把二维码中的 URL 当作可信任 API 地址。先按 Asset Tag 精确查询，或按 SN 精确查询；同一 SN 只能定位一条有效资产，异常时拒绝自动盘点。先展示现有值及差异，`assets.audit` 仅可提交 Audit/草稿，`assets.edit` 才可提交经过白名单校验的字段变更；借出归属需走 Checkout/Checkin，不允许直接改 `assigned_to`。

**双地址设计**：仅允许用户明确配置的 HTTPS 内外网地址；分别校验证书、服务器身份和 OAuth issuer/client/redirect 配置。切换时清除当前服务器的请求上下文，不跨环境复用 Token；对可能指向同一数据库的两个地址要验证 OAuth Token/issuer 兼容性，不能假定可无缝复用。账号显示名可保留，Token 放 Android 安全存储，退出时撤销当前 Token。

## 五、数据模型设计（拟新增/扩展，待 Design 确认）

```mermaid
erDiagram
    USERS }o--o{ PERMISSION_GROUPS : "users_groups"
    USERS ||--o{ CHECKOUT_REQUESTS : "发起"
    ASSETS ||--o{ CHECKOUT_REQUESTS : "可选目标资产"
    USERS ||--o{ ASSET_CREATION_SUBMISSIONS : "提交"
    USERS ||--o{ ASSET_CREATION_SUBMISSIONS : "审核"
    ASSET_CREATION_SUBMISSIONS }o--o| ASSETS : "通过后创建"
```

导航可见性拟作为 `settings.navigation_visibility` JSON 字段保存，不另建表；图中仅展示跨实体关系。

| 对象 | 关键字段（设计提议） | 用途与约束 |
| :--- | :--- | :--- |
| `settings` | `navigation_visibility` JSON，可空 | 稳定 menu key → bool；默认全显，但保留 Policy 决定最终可见性 |
| `permission_groups` | 现有 `name`, `permissions` JSON | 幂等预置两个模板，不覆盖同名现有组；新增 `app.login` 等权限需与既有 Group UI、Gate 一致 |
| `checkout_requests` | 拟增 `target_asset_id`（Component 申请）、审批关联元信息按需 | Component 发放目标；拒绝原因和审计信息可复用现有日志或增列，Design 决定；不改变现有状态机 |
| `asset_creation_submissions`（拟新增） | `id`, `submitted_by`, `reviewed_by`, `reviewed_at`, `status`, `scan_kind`, `scan_value`, `asset_tag`, `serial`, `model_id`, `status_id`, `company_id`, `location_id`, `proposed_fields` JSON, `review_note`, `asset_id`, timestamps | 未命中草稿；状态仅 `pending/approved/rejected`；审核时重新查重并经 `StoreAssetRequest` 等效校验创建正式 Asset |
| `assets` | 既有 `asset_tag`, `serial`, `model_id`, `status_id` 等 | DB 唯一策略待存量审计；`serial` 为空、软删除、大小写/格式须明确索引规则 |

## 六、接口设计（**拟新增**，以最终路由清单为准）

| ID | 方法与候选路径 | 用途 | 认证/授权 |
| :--- | :--- | :--- | :--- |
| API1 | `GET /admin/navigation`、`POST /admin/navigation` | 展示/保存全局导航配置（Web） | `auth` + `superuser` |
| API2 | `POST /api/v1/account/request/accessory/{accessory}` | 创建 Accessory 申请 | `app.login` + 申请资格/Company scope |
| API3 | `POST /api/v1/account/request/component/{component}`（扩展） | 附 `target_asset_id` 申请 Component | `app.login` + 目标资产可访问性 |
| API4 | `POST /api/v1/requests/{request}/fulfill` | 同意并发放；请求按 ID、资源类型确定借出目标和数量 | Bearer + 对应资源 `checkout` |
| API5 | `POST /api/v1/requests/{request}/cancel` | 拒绝/取消并记录原因 | Bearer + 对应资源 `checkout` |
| API6 | `POST /api/v1/asset-creation-submissions` | 扫码未命中后提交草稿 | Bearer + `app.login` + `assets.audit` |
| API7 | `GET /api/v1/asset-creation-submissions`、`POST /api/v1/asset-creation-submissions/{id}/review` | 审核列表/审核并正式建档 | Bearer + `assets.create` + Company scope |

**复用**：`GET /api/v1/hardware/bytag/{tag}`、`GET /api/v1/hardware/byserial/{serial}`、`POST /api/v1/hardware/{asset}/audit`、既有 Asset Update、可申请列表、`GET /api/v1/requests`、`POST /api/v1/logout`。实际路由和请求/响应 envelope 必须在 Design 按现有代码与相关 Laravel/Passport 版本文档细化，不能直接把上述候选路径当作已可用。

**建议错误场景**：未登录 401、无权限或跨公司 403、资产/申请不存在 404、重复 SN/Asset Tag/已处理请求及库存不足 409、输入或目标 Asset 校验失败 422（新增 API 使用明确 HTTP 状态；旧 API 保持兼容）。审批与审核应保留操作者、时间、原因及对应 Actionlog；出错不能留下“发放成功但申请仍待处理”的半成品。

## 七、验收标准

- [x] 导航设置只有 Superuser 可保存；清空/隐藏项后无权限者不能因直接输入 URL 越权；刷新页面仍生效；账户、退出及恢复入口可用。——✅ WEB-1 远程端到端 HTTP 实测两轮 22/22 通过（真实登录/CSRF/302/403），PHPUnit 10 用例入库待 CI。
- [x] “系统管理员”“app用户”组模板可重复初始化且不覆盖已有用户/同名组；纯 `app用户` 禁止业务 Web，OAuth 登录与 App API 可用；兼管理组不被错误阻止。——✅ DB-3 迁移幂等 + BIZ-4 `PureAppUserWebAccess` 远程两轮 14/14（含访客回归、兼管理组放行），PHPUnit 13 用例入库待 CI。
- [x] Android 首次 OAuth 登录成功，后续安全自动登录；Token 过期/撤销、2FA/SSO、切换内外网均有可验证处理；不缓存明文密码。——部分验证：MOB-1 模拟器完成普通用户+管理员 OAuth PKCE + 自定义 Scheme 回跳 + Token 撤销（`revoked=1`）+ 内外网切换自动登录 ✅；明文密码零缓存（EncryptedSharedPreferences）✅；2FA/SSO 未启用，不在本轮验证范围。
- [x] 普通用户可申请 Asset、Consumable、Accessory、Component，后者必须绑定可访问的目标 Asset；库存不足、重复申请、跨公司均拒绝。——✅ MOB-1/MOB-2 模拟器四类申请（107–111）+ API-1 远程两轮 HTTP 46/46 + DB 18/18（覆盖库存不足/重复/跨公司 409/422），PHPUnit 32 用例入库待 CI。
- [x] 有对应 `checkout` 权限的审批员可同意并**真实发放**或拒绝并取消；无权限、重复提交、并发处理均不能多发或错发。——✅ BIZ-2 事务内 `lockForUpdate` 防双发/防并发，远程 9/9；MOB-1 经 Android UI 真实发放 108（`checkout_actionlog_id=1892`）/拒绝 109（`state=canceled` 库存不变）。
- [x] 扫描 Asset Tag、SN 的一维码/二维码可精确定位；盘点员仅以 `assets.audit` 提交 Audit；编辑字段需要 `assets.edit`，每次变更有日志。——部分验证：扫码定位经手输等价路径实测命中 `BIZ1-TAG-1`（资产卡解析正确），确认盘点真实写 `last_audit_date`（DB 复验 2026-12-08 21:51:06）✅；`assets.audit` 门禁经能力探测无权限态间接覆盖 ✅；物理真机扫码、`assets.edit` 字段编辑 UI（能力已在 capabilities 暴露，本轮 UI 未实现）留待后续。
- [x] 扫描不存在时可提交草稿；`assets.create` 审核者可通过创建 Asset 或拒绝并记录原因；审前和提交时检查唯一性与必填字段。——✅ MOB-2b 模拟器端到端 + DB 实测：未命中 `MOB2B-TEST-001` 提交→通过建档（新建资产 id=116）；`MOB2B-TEST-002` 拒绝（必填写理由，DB 复验 `review_note` 落库）；唯一性/必填由后端 FormRequest + Action 校验（409/422 契约对齐，分支未逐一触发）。
- [x] DB 对全表（含软删除）SN/Asset Tag 有相应唯一索引/约束；存在历史冲突时不执行破坏性自动清理。——✅ DB-1 迁移在部署库执行成功，SQL 实测唯一约束生效（重复报 ERROR 1062），含软删除域，未做破坏性清理。
- [x] API 和 Web 的 FMCS、Policy、输入校验与测试覆盖相同边界；Android 扫码、断网、权限拒绝及冲突反馈可用。——部分验证：FMCS/Policy/校验侧 ✅（各 Action 与 FormRequest 均有）；Android 手输搜索/未命中/403 反馈 ✅；断网、相机权限被拒回退、401/409/422 分支代码路径与后端契约对齐但本轮未逐一触发实测，留待真机/补测。

## 八、任务拆分与依赖（Analyze 初版记录；执行以下文更新后的任务清单为准）

开发层次顺序：**Database Layer → DAO Layer（现有 Eloquent）→ Business Layer → Presentation Layer**。Android 依赖稳定 API 设计，服务端各层须先完成。

| ID | 层次 | 任务/产出 | 依赖 | 粗估 |
| :--- | :--- | :--- | :--- | :--- |
| DB-1 | Database | 存量 SN/Asset Tag 冲突审计；迁移策略和唯一索引；草稿表及申请扩展字段 | 业务规则 | 2-4 天 |
| DAO-1 | DAO | 草稿 Model、Group 模板/权限持久化、导航设置读取 | DB-1 | 1-2 天 |
| BIZ-1 | Business | 申请按 ID 同意并发放/拒绝，锁、权限、FMCS、日志及失败测试 | DAO-1 | 3-5 天 |
| BIZ-2 | Business | 草稿审核/建档、盘点与编辑字段联动、重复扫描处理及测试 | DAO-1 | 3-5 天 |
| WEB-1 | Presentation | Admin Settings 导航卡片、页面、菜单条件、Web 禁入策略及测试 | DAO-1 | 2-4 天 |
| API-1 | Presentation | Accessory/Component 申请、审批、草稿端点及 API 测试 | BIZ-1、BIZ-2 | 2-4 天 |
| MOB-1 | Presentation | Android 工程、OAuth 登录、安全存储、地址切换（`android/` 工程已落地；`assembleDebug` 与 APK 签名验证通过；Android 14 模拟器完成 OAuth PKCE、四类申请、审批、列表与 Token 撤销验收） | API 认证验证 | 4-7 天 |
| MOB-2 | Presentation | 申请、审批、扫码盘点/差异确认/草稿审核 UI 与端到端测试 | API-1、MOB-1 | 6-10 天 |

**总量粗估**：约 23-41 人日，未含环境部署、第三方 OAuth 配置、扫码机型兼容性及存量数据治理。此功能集显著大于 2 小时-2 天的单次迭代；建议按导航与权限 → 申请/审批 API → 盘点及建档 → Android 客户端分别进入 Design/Build/Verify。估时需在 Design 后重估。

## 九、风险与 Design 阶段待验证事项

1. 登录浏览器 OAuth 需验证当前 Passport 是否具备适用的授权码 + PKCE 客户端配置，以及纯 App Group 的授权页面例外能否覆盖 2FA/LDAP/SAML 全链路；**不得**仅凭用户名签发 Token。
2. `app.login` 需作为 App API 入口门槛，但已有第三方 Token/服务账号不得因新门槛被误伤；角色兼容和历史权限需回归。
3. Component Checkout 的既有业务目标为 Asset；提交时校验目标属于申请人可操作范围，审批时再校验，审批员仅能发放当前 Company 范围内资产。
4. 唯一 SN/Asset Tag 的 DB 约束要与软删除/NULL/大小写和原 `unique_serial` 开关共存；发布前必须提供**只读冲突清单**和由管理员确认的数据治理方案。
5. 扫码 QR 可能是 URL 而非裸 Tag/SN，须解析白名单格式；手机相机权限拒绝后提供手输搜索备用流程。
6. 内网/外网地址可能为同一实例或不同实例；必须验证 TLS、OAuth issuer、回跳域名、Token 隔离及不同服务器数据是否允许切换。
7. `settings` 单例字段和新 Group 初始化须兼容已安装实例的迁移升级及全新安装；新 Android 工程位置、最低 Android 版本、签名/发布渠道需另行确认。

## 十、Analyze 质量门控（历史记录；Design 门控见文末）

- [x] 目标、功能和非目标边界已与用户对齐。
- [x] 主要复用点与缺失能力已通过现有源码定位。
- [x] 分层任务依赖、风险与可验证验收项已列出。
- [ ] OAuth PKCE、存量唯一性、真实部署版本/数据库与 Android 发布环境尚未经环境验证，**Build 前置核查**。
- [x] 用户已确认 Analyze 规格并进入 Design；本轮未改动业务代码、数据库或部署配置。

**Analyze 输出记录**：本 `QUICK_SPEC.md` 的第十一至十六节为后续补充的 Design 详细设计；第八节任务清单仅供追溯，实际执行使用第十五节。

---

## 十一、数据库详细设计

### ER 图

```mermaid
erDiagram
    PERMISSION_GROUPS }o--o{ USERS : users_groups
    USERS ||--o{ CHECKOUT_REQUESTS : requester
    ASSETS |o--o{ CHECKOUT_REQUESTS : target_asset_id
    USERS ||--o{ ASSET_CREATION_SUBMISSIONS : submitted_by
    USERS |o--o{ ASSET_CREATION_SUBMISSIONS : reviewed_by
    ASSETS |o--o| ASSET_CREATION_SUBMISSIONS : created_asset_id
    ASSETS ||--o{ ACTION_LOGS : audit_and_checkout
```

`settings.navigation_visibility` 是现有单例设置的 JSON 列，并非独立实体。`requestable_type/requestable_id` 是现有 polymorphic 关联，指向 Asset、AssetModel、Accessory、Consumable 等；本阶段仅新增 Component 目标 Asset 关联。`ACTION_LOGS` 在图中代表现有 `action_logs`/Actionlog 日志，建表名称以部署 Schema 为准。

### 表结构

#### 表名：`settings`（现有表，新增列）

| 字段 | 类型 | 空 | 默认 | 说明 | 索引 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| id | INT UNSIGNED | NOT NULL | AUTO | 现有主键 | PRIMARY |
| navigation_visibility | JSON 或 LONGTEXT+JSON 校验（依现有 DB） | NULL | NULL | `{"sidebar.assets":false,"top.assets":false}`；仅存显式隐藏，空即保持现状 | 无 |
| created_at/updated_at | TIMESTAMP | 依现表 | 依现表 | 保留旧字段，不重建 | 无 |

#### 表名：`checkout_requests`（现有表，新增列）

| 字段 | 类型 | 空 | 默认 | 说明 | 索引 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| id | INT UNSIGNED | NOT NULL | AUTO | 现有主键 | PRIMARY |
| user_id | INT | NOT NULL | - | 申请人，沿用旧列 | 现有索引 |
| requestable_id/requestable_type | INT/VARCHAR(255) | NOT NULL | - | 现有 polymorphic 资源 | 现有索引 |
| quantity/fulfilled_quantity | INT | NOT NULL | 1/0 | 整单审批：只允许一次增加全部剩余数量；旧流程仍可部分发放 | 现有 |
| state | VARCHAR | NOT NULL | pending | 现有 `pending/fulfilled/canceled`，无独立 approved | 现有 |
| target_asset_id | INT UNSIGNED | NULL | NULL | **仅新 Component App 申请必填**，发放目标 Asset | `idx_checkout_requests_target_asset_id` |
| resolution_note | TEXT | NULL | NULL | 审批拒绝原因；整单发放备注；不替换原申请 `notes` | 无 |
| resolved_by | INT UNSIGNED | NULL | NULL | 拒绝操作者；同意时仍沿用 `fulfilled_by` | `idx_checkout_requests_resolved_by` |
| canceled_at/fulfilled_at | DATETIME | NULL | NULL | 沿用原生命周期字段 | 现有 |
| created_at/updated_at | TIMESTAMP | 依现表 | 依现表 | 沿用旧字段 | 无 |

`target_asset_id` 迁移只给未来请求赋值：历史 Component 申请 `NULL`，移动端不得自动同意此类行，Web 现有选择资产发放流程保持可用。软删除目标资产或 FMCS 不符时同意失败且申请保持 pending。数据库字段只存整数目标 ID；Polymorphic 资源及历史数据不强加不兼容外键。

#### 表名：`asset_creation_submissions`（新表）

| 字段 | 类型 | 空 | 默认 | 说明 | 索引 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| id | BIGINT UNSIGNED | NOT NULL | AUTO | 主键 | PRIMARY |
| submitted_by | INT UNSIGNED | NOT NULL | - | 提交用户 | `idx_asset_submissions_submitter` |
| reviewed_by | INT UNSIGNED | NULL | NULL | 审核用户 | `idx_asset_submissions_reviewer` |
| reviewed_at | DATETIME | NULL | NULL | 审核时间 | 无 |
| status | VARCHAR(16) | NOT NULL | pending | `pending/approved/rejected` | `idx_asset_submissions_status_created` |
| scan_kind | VARCHAR(16) | NOT NULL | - | `asset_tag` 或 `serial`，不可传任意 URL | 无 |
| scan_value | VARCHAR(255) | NOT NULL | - | 解析/修剪后的原始码值，不含服务器 URL | 无 |
| asset_tag | VARCHAR(255) | NOT NULL | - | 拟创建的资产号 | `idx_asset_submissions_asset_tag` |
| serial | VARCHAR(255) | NULL | NULL | 拟创建 SN；未填写可为空 | `idx_asset_submissions_serial` |
| model_id | INT UNSIGNED | NOT NULL | - | 资产型号 | 无 |
| status_id | INT UNSIGNED | NOT NULL | - | Status Label | 无 |
| company_id/location_id | INT UNSIGNED | NULL | NULL | 公司/地点，满足现有 FMCS 规则 | `idx_asset_submissions_company_status` |
| proposed_fields | JSON 或 LONGTEXT+JSON 校验 | NULL | NULL | 限定白名单：`name`, `notes` 等；禁止 assigned_to、采购金额、加密 Custom Fields | 无 |
| review_note | TEXT | NULL | NULL | 拒绝理由或审核备注 | 无 |
| created_asset_id | INT UNSIGNED | NULL | NULL | 同意创建的 Asset ID，至多一次 | UNIQUE |
| created_at/updated_at | TIMESTAMP | NOT NULL | CURRENT_TIMESTAMP | 新表审计时间 | 无 |

草稿允许同码多次提交以便并发审核，但通过审核时必须锁定草稿、重新查找 Asset、再依 DB 唯一约束创建；冲突返回 409，草稿仍 pending。资产不因拒绝被创建。实际外键策略按项目现有字段类型和软删除语义确认，不能直接以 `BIGINT` 引用旧 `INT` 主键。

#### 表名：`assets`（现有表，仅增索引/数据约束）

| 字段 | 类型 | 空 | 默认 | 说明 | 索引 |
| :--- | :--- | :--- | :--- | :--- | :--- |
| id | INT UNSIGNED（以现场 Schema 为准） | NOT NULL | AUTO | 原有主键 | PRIMARY |
| asset_tag | VARCHAR(255) | 旧列可空 | - | 新写入不得空；软删除也不能复用 | `uq_assets_asset_tag_all` |
| serial | VARCHAR(255) | NULL | NULL | 非空 SN 跨全表唯一；无 SN 允许多个 NULL | `uq_assets_serial_all` |
| deleted_at | DATETIME | NULL | NULL | 不参与唯一键，避免删除后复用 | 现有 |

**上线前阻断核查**：检查 `asset_tag` 空/空白、`serial` 非空重复、大小写和空白归一化后重复、被软删除资产冲突；按生产数据库版本/字符集/索引长度做预演。采用数据库的唯一索引对完整列强制唯一（不能用截断前缀导致不同长字符串被误判/漏判）；确认 `serial` 最终列宽和索引能力。启用并锁定 `unique_serial=1`，保证应用规则与 DB 一致。历史冲突由管理员决定处理，不在迁移中自动删除/改号。

### 初始数据（示意 SQL；由幂等 Seeder/数据迁移实现，**不要直接在生产执行**）

```sql
-- 仅在确认同名 Group 不存在时创建；permissions 采用项目现有 JSON 权限格式。
INSERT INTO permission_groups (name, permissions, created_at, updated_at)
VALUES ('系统管理员', '{"superuser":1}', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP);
INSERT INTO permission_groups (name, permissions, created_at, updated_at)
VALUES ('app用户', '{"app.login":1,"assets.view.requestable":1}', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP);
```

应用层 Seeder 实际使用 `firstOrCreate`/查重且绝不覆盖同名既有 Group；另外核验 Consumable、Accessory、Component 可申请列表对应的现有 Gate，必要时为模板增补最小只读权限而非赋予 `checkout`。不批量分组既有用户，也不存服务端明文密码/Token。

### 索引汇总

| 索引名 | 类型 | 字段 |
| :--- | :--- | :--- |
| `uq_assets_asset_tag_all` | UNIQUE | `assets.asset_tag`，含软删除 |
| `uq_assets_serial_all` | UNIQUE | `assets.serial` 非 NULL，含软删除 |
| `idx_checkout_requests_target_asset_id` | INDEX | `checkout_requests.target_asset_id` |
| `idx_checkout_requests_resolved_by` | INDEX | `checkout_requests.resolved_by` |
| `idx_asset_submissions_submitter` | INDEX | `asset_creation_submissions.submitted_by` |
| `idx_asset_submissions_reviewer` | INDEX | `asset_creation_submissions.reviewed_by` |
| `idx_asset_submissions_status_created` | INDEX | `asset_creation_submissions.status,created_at` |
| `idx_asset_submissions_asset_tag` | INDEX | `asset_creation_submissions.asset_tag` |
| `idx_asset_submissions_serial` | INDEX | `asset_creation_submissions.serial` |
| `idx_asset_submissions_company_status` | INDEX | `asset_creation_submissions.company_id,status` |
| `asset_creation_submissions_created_asset_id_unique` | UNIQUE | `asset_creation_submissions.created_asset_id`（NULL 可重复） |

## 十二、接口详细设计

下述均是**待 Build 实现的契约**；现存 API 使用 `Helper::formatStandardApiResponse`（`status/messages/payload`，列表为 `total/rows`），新增端点遵循该风格，不套用通用 `code/data` 模板。统一头：`Authorization: Bearer <token>`、`Accept: application/json`；Web POST 走 Session + CSRF。

| ID | 方法 | 路径 | 功能 | 认证 |
| :--- | :--- | :--- | :--- | :--- |
| WEB1 | GET/POST | `/admin/navigation` | Superuser 查看/保存全站导航 | Web Session + superuser |
| API1 | POST | `/api/v1/account/request/accessory/{accessory}` | Accessory 自助申请 | Bearer + `app.login` + 可申请资格 |
| API2 | POST | `/api/v1/account/request/component/{component}` | 扩展现有端点，保存目标 Asset | Bearer + `app.login` + 可申请资格 |
| API3 | POST | `/api/v1/requests/{request}/fulfill` | 按申请 ID 同意并整单发放 | Bearer + 对应资源 checkout |
| API4 | POST | `/api/v1/requests/{request}/reject` | 拒绝申请并取消该行 | Bearer + 对应资源 checkout |
| API5 | POST | `/api/v1/asset-creation-submissions` | 盘点未命中提交草稿 | Bearer + `app.login` + `assets.audit` |
| API6 | GET | `/api/v1/asset-creation-submissions` | 查询可审核草稿，`offset/limit` | Bearer + `assets.create` |
| API7 | POST | `/api/v1/asset-creation-submissions/{id}/review` | 审核建档/拒绝 | Bearer + `assets.create` |
| API8 | GET | `/api/v1/mobile/capabilities` | App 可用功能权限摘要 | Bearer + `app.login` 或管理权限 |

**WEB1**：GET 展示固定 key（一级菜单如 `sidebar.assets`, `sidebar.settings`, `sidebar.requests`，子项 `sidebar.assets.audit` 等；顶部 `top.assets`、`top.licenses`、`top.accessories`、`top.consumables`、`top.components`、`top.users`、`top.search`, `top.create`, `top.alerts`）。POST 请求 `{ "hidden": ["sidebar.assets","top.assets"] }`，仅接受服务端 allowlist 内的 key，保存为 key→false。保留顶部账号/退出、菜单开关和 Superuser 设置恢复入口；父菜单隐藏时子项不渲染，不修改 Policy。成功 302 返回 settings 页并提示；未知 key 422；非 Superuser 403。

**API1**：`POST` 请求 `{ "quantity": 1, "notes": "申请一套" }`；仅可申请已标记 requestable、FMCS 可访问的 Accessory，quantity 正整数且库存足够是**审批时**最终判定；申请时不预占库存。复用 `CreateCheckoutRequestAction`，并将 quantity 传入；成功 200 `{ "status":"success","messages":"...","payload":{"request_id":123,"state":"pending"} }`。该 Action 现返回 bool，Build 须使新流程取得新申请 ID 且保持既有调用兼容。

**API2**：沿用现存 `POST /api/v1/account/request/component/{component}`；新 App 请求 `{ "target_asset_id": 88, "quantity": 2, "notes": "更换内存" }`。目标须为申请人可操作且与 Component 公司兼容的有效 Asset；审核时重新核验。历史 Web/第三方请求仍可不带 `target_asset_id`；移动端对此类申请只显示“需 Web 完成”，不可自动发放。成功响应同 API1。`quantity` 由库存约束限制，不能把客户端给的目标 ID 直接透传 Checkout。

**API3**：`POST /api/v1/requests/123/fulfill` 请求 `{ "note":"已交付" }`，`quantity` 由 `remainingQuantity()` 决定，不允许客户端减量。Asset 借给申请人，Accessory/Consumable 借给申请人，Component 借给申请时选定 Asset；AssetModel 历史请求无具体 Asset，返回 422 引导现有 Web 选择流程。成功 200 `{ "status":"success","messages":"...","payload":{"request_id":123,"state":"fulfilled","fulfilled_quantity":2,"checkout_actionlog_id":456} }`。先锁请求再锁库存/Asset，完整校验并提交发放、日志、请求状态；无任一环节成功则回滚；通知在事务提交后发送。与原 Checkout 事件钩子的重复结算须统一为一次（不重复 Actionlog 或通知）。

**API4**：请求 `{ "reason":"需求不符合", "note":"" }`，reason 必填 1-1000 字；只能拒绝 pending 请求，按 ID 锁定并保存 `state=canceled,canceled_at,resolved_by,resolution_note`。Asset 申请要同步修正 `requests_counter`，不能借用只按物品+当前用户取消的旧 API。成功 200 `{ "status":"success","messages":"...","payload":{"request_id":123,"state":"canceled"} }`。

**API5**：请求 `{ "scan_kind":"serial","scan_value":"SN0001","asset_tag":"TAG0001","serial":"SN0001","model_id":1,"status_id":2,"company_id":1,"location_id":3,"proposed_fields":{"name":"工作站"} }`。扫码未命中仅给出建档入口，服务端再次查重和鉴权；冲突 409；缺字段/跨公司 422/403。成功 201 envelope 中包含 `submission_id`、`status=pending`，不创建 Asset。

**API6**：请求 `?offset=0&limit=50&status=pending`（最多 500，FMCS 和逐项授权）；响应 `{ "total":1,"rows":[{"id":10,"status":"pending","asset_tag":"TAG0001","serial":"SN0001","submitted_by":{"id":2,"name":"..."},"created_at":"..."}] }`，具体日期/字段由专用 Transformer 包装，禁止返回任意 `proposed_fields` 敏感原值。

**API7**：请求 `{ "decision":"approve","review_note":"已核对" }` 或 `{ "decision":"reject","review_note":"序列号不符" }`；拒绝理由必填。批准时读取草稿白名单、再校验 `model_id/status_id/company_id` 和现有资产规则，在同一事务创建 Asset 与审核记录；成功 200 `{ "status":"success","messages":"...","payload":{"submission_id":10,"status":"approved","asset_id":101} }`，拒绝 `asset_id=null`。并发审单返回 409，不新建重复资产。

**API8**：只输出允许操作的布尔值 `{ "status":"success","messages":null,"payload":{"request":true,"approve":{"assets":false,"consumables":false,"accessories":false,"components":false},"audit":false,"asset_edit":false,"asset_creation_review":false} }`；仅作为 App UI 提示，服务端 Policy 每次重新校验。

**现有能力复用**：`GET /api/v1/account/requestable/{hardware,accessories,consumables,components}`、`GET /api/v1/account/requests`、`GET /api/v1/requests`、`GET /api/v1/hardware/bytag/{tag}`、`GET /api/v1/hardware/byserial/{serial}`、`POST /api/v1/hardware/{asset}/audit`、现有资产编辑接口、`POST /api/v1/logout`。`GET /api/v1/requests` 需增加 `target_asset` 的安全 Transformer 字段。`byserial` 返回多条时，即便目标是全表唯一，也要在切换期阻止 App 自动更新而非取第一条。

| 错误码（HTTP） | 适用情况 | 响应 `status/messages/payload` |
| :--- | :--- | :--- |
| 400 | 扫码格式非法或 URL 不受信任 | error/具体原因/null |
| 401 | Token 不存在/过期 | error/需重新登录/null |
| 403 | 无 Group/Gate 权限或 FMCS 越界 | error/权限不足/null |
| 404 | 申请、目标或资产不存在 | error/不存在/null |
| 409 | 已处理请求、库存不足、全表唯一冲突、并发审核冲突 | error/冲突详情（脱敏）/null |
| 422 | 参数、状态、型号、目标 Asset 或字段白名单不合法 | error/验证错误/null |

新端点统一这些 HTTP 语义；既有 API 中部分错误响应 HTTP 200，Android 兼容层必须同时检查 envelope 的 `status`，不能仅依赖 HTTP 码。

## 十三、类详细设计

### 类图

```mermaid
classDiagram
    class NavigationSettingsController {
      +index() View
      +update(UpdateNavigationSettingsRequest) RedirectResponse
    }
    class NavigationVisibility {
      +isVisible(string) bool
      +allowedKeys() array
      +saveHidden(array) void
    }
    class CheckoutRequest {
      +target_asset_id int
      +remainingQuantity() int
    }
    class CheckoutRequestController {
      +storeAccessory(StoreAccessoryRequest) JsonResponse
      +storeComponent(StoreComponentRequest) JsonResponse
    }
    class RequestDecisionController {
      +fulfill(FulfillRequest,CheckoutRequest) JsonResponse
      +reject(RejectRequest,CheckoutRequest) JsonResponse
    }
    class ResolveCheckoutRequestAction {
      +fulfill(CheckoutRequest,User,string) CheckoutRequest
      +reject(CheckoutRequest,User,string) CheckoutRequest
    }
    class AssetCreationSubmissionController {
      +index(SubmissionFilterRequest) array
      +store(StoreAssetSubmissionRequest) JsonResponse
      +review(ReviewAssetSubmissionRequest,AssetCreationSubmission) JsonResponse
    }
    class AssetCreationSubmission {
      +status string
      +proposed_fields array
    }
    class AssetSubmissionReviewAction {
      +approve(AssetCreationSubmission,User,string) Asset
      +reject(AssetCreationSubmission,User,string) AssetCreationSubmission
    }
    NavigationSettingsController --> NavigationVisibility
    CheckoutRequestController --> CheckoutRequest
    RequestDecisionController --> ResolveCheckoutRequestAction
    ResolveCheckoutRequestAction --> CheckoutRequest
    AssetCreationSubmissionController --> AssetSubmissionReviewAction
    AssetSubmissionReviewAction --> AssetCreationSubmission
```

图中类名为候选名称；`App\Http\Controllers\Api\CheckoutRequest` 已存在，图中的 `CheckoutRequestController` 指**扩展现有控制器**而非新建同名类；`RequestDecisionController` 是新类。新增业务类按现有 `app/Actions/`、`app/Models/`、`app/Http/Controllers/` 布局，不增加基础目录。

### 核心类与方法

| 类 | 职责与依赖 | 核心方法（签名为目标契约） |
| :--- | :--- | :--- |
| `NavigationSettingsController`（Web） | 读取 `Setting`、调用导航服务；通过 Superuser Policy，返回 Blade | `index(): View`；`update(UpdateNavigationSettingsRequest $request): RedirectResponse` |
| `NavigationVisibility`（业务类） | 统一 key 注册/默认显示/持久化，避免在 Blade 中直接解析 JSON | `allowedKeys(): array`；`isVisible(string $key): bool`；`saveHidden(array $keys): void` |
| `App\Http\Controllers\Api\CheckoutRequest`（扩展） | Accessory 申请与 Component 申请目标校验，仅适配 HTTP/Transformer | `storeAccessory(StoreAccessoryRequest $request, Accessory $accessory): JsonResponse`；`storeComponent(StoreComponentRequest $request, Component $component): JsonResponse` |
| `CreateCheckoutRequestAction`（扩展） | 保留现有去重、通知和 Actionlog；事务内保存 Component 目标 Asset、请求数量，返回申请 ID | `run(Model $item, User $user, ?int $qty = 1, ?string $startDate = null, ?string $endDate = null, ?string $notes = null, ?Asset $targetAsset = null): CheckoutRequest`（返回值变动先核实全部调用点，必要时新增包装方法而不破坏旧 bool 契约） |
| `RequestDecisionController`（API，新类） | 按申请 ID 接入请求验证、动作、Transformer；不直接写 Eloquent | `fulfill(FulfillRequest $request, CheckoutRequest $checkoutRequest): JsonResponse`；`reject(RejectRequest $request, CheckoutRequest $checkoutRequest): JsonResponse` |
| `ResolveCheckoutRequestAction`（业务类） | 逐行 Policy/FMCS 校验，锁申请+库存，整单发放/拒绝、仅一次日志 | `fulfill(CheckoutRequest $request, User $reviewer, ?string $note): CheckoutRequest`；`reject(CheckoutRequest $request, User $reviewer, string $reason): CheckoutRequest` |
| `AssetCreationSubmission`（Model） | 草稿状态、提交者、审核者、正式 Asset 关联，防止越权读取 JSON | `submitter(): BelongsTo`；`reviewer(): BelongsTo`；`asset(): BelongsTo` |
| `AssetSubmissionReviewAction`（业务类） | 锁草稿、校验资产全表唯一、创建 Asset 或拒绝，保留操作者 | `approve(AssetCreationSubmission $submission, User $reviewer, ?string $note): Asset`；`reject(AssetCreationSubmission $submission, User $reviewer, string $reason): AssetCreationSubmission` |
| `AssetCreationSubmissionController`（API） | 申请草稿和审核入口，Transformer 隐藏内部/敏感字段 | `index(SubmissionFilterRequest $request): array`；`store(StoreAssetSubmissionRequest $request): JsonResponse`；`review(ReviewAssetSubmissionRequest $request, AssetCreationSubmission $submission): JsonResponse` |
| `AssetCreationSubmissionsTransformer` | 列表详情标准化；输出必要审查字段，不暴露加密字段 | `transformSubmissions(Collection $rows, int $total): array` |
| `PureAppUserWebAccess`（Web Middleware） | 只封锁纯 App 用户业务 Web，明确豁免 OAuth/登录/2FA/回跳，不影响管理员 | `handle(Request $request, Closure $next): Response` |
| `MobileCapabilitiesController`（API） | 只读汇总 App 权限位；实际动作仍逐项鉴权 | `show(Request $request): JsonResponse` |

**发放内部契约**：不得从新 Controller 经 HTTP 调用现有 Checkout Controller，也不可把其 JsonResponse 成功当成 DB 原子性。提取原有 Asset/Accessory/Consumable/Component Checkout 的共享可复用写入动作（保留所有 Web/API 行为和已有事务锁），在 `DB::transaction` 内先 `lockForUpdate` 请求，再锁库存/目标并整单交付，最后由既有 `FulfillCheckoutRequestAction` 结算请求（必须在同一事务）；事务后发送通知。仅处理本文四类新 App 申请；Legacy AssetModel/License 请求由既有 Web 流程负责。失败时返回结构化异常；做跨 Web/API 的回归测试，避免重构造成双重结算和重复邮件。

**Asset 编辑与盘点**：Android 展示 `AssetsTransformer` 的可见字段；盘点只调既有 Audit。用户显式更改字段时另调用现有资产 Update，白名单仅 `name`, `serial`, `asset_tag`, `model_id`, `status_id`, `location_id`, `notes`（具体提交字段取决于现有 API 是否支持 PATCH 及字段规则）；要求 `assets.edit`、逐实例 Company 校验与 Actionlog。避免先编辑后盘点而后一步失败造成“仿佛一起提交”的错觉：UI 分两次提交并分别显示结果；若产品要求全有或全无，Build 应新增单事务服务而不能串联两个 HTTP 请求。

### Android 模块边界（建议）

| 类/组件 | 方法职责 | 约束 |
| :--- | :--- | :--- |
| `ServerProfileStore` | `selectProfile(mode)`、`saveValidatedUrl(mode,url)` | 仅保存内/外网 profile 与非敏感元数据；不持久化密码 |
| `AuthSessionRepository` | `authorize(profile)`、`refresh(profile)`、`logout(profile)` | 系统浏览器 Authorization Code + PKCE；Token 按 profile/issuer 隔离、加密保存 |
| `SnipeApiClient` | `request(profile,endpoint,payload)` | HTTPS、证书校验、envelope/HTTP 双重判错；禁止把扫描 URL 直接拼接为服务器地址 |
| `RequestRepository` | `submit(item,qty,targetAsset)`、`fulfill(id)`、`reject(id,reason)` | 服务端决定权限与实际对象，UI 不自行更改请求状态 |
| `InventoryRepository` | `findByTagOrSerial(code)`、`audit(id,changes)`、`submitMissingDraft(payload)` | 相机解码/格式校验、查重与人工确认 |

最低 Android API Level、扫码 SDK 和发布签名依赖需要在独立 Android 工程批准后冻结；不擅自向现有 Laravel 工程引入 Gradle 或新依赖。

## 十四、安全设计

### 认证方式

- **机制**：首次用系统浏览器发起 Authorization Code + PKCE（或部署环境 OIDC 等效公共客户端流程），登录页复用系统 2FA/SAML/LDAP；不使用 Password Grant、嵌入式 WebView 登录或仅凭用户名换 Token。授权回跳 URI/Android App Link、state、code_verifier/challenge、issuer、client_id 均按服务器 profile 校验。
- **有效期**：现有 `AuthServiceProvider` 从 `config('passport.expiration_years')` 配置 access/refresh/personal token 为年级别，不能在文档中臆定为“X 小时”；Build 必须核实真实配置并评估 App 用短期 token/刷新、管理员撤销、用户被禁用后的立即失效规则。暂不修改全站过期时间以免破坏既有第三方客户端。
- **移动客户端注册**：现有免认证 `GET /api/v1/client` 会创建空 secret 的 OAuth client，需验证是否可用于 PKCE、公有客户端 redirect URI 白名单及未授权创建问题；若不满足，使用管理员预置的 Public Client 替换移动端使用方式，限制回跳 URI，不通过任意域名自动建 client。
- **自动登录**：初次验证后允许设备安全存储刷新凭据；设备锁屏/密钥库丢失、账号禁用、用户主动退出均强制重新授权。账号仅作下次登录提示，不得作为认证依据。

### 权限控制

| 角色/能力 | Web | App 申请 | App 审批 | App 盘点 | 新建草稿审核 | 导航配置 |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| 系统管理员 (`superuser`) | 全部 | 可 | 全部资源 | 可 | 可 | 可 |
| 纯 `app用户` (`app.login`) | 仅 OAuth/认证必要页 | 四类，仅本人的请求 | 否 | 否 | 否 | 否 |
| `app用户` + `assets.audit` | 仅 OAuth/认证必要页 | 四类 | 否 | 可盘点/提交草稿 | 否 | 否 |
| 具备某类 `checkout` 的 Group | 原有规则 | 依既有/授予的 App 能力 | 仅对应类型 | 按 `assets.audit` | 按 `assets.create` | 否 |
| 管理员/其他管理 Group + `app用户` | 管理优先 | 按 Gate | 按 Gate | 按 Gate | 按 Gate | Superuser 才可 |

Group 模板的 `app.login` 表示允许 Android 移动端认证和新 App 专用端点，不给客户端直接“自发放”的权限；四类申请资格与资源的 `requestable`、本人身份及 FMCS 共同校验。现有 API 保留对既有 Token 集成方兼容，新端点不允许因 App 前端隐藏功能而绕过后台 Policy。纯 App 用户 Web 禁入判据是“拥有 `app.login` 且没有有效管理权限”；优先按有效权限而非 Group 名称判断。`superuser` 作为设置唯一管理员（普通 `admin` 不可修改）。

### 数据加密与边界

- **传输**：内外网均强制 HTTPS，校验证书/域名，不降级 HTTP；内网自签证书需要受控企业 CA 分发，不关闭校验。Android Token 使用 Android Keystore 背书的加密存储；服务端密钥放 `.env`。
- **扫描**：仅解析预定义 Tag/SN 格式；QR 若含 URL 仅从受信域名和已知路径提取 Tag，不能将扫描内容当作服务端 URL、OAuth redirect 或 SQL 条件。
- **幂等**：拒绝与发放在数据库事务中锁定请求并核查 pending；相同请求二次提交返回 409；库存行锁和 DB 唯一键是最后防线。
- **字段**：盘点/草稿不接受任意 `proposed_fields`；创建正式 Asset 经现有 Model/FormRequest 等效校验；受保护 Custom Fields/采购金额不从 App 返回；日志中不记录 Token、完整敏感二维码或明文密码。
- **跨公司**：FMCS 同时校验申请人、物品、Component 目标 Asset、盘点对象、草稿和审核者 Company；`withoutGlobalScopes()` 仅在必要的受控错误判定中使用，绝不作为授权捷径。

### APK 分发与登录页下载入口（内/外网各一套）

要求：
1. Web 登录页固定展示 Android APK 下载入口；
2. 内网/外网各提供一个 APK（不依赖手工配置 URL）；
3. APK 在部署时自动同步到固定目录。

**实现策略（无需按环境再配置 URL）**：
1. APK 文件放在项目根目录 `apk/` 下，由 Web 路由 `/apk/{internal|external}` 提供下载。
2. 登录页直接渲染固定的两条下载链接（通过 `route('apk.download', ...)` 自动使用当前访问的域名/协议生成 URL）。

**文件命名约定（固定）**：
- 内网：`apk/snipeit-android-internal.apk`
- 外网：`apk/snipeit-android-external.apk`

**部署约定（推荐）**：
- 部署时将两份 APK 同步到目标实例的项目根目录 `apk/`（或挂载宿主机目录到容器 `/var/www/html/apk/`）。
- 应用层仅负责下载分发，不参与构建 APK；更新版本只替换上述两个文件，URL 永久不变。

## 十五、更新后的任务清单

### 开发顺序（强制执行）

Database Layer → DAO Layer → Business Layer → Presentation Layer；Android 依赖已稳定并经测试的后端契约。每项任务：执行前检查 → 编写相应测试 → 实现 → 运行测试 → 同步文档。

#### Database Layer

| ID | 任务 | 产出 | 依赖 |
| :--- | :--- | :--- | :--- |
| DB-0 | 只读检测生产 DB 版本/字符集、全表重复 SN/Tag、软删除/空白和索引长度；确定冲突治理 | 检查报告与上线门槛 | 无 |
| DB-1 | 增加全表唯一索引；应用层拒绝新空 Asset Tag/重复 SN，核对旧 `unique_serial` | migration + 回滚说明 + 测试 | DB-0 |
| DB-2 | 增 `settings.navigation_visibility`、`checkout_requests` 目标与处理字段、`asset_creation_submissions` | migration + 约束 + 测试 | DB-0 |
| DB-3 | 幂等预置两组权限模板；不改已有账户 | Seeder/数据迁移 + 测试 | DB-2 |

#### DAO Layer

| ID | 任务 | 产出 | 依赖 |
| :--- | :--- | :--- | :--- |
| DAO-1 | 扩展 Setting/CheckoutRequest Model；新增 AssetCreationSubmission Model 及关联/作用域 | Eloquent Model + Action + 测试 | DB-2 |
| DAO-2 | 将导航 key allowlist 与 Group 能力映射统一读取 | `NavigationVisibility` 的持久化层 + 测试 | DB-3 |

#### Business Layer

| ID | 任务 | 产出 | 依赖 |
| :--- | :--- | :--- | :--- |
| BIZ-0 | ✅ 已完成（受控 PoC 冻结）：部署容器只读探测并冻结认证方案 | 见 ACCEPTANCE.md BIZ-0 记录 | DB-0 |
| BIZ-1 | 扩展申请动作，附 Component 目标和 Accessory 数量；复用通知/去重 | Action + Policy + 测试 | DAO-1 |
| BIZ-2 | 提取并复用四类 Checkout 写入，实施申请 ID 整单发放/拒绝事务 | Action + 并发/回滚/权限/FMCS 测试 | BIZ-1 |
| BIZ-3 | 盘点字段分权、草稿提交/审核建档、审前再查重 | Action + Policy + 测试 | DB-1, DAO-1 |
| BIZ-4 | 纯 App 用户业务 Web 禁入及 OAuth 豁免；既有第三方 Token 不受新规则误伤 | Middleware/Gate + 测试 | BIZ-0, DAO-2 |

#### Presentation Layer

| ID | 任务 | 产出 | 依赖 |
| :--- | :--- | :--- | :--- |
| WEB-1 | Admin Settings 卡片、导航页面与左右菜单显示规则、恢复入口和 breadcrumb | Blade/Controller/FormRequest + 测试 | DAO-2, BIZ-4 |
| API-1 | Accessory/Component 申请；统一按请求 ID 整单审批/拒绝；Capabilities | Controller/Transformer/FormRequest + API 测试 | BIZ-2, BIZ-4 |
| API-2 | 草稿列表/提交/审核；资产按 SN/Tag 查询、Audit/Update 兼容适配 | Controller/Transformer/FormRequest + API 测试 | BIZ-3 |
| APP-1 | Android 独立工程（经批准布局），OAuth、Token 安全存储、双地址与配置迁移 | 客户端工程 + 登录/切换测试 | BIZ-0, API-1 |
| APP-2 | 四类申请、按权限审批、摄像头扫码盘点、未命中草稿提交/审核 | App UI + 设备/端到端测试 | APP-1, API-2 |

### 依赖图

```mermaid
graph LR
    DB0[DB-0 存量核查] --> DB1[DB-1 唯一索引]
    DB0 --> DB2[DB-2 表结构]
    DB2 --> DB3[DB-3 Group]
    DB2 --> DAO1[DAO-1 Model]
    DB3 --> DAO2[DAO-2 设置/能力]
    DAO1 --> BIZ1[BIZ-1 申请]
    BIZ1 --> BIZ2[BIZ-2 整单发放]
    DB1 --> BIZ3[BIZ-3 盘点草稿]
    DAO1 --> BIZ3
    DB0 --> BIZ0[BIZ-0 OAuth验证]
    BIZ0 --> BIZ4[BIZ-4 Web禁入]
    DAO2 --> BIZ4
    DAO2 --> WEB1[WEB-1 导航界面]
    BIZ4 --> WEB1
    BIZ2 --> API1[API-1 申请审批]
    BIZ4 --> API1
    BIZ3 --> API2[API-2 草稿盘点]
    BIZ0 --> APP1[APP-1 Android基础]
    API1 --> APP1
    APP1 --> APP2[APP-2 业务UI]
    API2 --> APP2
```

### 测试矩阵与追踪

| 验收需求 | 设计项 | 必测场景 |
| :--- | :--- | :--- |
| F1 导航 | WEB1/DB-2/DAO-2 | Superuser 保存、默认兼容、隐藏父项、无权用户直接 URL 不越权 |
| F2 登录/F7 地址 | BIZ-0/BIZ-4/APP-1 | 首次浏览器授权、续期/注销、2FA、不同 issuer/profile Token 隔离、证书错误 |
| F3 申请/F4 审批 | DB-2/BIZ-1/BIZ-2/API-1 | 四类正常/重复/越权/跨公司/库存不足/整单原子回滚/并发两审 |
| F5 盘点/F6 建档 | DB-1/BIZ-3/API-2/APP-2 | SN/Tag 查找、权限分离、同码冲突、草稿通过/拒绝、重复审批、软删除不复用 |
| F8 Group | DB-3/BIZ-4/API-1 | 组模板幂等、老账号不变、纯 App 禁 Web、管理组优先、API Token 兼容 |

## 十六、Design 质量门控与 Build 前置条件

- [x] 数据库 ER、表结构、初始数据和索引方案已形成（**生产现状尚待实测**）。
- [x] 已有/拟新增接口区分、请求/响应/错误语义已定义。
- [x] 核心类、方法、授权与原子事务边界已定义。
- [x] Database → DAO → Business → Presentation 的任务与依赖已更新。
- [x] 设计与 Analyze 阶段用户确认项一致：全站导航、四类申请、整单审批、历史全表唯一、OAuth 首次验证后免密、缺失资产待审建档。
- [ ] **Build 前必须实测**：部署数据库版本/重复数据与唯一索引预演；Passport Public Client + PKCE/2FA/双地址回跳；Android 工程路径、最低 Android 版本与依赖审批。未通过时不得执行对应迁移或实现不安全的登录替代方案。
- [ ] 说明文档进度在本次 Design 完成后同步。

**下一阶段**：Build。只有前置检查通过并经阶段确认后，才按任务顺序实施代码；本文件不表示数据库或 App 已创建。

## 十七、MOB-2 正式用户端 UI 设计（2026-12-08）

### 17.1 本轮范围与已确认决策

| 决策项 | 结论 |
| :--- | :--- |
| 本轮边界 | 登录引导 + 主框架 + 四类申请 + 审批列表/发放/拒绝；**扫码盘点、差异确认、草稿审核 → MOB-2b** |
| 视觉方案 | Material 3（项目已引入 `com.google.android.material:material:1.12.0`） |
| 扫码实现 | ZXing embedded（纯本地依赖，不依赖 GMS），在 MOB-2b 落地 |
| 现有调试骨架 | 迁移为独立“诊断”页，**仅 debug 构建可见**（release 不编译、不可达），避免误触写库 |

后端与数据库**无改动**：本轮只改 Android Presentation 层，全部复用 API-1/API-2 已交付端点。

### 17.2 信息架构

```text
启动
 ├─ 已授权且 Token 可用 → 主界面
 └─ 未授权/失效 → 登录引导页（欢迎 + 服务器配置 + OAuth）
主界面（BottomNavigation）
 ├─ 申请：资产 | 配件 | 耗材 | 组件
 ├─ 审批：待处理申请列表（仅具备 checkout 权限的账号可见）
 ├─ 盘点：占位（MOB-2b 启用）
 └─ 我的：账号/服务器状态、切换内外网、退出登录、关于（长按进入诊断页，仅 debug）
```

### 17.3 交互流程

1. **首次登录**：欢迎页 → 选择/填写服务器地址（内网、外网各一条，仅接受 `https://`）→ 系统浏览器 OAuth（PKCE）→ 自定义 Scheme 回跳 → 缓存 Token → 进入主界面。
2. **自动登录**：启动时读取当前 profile 的 `AuthState`，有效则直接进主界面；过期/缺失则回登录引导并给出原因。
3. **申请**：分类 Tab → 可申请列表（加载/空/错误态）→ 详情弹层（数量、备注；组件必须选择目标资产）→ 提交 → 结果回执（成功/重复申请/库存不足/越权）。
4. **审批**：列表默认只展示 `pending`，下拉刷新；卡片展示类型、资源、申请人与时间 → 发放或拒绝（必填备注/理由）→ **二次确认** → 回执 → 列表刷新移除该条。
5. **退出**：调用 `POST /api/v1/logout`（best-effort）→ 清理该 profile 的 AuthState 与状态缓存 → 回登录引导。

### 17.4 组件与类设计（复用优先）

| 新增/改造 | 说明 |
| :--- | :--- |
| `LoginActivity` + `activity_login.xml` | 欢迎页、内/外网地址输入与切换、登录按钮、错误提示 |
| `MainActivity` + `activity_main.xml`（重写） | 承载 `Fragment` + `BottomNavigationView`，不再平铺调试控件 |
| `RequestsFragment` / `ApprovalsFragment` / `ProfileFragment` | 申请、审批、我的 |
| `RequestsViewModel` / `ApprovalsViewModel` | `StateFlow` 暴露 UI 状态（Loading/Empty/Error/Content），不引入 Hilt/Room |
| `RequestableAdapter` / `ApprovalAdapter` | `RecyclerView` 列表与空态 |
| `DiagnosticsActivity`（`src/debug`） | 现有联调界面整体迁移，含四类申请/审批/诊断按钮与状态文本 |
| 复用 | `SnipeItApi`、`ServerProfileStorage`、`AuthStateStorage`、`ActiveSession`、`SnipeItOAuth` 保持不变语义 |

新增依赖（需批准）：`androidx.recyclerview`、`androidx.fragment:fragment-ktx`、`androidx.lifecycle:lifecycle-viewmodel-ktx`、`androidx.swiperefreshlayout`；扫码依赖（ZXing）留到 MOB-2b。

### 17.5 数据契约（全部复用现有封装）

| 界面动作 | 现有方法 | 备注 |
| :--- | :--- | :--- |
| 可申请资源列表 | `pingRequestablesHardware/Accessories/Consumables/Components` | 本轮需解析 `rows` 分页字段 |
| 四类申请提交 | `requestAsset/requestAccessory/requestComponent/requestConsumable` | 组件带 `target_asset_id`；配件带数量与备注 |
| 审批列表 | `listRequests(offset, limit)` | 客户端过滤 `state=pending` |
| 发放 / 拒绝 | `fulfillCheckoutRequest` / `rejectCheckoutRequest` | 均需备注/理由 |
| 退出 | `logout` | 204 视为成功 |

**待确认**：现有封装无“当前账号”接口；“我的”页默认只展示服务器地址、profile 与登录状态，不调用未验证的 `/api/v1/users/me`。若需要显示姓名/邮箱，需先实测该端点再补封装。

### 17.6 权限与错误态

- `403`：审批 Tab 隐藏或显示“无权审批”；不得以 UI 隐藏替代服务端鉴权。
- `401`：清理该 profile 会话并要求重新登录，不静默重试。
- 证书/网络错误：明确提示“证书不受信任/网络不可达”，**不提供跳过校验选项**。
- `409/422`：直接展示后端 `messages`，不吞错。

### 17.7 任务拆分（Presentation 层）

| ID | 任务 | 依赖 |
| :--- | :--- | :--- |
| MOB-2-1 | 工程结构调整：新增依赖、诊断页迁入 `src/debug`、正式 `MainActivity` 骨架 | MOB-1 |
| MOB-2-2 | 设计系统：M3 配色/圆角/字体、品牌图标、深浅色 | MOB-2-1 |
| MOB-2-3 | 登录引导：欢迎页、服务器配置、OAuth 触发、自动登录判定 | MOB-2-2 |
| MOB-2-4 | 主框架：底部导航、我的页（服务器状态/切换/退出） | MOB-2-3 |
| MOB-2-5 | 申请：分类与可申请列表（分页、空/错误态） | MOB-2-4 |
| MOB-2-6 | 申请：提交表单与结果反馈（组件选目标资产） | MOB-2-5 |
| MOB-2-7 | 审批：列表、权限门控、下拉刷新 | MOB-2-4 |
| MOB-2-8 | 审批：发放/拒绝 + 二次确认 + 结果刷新 | MOB-2-7 |
| MOB-2-9 | 模拟器端到端回归、清洁构建、APK 双通道同步 | MOB-2-3～2-8 |

### 17.8 验收标准

- [x] 首次安装可通过欢迎页配置内/外网地址并完成 OAuth PKCE，重启后自动登录。
- [x] 主界面 3 个业务 Tab 可切换，列表具备加载/空/错误三态。
- [x] 四类申请均可完成；组件必须绑定可访问的目标资产；重复/越权/库存不足有明确提示（写路径沿用 MOB-1 真实 UI 验证，本轮未重复提交）。
- [x] 审批仅对有权限账号可见；发放后 `fulfilled` 并移出列表，拒绝后 `canceled`（列表、权限与二次确认已实测，真实写操作沿用 MOB-1）。
- [ ] 退出登录撤销 Token 并清理本地状态（逻辑复用 MOB-1 已验证实现，本轮为避免撤销联调 Token 未执行）。
- [x] 诊断页入口仅在 debug 构建可用（长按版本号已实测），`release` 不可达（`exported=false` + `BuildConfig.DEBUG` 门控）。
- [x] 仍强制 HTTPS 与完整证书校验，无明文密码、无 Token 落库明文。

> 验收记录与构建产物详见 [ACCEPTANCE.md](./ACCEPTANCE.md) 的 MOB-2 证据节。

### 17.9 风险

1. 可申请列表的分页字段（`rows/total`）需实测，避免再次出现响应截断类解析问题。
2. 无 `users/me` 时“我的”页信息有限，需产品确认是否补充。
3. 审批列表若数据量增长，客户端过滤 `pending` 会漏数据，后续需服务端过滤参数。
4. Material 3 组件在 `minSdk 23` 的降级表现需回归。

## 十八、MOB-2b 扫码盘点与草稿审核 UI 设计（2026-12-08）

### 18.1 本轮范围与已确认决策

| 决策项 | 结论 |
| :--- | :--- |
| 本轮边界 | 扫码定位资产 → 展示 → 确认盘点（Audit）；扫码未命中 → 提交建档草稿；待审核草稿列表 → 通过建档 / 拒绝留痕。**后端与数据库零改动**，全部复用 API-2 已交付端点 + 既有 `hardware` audit/lookup 端点。 |
| 扫码实现 | `com.journeyapps:zxing-android-embedded:4.3.0` + `com.google.zxing:core`（ZXing 内嵌，不依赖 GMS；用户已在 MOB-2 决策中预批准）。 |
| minSdk | 由 23 提升至 **24**。原因：zxing core 3.4.x 默认要求 API 24+，API 23 运行时会崩溃；Android 7.0+ 覆盖主流设备。若需回退到 23，可显式锁定 `zxing:core:3.3.3` 并加 manifest `tools:overrideLibrary`（更脆弱，默认不取）。 |
| 盘点 Tab 结构 | 原占位 `nav_audit` 启用，承载两块：①扫码盘点（`assets.audit` 能力可见）②待审核建档草稿（`asset_creation_review` 能力可见）。能力探测走 `GET /api/v1/mobile/capabilities`。 |
| 真实写操作 | 盘点（写 `last_audit_date`）、草稿提交、审核通过/拒绝均为真实写库；验证时用受控测试数据，完成后如实记录。 |
| 不变项 | 仍强制 HTTPS 与完整证书校验；无明文密码 / Token；不修改 `status_id`（盘点只更新审计字段，沿用后端约束）；不直接改 `assigned_to`。 |

### 18.2 信息架构

```text
盘点 Tab（InventoryFragment）
 ├─ 能力探测 /mobile/capabilities
 │    ├─ audit=true        → 显示【扫码盘点】区
 │    └─ asset_creation_review=true → 显示【待审核草稿】区
 ├─ 扫码盘点
 │    ├─ 点击扫码 → 相机权限（拒绝则手输 Tag/SN 搜索）
 │    ├─ 命中资产 → 资产信息卡（名称/Tag/SN/状态/位置/使用人/上次盘点）
 │    │     └─ 确认盘点（可选备注）→ POST /hardware/{id}/audit → 回执
 │    └─ 未命中 → 提示“提交建档草稿？” → 草稿提交表单（见下）
 └─ 待审核草稿（仅 reviewers）
      ├─ 列表 GET /asset-creation-submissions?status=pending
      ├─ 卡片：scan_kind/scan_value、proposed_fields、提交人、时间
      ├─ 通过 → POST .../{id}/review {"decision":"approve"} → 建资产 → 回执
      └─ 拒绝 → 填理由 → POST .../{id}/review {"decision":"reject","review_note":...} → 回执
```

### 18.3 API 契约速查表（已与源码逐一核实，绝不臆测）

| 动作 | 方法与路径 | 请求体 / 参数 | 关键响应 | 门禁 |
| :--- | :--- | :--- | :--- | :--- |
| 能力探测 | `GET /api/v1/mobile/capabilities` | — | `request` / `approve{assets,consumables,accessories,components}` / `audit` / `asset_edit` / `asset_creation_review` | `app.login` ∨ 任一管理能力 |
| 按 Tag 查资产 | `GET /api/v1/hardware/bytag/{tag}` | — | 命中 1 条：资产对象（`payload` 或顶层，含 `id/name/asset_tag/serial/status_label/assigned_to/location/last_audit_date`）；多条：`{total,rows}`；**未命中：HTTP 200 + `status:'error'`**（必须查 body，不能只看状态码） | `assets.index`（实例级由 policy 控 FMCS） |
| 按 SN 查资产 | `GET /api/v1/hardware/byserial/{serial}` | — | `{total,rows:[...]}`；未命中同上 200+error | `assets.index` |
| 盘点提交 | `POST /api/v1/hardware/{asset}/audit` | 最小 `{}` 即可；可选 `note`、`next_audit_date`、`update_location`+`location_id`、`clear_name` | 成功 `status:'success'` + `payload`；写 `last_audit_date=now`，不写 `status_id` | `authorize('audit',$asset)`（`assets.audit` + FMCS） |
| 草稿提交 | `POST /api/v1/asset-creation-submissions` | 必填：`scan_kind`(`asset_tag`\|`serial`)、`scan_value`、`asset_tag`、`model_id`、`status_id`；可选：`serial`、`company_id`、`location_id`、`proposed_fields{name,notes}` | 201 `{submission_id,status:'pending'}`；冲突 409；缺字段 422；越权 403 | `app.login` ∧ `assets.audit` |
| 草稿列表 | `GET /api/v1/asset-creation-submissions` | `?status=pending`（默认）/`approved`/`rejected`，`offset`/`limit` | `{total,rows:[...]}`，rows 含 `id/scan{kind,value}/asset_tag/serial/proposed_fields/status/submitted_by/model/statuslabel/location` | `assets.create` |
| 草稿审核 | `POST /api/v1/asset-creation-submissions/{id}/review` | 通过：`{"decision":"approve"}`（复用提交数据建资产，无需重传）；拒绝：`{"decision":"reject","review_note":"..."}`（理由必填） | 通过返回 `{submission_id,status,asset_id}`；重复审核/冲突 409；缺理由 422 | `assets.create` |
| 型号下拉 | `GET /api/v1/models?limit=50` | — | `{total,rows:[{id,name,...}]}` | 既有端点 |
| 状态标签下拉 | `GET /api/v1/statuslabels?limit=50` | — | `{total,rows:[{id,name,...}]}` | 既有端点 |

> 查询策略：扫码值先试 `bytag`，未命中再试 `byserial`，取首个匹配。两条均未命中 → 进入草稿提交流程。

### 18.4 组件与类设计（复用优先，不引入新架构）

| 新增/改造 | 说明 |
| :--- | :--- |
| `build.gradle.kts` | 加 `zxing-android-embedded:4.3.0`；`minSdk 23→24`；`versionName 0.3.0` |
| `AndroidManifest.xml` | 加 `<uses-permission android:name="android.permission.CAMERA"/>`；`<uses-feature android:name="android.hardware.camera" android:required="false"/>` |
| `res/menu/menu_bottom_nav.xml` | `nav_audit` 移除 `enabled="false"` |
| `MainActivity.kt` | `nav_audit` → `InventoryFragment()` |
| `SnipeItApi.kt` | 新增：`getAssetByTag`、`getAssetBySerial`、`auditAsset`、`createSubmission`、`listSubmissions`、`reviewSubmission`、`listModels`、`listStatuslabels`、`getCapabilities`（全部复用 `requestJson`） |
| `ui/InventoryFragment.kt` | 含 `InventoryViewModel` + 列表 Adapter；承载扫码入口、资产卡确认、草稿列表与审核；`StateFlow` 多区状态 |
| 布局 | `fragment_inventory.xml`（扫码卡 + 草稿区）；复用/新增 `dialog_asset_audit.xml`（资产卡 + 备注 + 确认）、`dialog_draft_submit.xml`（草稿提交表单）、`item_pending_submission.xml`；草稿审核复用 `dialog_decision.xml` 风格 |
| 复用 | `SnipeItApi`/`ActiveSession`/`AuthStateStorage`/`ServerProfileStorage` 不变；JSON 仍用 `org.json` 手解析（与现有代码一致，不引 Gson/OkHttp） |

### 18.5 错误态与权限

- **401**：清理会话并提示重新登录，不静默重试。
- **403**：盘点/草稿区显示“当前账号无此权限”；不得以 UI 隐藏替代服务端鉴权。
- **409**：直接展示后端 `messages`（Tag 冲突、草稿已审核等）。
- **422**：展示校验错误（如必填缺失）。
- **未命中**：bytag/byserial 均返回 200+`status:'error'` → 识别为“未找到”，引导提交草稿，不误报成功。
- **相机权限拒绝**：提供手输 Tag/SN 的备用搜索入口（EditText + 按钮），保证无相机也可盘点。
- **网络/证书**：明确提示，不提供跳过校验。

### 18.6 任务拆分

| ID | 任务 | 依赖 |
| :--- | :--- | :--- |
| MOB-2b-1 | 依赖与权限：ZXing、CAMERA、minSdk 24、版本 0.3.0、menu 启用、MainActivity 路由 | 设计确认 |
| MOB-2b-2 | `SnipeItApi` 扩展 9 个方法（lookup/audit/submission/models/statuslabels/capabilities） | MOB-2b-1 |
| MOB-2b-3 | 盘点区：能力探测、扫码/手输、lookup、资产卡、确认盘点 | MOB-2b-2 |
| MOB-2b-4 | 草稿区：未命中→提交表单；草稿列表→approve/reject | MOB-2b-2 |
| MOB-2b-5 | 清洁构建、模拟器端到端验证、APK 双通道同步 | MOB-2b-3/4 |
| MOB-2b-6 | 同步 ACCEPTANCE / QUICK_SPEC / 说明文档 / 08 文档 | MOB-2b-5 |

### 18.7 验收标准

- [x] 盘点 Tab 对 `assets.audit` 用户显示扫码入口；无权限显示提示。（模拟器实测：无权限显示「当前账号无盘点权限」且控件禁用；授权 admin 后显示可盘点态）
- [x] 扫码命中资产后展示信息卡，确认盘点成功写 `last_audit_date`，有回执。（手输等价路径实测命中 `BIZ1-TAG-1` → 资产卡 → 确认盘点；DB 复验 `last_audit_date=2026-12-08 21:51:06` 真实写入）
- [x] 扫码未命中后可提交建档草稿（model/status 必填校验），201 返回。（实测未命中 `MOB2B-TEST-001` → 提交；DB 复验草稿 id=83 创建，201 语义成立）
- [x] 草稿列表仅 `assets.create` 可见；通过后建资产（`asset_id` 返回），拒绝需理由。（实测 #83 通过建档 → DB 新建资产 id=116；#84 拒绝 → 必填写理由，DB 复验 `review_note` 落库）
- [ ] 401/403/409/422/未命中均有正确反馈，不吞错。（未命中 ✅、403 经能力探测无权限态间接覆盖 ✅；401/409/422 代码路径与后端契约对齐但本轮未逐一触发，待补）
- [ ] 相机权限被拒时可用手输搜索完成盘点。（手输搜索路径已全程验证为功能等价；模拟器未实际触发「拒绝相机权限」分支，真机扫码 + 权限拒退待真机验证）
- [x] 仍强制 HTTPS + 完整证书校验；无敏感信息泄漏。（debug-overrides 仅信任测试 CA，任何构建未关闭证书校验；Agent 未读取 token 等凭据存储）
- [ ] 清洁构建通过；APK 双通道同步并经 CA 校验下载复验。（`assembleDebug` 通过 ✅、APK v2 签名有效 ✅；`/apk/internal`、`/apk/external` 双通道同步待用户侧执行，完成后由 Agent 用 CA 复验下载）

### 18.8 风险

1. zxing core 在 API 24 以下的兼容性——已通过 minSdk 24 规避。
2. `bytag` 响应有三种形态（单条对象 / `payload` 包裹 / `{rows}`），解析需健壮，已在代码中统一兜底。
3. 草稿审核通过会真实建资产——验证需用受控 Tag，避免污染生产命名空间。
4. 型号/状态标签下拉若数据量大，`limit=50` 仅取前 50，后续可加分页搜索。
5. **构建期新发现**：`MobileCapabilitiesController`/`AssetCreationSubmissionsController`/models 列表均经 `Helper::formatStandardApiResponse` 把数据包在 `payload` 键下（`{"status","messages","payload":{...}}`），客户端解析须先 `optJSONObject("payload")` 再取 `audit`/`asset_creation_review`/`rows`。已在 `parseCapabilities`/`parseSubmissions`/`parseOptions` 统一解包并兜底顶层；`bytag` 的 `extractFirstAsset` 设计期已覆盖 `payload` 形态。

> 后端契约已与 `app/Http/Controllers/Api/AssetsController`、`StoreAssetCreationSubmissionRequest`、`ReviewAssetCreationSubmissionRequest`、`routes/api.php` 逐一核实。

### 18.9 实现与验证记录（2026-12-09）

- MOB-2b-1 ~ MOB-2b-4 全部实现；MOB-2b-5 清洁构建 + 模拟器端到端 + DB 真实写库验证通过；测试数据已清理（详见 `ACCEPTANCE.md` MOB-2b 节）。
- 构建产物：`app-debug.apk` 6,973,296 bytes，SHA256 `4940D45EEA9B76F89278FD87535FE2D340CE07A283A75E344C7E92D25EBE1A27`，v2 签名有效。
- 待办：APK 双通道同步（`/apk/internal`、`/apk/external`）由用户侧执行后 Agent 用 CA 复验；真机扫码 + 相机权限拒退、401/409/422 分支逐一触发留待后续。

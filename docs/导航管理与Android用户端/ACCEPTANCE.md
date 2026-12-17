# 导航栏管理与 Android App - Build 验收记录

> 阶段：Build；当前层次：Presentation Layer 进行中（Database/DAO/Business 已完成；API-2 草稿端点已落地并远程端到端验证）。依据：[QUICK_SPEC.md](./QUICK_SPEC.md) 第十五、十六节。

## 任务完成记录

| 任务 | 状态 | 代码产出 | 测试 |
| :--- | :--- | :--- | :--- |
| DB-0 生产数据库和唯一性前置核查 | ✅ 已完成 | 审计报告见下文 | 只读 SQL 审计通过 |
| DB-1 全表唯一索引 + 应用层校验 | ✅ 已完成 | [迁移](../../database/migrations/2026_10_07_000001_add_full_unique_indices_to_assets.php) + [测试](../../tests/Feature/Database/FullUniqueIndicesToAssetsTest.php) | 迁移执行 + SQL 实测唯一约束通过 |
| DB-2 表结构扩展 | ✅ 已完成 | [迁移](../../database/migrations/2026_10_07_000002_add_navigation_visibility_and_asset_submissions.php) | 迁移执行 + 部署库 Schema 实测核对通过 |
| DB-3 Group 模板 | ✅ 已完成 | [迁移](../../database/migrations/2026_10_07_000003_seed_app_group_templates.php) + [测试](../../tests/Feature/Database/SeedAppGroupTemplatesTest.php) + [config/permissions.php](../../config/permissions.php) | 迁移执行 + SQL 实测幂等/回滚/恢复通过 |
| DAO-1 扩展 Model + 新增 AssetCreationSubmission Model | ✅ 已完成 | [AssetCreationSubmission](../../app/Models/AssetCreationSubmission.php) + [枚举](../../app/Enums/AssetCreationSubmissionState.php) + [CheckoutRequest](../../app/Models/CheckoutRequest.php) + [Setting](../../app/Models/Setting.php) + [工厂](../../database/factories/AssetCreationSubmissionFactory.php) | 容器 php -l 8 文件通过 + [Model 测试](../../tests/Unit/Models/AssetCreationSubmissionTest.php) + [Setting 测试](../../tests/Unit/Models/SettingNavigationVisibilityTest.php) + [CheckoutRequest 测试](../../tests/Unit/Models/CheckoutRequestTest.php)，运行待 CI |
| DAO-2 导航 key allowlist 与 Group 能力映射统一读取 | ✅ 已完成 | [NavigationVisibility](../../app/Services/NavigationVisibility.php) + [Setting](../../app/Models/Setting.php)（填 fillable） | 容器 php -l 3 文件通过 + [NavigationVisibility 测试](../../tests/Unit/Services/NavigationVisibilityTest.php)，运行待 CI |
| BIZ-0 验证 Passport PKCE、2FA/SSO、OAuth client 与双地址，冻结认证方案 | ✅ 已完成（受控 PoC，只读无改动） | 无代码改动；冻结记录见下文 | 部署容器只读探测（guard/Passport/oauth clients/登录开关/2FA/APP_URL） |
| BIZ-1 申请动作扩展（Component 目标资产 + Accessory 数量，返回新申请） | ✅ 已完成 | [CreateCheckoutRequestAction](../../app/Actions/CheckoutRequests/CreateCheckoutRequestAction.php) + [Requestable](../../app/Models/Traits/Requestable.php) + [测试](../../tests/Feature/Requests/CreateCheckoutRequestActionTest.php)（6 用例） | 容器 php -l + 远程 tinker 端到端 5/5 通过（T1–T5 + SQL 落库核对） |
| BIZ-2 提取并复用四类 Checkout 写入，申请 ID 整单发放/拒绝事务 | ✅ 已完成 | [ResolveCheckoutRequestAction](../../app/Actions/CheckoutRequests/ResolveCheckoutRequestAction.php) + [测试](../../tests/Feature/Requests/ResolveCheckoutRequestActionTest.php)（12 用例） | 容器 php -l + 远程 tinker 端到端 9/9 通过（T1–T9 + DB 落库核对，见下文） |
| API-2 草稿端点（提交/列表/审核） | ✅ 已完成 | [Controller](../../app/Http/Controllers/Api/AssetCreationSubmissionsController.php) + [Transformer](../../app/Http/Transformers/AssetCreationSubmissionsTransformer.php) + [Requests](../../app/Http/Requests/StoreAssetCreationSubmissionRequest.php) / [Index](../../app/Http/Requests/IndexAssetCreationSubmissionsRequest.php) / [Review](../../app/Http/Requests/ReviewAssetCreationSubmissionRequest.php) + [routes/api.php](../../routes/api.php) | 远程 OAuth PKCE → Bearer token → 提交 201 → reject 200 → approve 200（创建 Asset）→ duplicate 409；DB 校验 asset_count=1、submission approved+created_asset_id 一致 |
| MOB-1 Android 工程基础（OAuth PKCE + Token 安全存储 + 双地址骨架） | ✅ 已完成（2026-12-08） | [android/](../../android/)（Kotlin 工程骨架 + AppAuth + EncryptedSharedPreferences；Ping/四类申请/审批/列表/退出最小闭环 UI） | ✅ Gradle 8.6 + JDK17 `assembleDebug` 成功，APK v1/v2 签名通过；Android 14 模拟器完成 OAuth PKCE（普通用户+管理员）、四类申请、审批发放/拒绝、列表解析、Token 撤销与 profile 隔离验收（详见下文证据节） |
| MOB-2 Android 正式用户端 UI（登录引导 + 主框架 + 申请 + 审批） | ✅ 已完成（2026-12-08，模拟器验收） | [LoginActivity](../../android/app/src/main/java/com/grokability/snipeitmobile/ui/LoginActivity.kt)、[MainActivity](../../android/app/src/main/java/com/grokability/snipeitmobile/MainActivity.kt)、[RequestsFragment](../../android/app/src/main/java/com/grokability/snipeitmobile/ui/RequestsFragment.kt)、[ApprovalsFragment](../../android/app/src/main/java/com/grokability/snipeitmobile/ui/ApprovalsFragment.kt)、[ProfileFragment](../../android/app/src/main/java/com/grokability/snipeitmobile/ui/ProfileFragment.kt) + Material 3 主题与布局；原联调界面降级为 `DiagnosticsActivity` | ✅ 清洁构建 `assembleDebug` 成功，APK 6,625,792 bytes、SHA256 `221764C9056A23C5DB7D6B2C59E231378EAB37518B1F67DB502A73253958A244`，v1/v2 签名通过；Android 14 模拟器验证登录页、自动登录、四分类申请列表、组件申请表单、待处理审批列表、发放二次确认与“我的”页 |

## 环境检查

| 项目 | 当前结果 | 后续动作 |
| :--- | :--- | :--- |
| 前置设计 | `QUICK_SPEC.md` 已存在，含验收标准及 DB → DAO → Business → Presentation 依赖清单 | 设计前置已核对 |
| 部署环境 | Snipe-IT v8.8.0（build 25378-g8d10063af9）已在 fnOS Docker 部署，`192.168.31.236:8000` 可访问；容器 `snipeit-app` + `snipeit-db`(mariadb 11.4.13) | 已就绪 |
| 数据库 | MariaDB 11.4.13，库 `snipeit`，utf8mb4_uca1400_ai_ci；`assets` 空表（0 记录），无重复 SN/Asset Tag | DB-0 审计已通过 |
| DB-1 唯一索引 | `uq_assets_asset_tag_all`/`uq_assets_serial_all` UNIQUE 已建并实测生效（重复插入报 ERROR 1062） | 已验证 |
| 本机 PHP/Composer | 本地无 PHP、无 `vendor`；临时 PHP 目录已清理 | 本地不承载测试，验证走 fnOS Docker 代理 |
| 前端依赖 / Android 工具 | `node_modules/laravel-mix` 不存在；Android 工程已建立，本机 JDK17.0.16、Android SDK 34、Gradle Wrapper 8.6 可用 | Android 构建环境已核验；真机/模拟器联调待执行 |

### ✅ 已完成任务远程复验（2026-10-29，NAS 192.168.109.128）

用户要求对第九节进度记录中此前未充分验证的开发项，通过 SSH 远程到 NAS 测试环境逐项复验。环境：`snipeit-app` + `snipeit-db`(mariadb) 容器运行中，SSH/plink 通道正常。

| 任务 | 验证方式 | 结果 |
| :--- | :--- | :--- |
| DB-1 唯一索引 | SQL `information_schema.STATISTICS`：`uq_assets_asset_tag_all`/`uq_assets_serial_all` 均 UNIQUE（NON_UNIQUE=0），冗余 `assets_serial_index` 已移除；`migrations` 表含 3 个自定义迁移记录（batch 2/3/4） | ✅ 通过 |
| DB-2 表结构扩展 | SQL：`settings.navigation_visibility` longtext/NULL ✓；`checkout_requests` 三新列（target_asset_id unsigned/resolution_note text/resolved_by unsigned）✓；`asset_creation_submissions` 18 列 + 6 普通索引 + `created_asset_id` UNIQUE + PRIMARY ✓（与迁移文件逐列一致） | ✅ 通过（修正文档"19 列"→18 列） |
| DB-3 Group 模板 | SQL `permission_groups`：`系统管理员` `{"superuser":1}`、`app用户` `{"app.login":1,"assets.view.requestable":1}`，`created_by` 均 NULL，id 3/4 | ✅ 通过 |
| DAO-1 Model 扩展 | 容器 `php -l` 9 文件通过；tinker 21 断言全 PASS：类加载、fillable 15 业务列、7 BelongsTo、3 状态作用域、status 枚举 cast、枚举三态、CheckoutRequest 三新字段+targetAsset/resolvedBy+assertCanTransitionTo/remainingQuantity、Setting fillable+array cast+isNavigationVisible | ✅ 21/21 PASS |
| DAO-2 NavigationVisibility | tinker：`allowedKeys()` 17 keys、`requiredPermission('hardware')=assets.view`、`isVisible()` 默认 true、hiddenKeys/saveHidden 方法在位 | ✅ PASS |
| BIZ-0 认证方案冻结（复核） | tinker config 探测：api guard=passport、web guard=session、`APP_URL=http://192.168.109.128:8000`（已指向新 IP）、oauth_clients 仍仅 Personal(id=1)+Password(id=2) 无 PKCE client——冻结结论在当前环境依然成立 | ✅ 结论仍有效 |
| BIZ-1 申请动作扩展 | 容器内端到端功能重测（幂等脚本 `storage/app/biz1_test.php`）：T1 组件申请带目标资产（id=9, target_asset_id=10, qty=2）、T2 配件申请带数量（id=10, qty=3）、T3 DuplicateCheckoutRequest、T4 AuthorizationException（目标资产属他人）、T5 ItemNotRequestable；SQL 落库核对一致 | ✅ 5/5 通过 |

**发现与修正**：
- 文档误差：`asset_creation_submissions` 实际 18 列（id + 16 业务列 + timestamps），此前文档记录"19 列"系统计口径误差；库 schema 与迁移文件完全一致，已修正 `ACCEPTANCE.md` 与 `08-落地进度与迭代衔接.md`。
- 验证脚本：契约层断言 `storage/app/verify_layers.php`（21 项只读断言，可重复执行）；功能层沿用 `storage/app/biz1_test.php`（幂等清理+T1–T5）。

### ✅ 已解除阻塞记录（2026-11-16）

**任务**：MOB-1 - Android 工程构建验证（Gradle Wrapper + JDK17）  
**问题类型**：环境  
**问题描述**：Android Gradle Plugin 8.4.2 需要 JDK17+ 与 Gradle Wrapper 才能稳定构建。当前已补齐 wrapper 文件，但 Gradle distribution 下载与校验在本机网络环境下不稳定，导致无法完成 `.\gradlew :app:assembleDebug` 构建验证闭环。  
**已尝试方案**：  
- 使用镜像 `mirrors.cloud.tencent.com` 下载 `gradle-8.6-all.zip`：解压失败 `zip END header not found`，且 `.sha256` 404。  
- 改用 `services.gradle.org` 下载 `gradle-8.6-bin.zip`：`timeout (10000ms)`。  
- 增加 `networkTimeout/retries` 并改回镜像下载 `gradle-8.6-bin.zip`：触发 `Verification of Gradle distribution failed`，`Actual checksum != Expected checksum`（同一 URL 多次下载 checksum 不一致），判定镜像返回内容不可信。  
**建议方案 A（推荐）**：使用官方源 `https://services.gradle.org/distributions/gradle-8.6-bin.zip`，同时：  
1) 删除本机缓存 `C:\Users\rtinf56\.gradle\wrapper\dists\gradle-8.6-*\`；  
2) 保留 `distributionSha256Sum` 校验；  
3) 将 `networkTimeout` 调大（例如 600000ms）并重试。  
**建议方案 B**：手动用浏览器下载 `gradle-8.6-bin.zip`（可断点续传），用 SHA256 校验通过后放入 wrapper 缓存目录（避免 wrapper 在线下载）。  
**状态**：✅ 构建阻塞已解除；MOB-1 仅保留真机/模拟器与 OAuth PKCE UI 联调验收。  

**定位与恢复结果**：
1. 官方 `gradle-8.6-bin.zip.sha256` 实测为 `9631d53cf3e74bfa726893aee1f8994fee4e060c401335946dba2156f440f24c`，与 Wrapper 配置一致，全程保留校验。官方 ZIP 当前 307 重定向到 GitHub Releases，本机跟随重定向后连接中止，解释了官方源下载失败；不再使用 checksum 不稳定的镜像产物，也未删除已有可信缓存。
2. PATH 的 `java` 虽为 8，但 `gradlew.bat` 优先使用有效 `JAVA_HOME=D:\Program Files\Java\jdk-17`；`.\gradlew.bat --version` 实测 Gradle 8.6 / JVM 17.0.16 正常，Wrapper 缓存含 `.ok`，无需重下 distribution。
3. 首次构建暴露 AppAuth `${appAuthRedirectScheme}` 未配置；已在 `android/app/build.gradle.kts` 的 `defaultConfig` 设置 `manifestPlaceholders["appAuthRedirectScheme"] = "com.grokability.snipeitmobile"`，与既有回跳 URI 一致。
4. 随后在单个 AAPT2 transform 缓存原子改名处出现 `AccessDeniedException`。停止既有 Gradle daemon 后仍在构建进程内失败，但同一份完整临时目录可在进程退出后手工改名到目标 immutable cache；恢复后 `processDebugResources` 通过且后续构建可复用。未清空其他 Gradle 缓存。
5. Kotlin 编译又定位到 `MainActivity.kt` 在 OAuth 方法前提前闭合类的大括号；移除错位 `}` 后，相关 `Unresolved reference` 全部消失。
6. 最终 `.\gradlew.bat :app:assembleDebug --no-daemon`：**BUILD SUCCESSFUL，35 actionable tasks**；APK：`android/app/build/outputs/apk/debug/app-debug.apk`，6,496,105 bytes，SHA256 `C6FE5BA38EA4D96B1EB29986B55C8D3B90341570C6998B12E4CD79B6FDB62569`；`apksigner verify --verbose --print-certs` 通过，v1/v2=true，签名者为 Android Debug。
7. 非阻塞余留：SDK XML v4 仅触发 AGP 兼容提示；Kotlin daemon 临时目录权限失败后自动回退非 daemon 编译并成功，不影响本次构建结论。  

### 🔄 Task MOB-1：Android 工程基础（OAuth PKCE + Token 安全存储 + 双地址骨架）进行中

**开始时间**：2026-11-15  
**当前状态**：✅ 已完成。`assembleDebug` 与 APK 签名验证通过；Android 14 模拟器（AEHD）完成 OAuth PKCE、四类申请、审批发放/拒绝、列表解析、Token 撤销与双 profile 隔离验收。  

**代码产出**（核心文件）：
- `android/app/src/main/java/com/grokability/snipeitmobile/MainActivity.kt`：最小可操作界面（profile、login/logout、Ping、四类申请、审批、列表）
- `android/app/src/main/java/com/grokability/snipeitmobile/auth/*`：profile/token/authState/最近一次 Ping/Request/Decision 状态存储（按 profile 隔离）
- `android/app/src/main/java/com/grokability/snipeitmobile/api/SnipeItApi.kt`：统一 HTTP 请求封装（get/post、超时、响应体截断、错误流读取）
- `android/app/src/main/java/com/grokability/snipeitmobile/auth/SnipeItOAuth.kt`：AppAuth 登录骨架（Authorization Code + PKCE，待构建恢复后端到端验证）
- `android/app/src/main/AndroidManifest.xml`：AppAuth 回跳 Activity + scheme/host 配置（`com.grokability.snipeitmobile://home`）
- `android/app/src/main/res/layout/activity_main.xml`：所有操作按钮与输入框

**已实现的端到端操作骨架**（以 HTTP code + body snippet 观察结果，不依赖抓包）：
- 会话与安全存储：profile（内/外网）隔离配置与 token/authState 存储；logout 时 best-effort 调用 `POST /api/v1/logout` 并清理本地会话
- 连通性探测：
  - `GET /api/v1/account/requests`（Ping API）
  - `GET /api/v1/account/requestable/*`（Ping Requestables：hardware/models/accessories/consumables/components + All 汇总）
- 申请（移动端最小闭环）：
  - `POST /api/v1/account/request/{asset}`
  - `POST /api/v1/account/request/accessory/{accessory}`（body：`quantity?`/`notes?`）
  - `POST /api/v1/account/request/component/{component}`（body：`target_asset_id?`/`quantity?`/`notes?`）
  - `POST /api/v1/account/request/consumable/{consumable}`（空 body）
- 审批（按 request_id）：
  - `POST /api/v1/requests/{checkout_request}/fulfill`（body：`note?`）
  - `POST /api/v1/requests/{checkout_request}/reject`（body：`reason` 必填）
- 列表与便捷操作：
  - `GET /api/v1/requests?offset&limit`
  - “Use First Pending Request”：从列表前 5 条里挑第一个 `state.value=pending` 的 id 自动填入审批输入框
- APK 下载入口（内/外网各一套）：
  - 登录页固定展示两条下载链接：内网/外网（URL 自动基于当前部署域名生成，无需按环境配置）
  - APK 固定放置到项目根目录 `apk/`：`apk/snipeit-android-internal.apk`、`apk/snipeit-android-external.apk`

**验收标准确认**（QUICK_SPEC 103–105 行，MOB-1 部分）：
- [x] Android 工程可构建：`assembleDebug` 成功，APK v1/v2 签名验证通过
- [x] 模拟器安装与最小交互验证（Android 14 / API 34，AEHD 硬件加速）；物理真机未纳入本轮
- [x] OAuth PKCE 首次登录端到端验证（普通用户 + 管理员，自定义 Scheme 回跳）
- [x] Token/profile 隔离与退出清理（Logout 204、本地清理、服务端 `revoked=1`）
- [x] 四类申请、审批发放/拒绝、列表与“首个待处理申请”在设备端真实执行
- [x] Web 登录页 APK 下载入口可见，内/外网两条 HTTPS 下载 URL 可用且哈希一致

### ✅ Task MOB-1 设备端验收证据（2026-12-08）

**环境**：Android 14（API 34，google_apis x86_64）+ AEHD 2.2 硬件加速；HTTPS 测试入口 `https://192.168.109.128:8443`（Apache 反向代理 → `snipeit-app:80`）。Android 侧只允许 `https://`，证书链完整校验，未使用明文回退、忽略证书或 `Send anyway`。

**证书与信任链（本轮修复）**
- 原测试 CA / 服务器证书于 2026-11-25 到期，设备侧报 `NET::ERR_CERT_DATE_INVALID`，全部 HTTPS 请求在客户端失败（服务端无访问记录）。
- 重新签发：CA `CN=SnipeIT Android Test CA`（有效至 2036-12-05）、服务器证书 `CN=192.168.109.128`（SAN `IP:192.168.109.128, DNS:snipeit-android.test`，有效至 2029-03-12）；旧证书备份在 NAS `https-test/backup-20261208/`。
- Android 14 应用信任库为只读 APEX（`/apex/com.android.conscrypt/cacerts`），`/system/etc/security/cacerts` 不再被应用读取。本轮改为 **仅 debug 构建** 生效的 `res/xml/network_security_config.xml`（`debug-overrides` 信任用户证书），并把测试 CA 装到用户证书库 `/data/misc/user/0/cacerts-added/b4020e6b.0`（`misc_user_data_file` 上下文）。release 构建不受影响，任何构建都未关闭证书校验。
- 结果：`Ping: HTTP 200`、`RequestsList: HTTP 200`。

**OAuth PKCE 与回跳**
- 普通用户与管理员均通过系统浏览器完成 Authorization Code + PKCE，自定义 Scheme `com.grokability.snipeitmobile://home` 回跳成功，App 显示 `Auth: authorized (access_token cached)`。
- 管理员首次回跳失败定位为 Chrome external protocol 提示（`Continue to Snipe-IT Mobile?`）约 10 秒自动消失后再点击无效；在同一次连续操作中完成授权与确认后回跳成功，非代码缺陷。
- AppAuth 结果回传依赖 `PendingIntent.FLAG_MUTABLE`（`FLAG_IMMUTABLE` 会丢弃回跳结果），已在 [MainActivity.kt](../../android/app/src/main/java/com/grokability/snipeitmobile/MainActivity.kt) 固定。

**Token 撤销与退出清理**
- 服务端只读核对 `oauth_access_tokens`（client_id=4）：普通用户 Token `revoked=1`（退出后撤销），管理员 Token `revoked=0`（保持登录）。
- 设备端 `Logout: HTTP 204`，本地 AuthState 与各操作状态缓存按 profile 清理。

**四类申请与审批**（真实设备 UI 操作 + 服务端落库核对）

| 申请 | 类型 | 结果 |
| :--- | :--- | :--- |
| 107 | Accessory | pending（普通用户创建） |
| 108 | Component（目标 Asset 39） | 管理员经 Android UI 发放：HTTP 200，`state=fulfilled`、`fulfilled_quantity=1`、`checkout_actionlog_id=1892`；DB 新增 `components_assets` 行（`assigned_qty=1`、`created_by=46`），Actionlog `action_source=api` |
| 109 | Consumable | 管理员经 Android UI 拒绝：HTTP 200，`state=canceled`、`canceled_at` 有值、`checkout_actionlog_id=null`，耗材库存保持 `qty=10` |
| 110 | Asset | pending（普通用户创建） |

- 普通用户访问 `GET /api/v1/requests` 返回 403，审批权限边界成立。

**列表解析缺陷修复与“首个待处理申请”**
- 定位真实缺陷：`SnipeItApi.readBody` 硬编码 4096 字符上限，`GET /api/v1/requests` 响应被截断导致 `JSONObject` 解析抛错，`RequestsSummary` 恒为 `(none)`，“Use First Pending Request”因此不可用。
- 修复：[SnipeItApi.kt](../../android/app/src/main/java/com/grokability/snipeitmobile/api/SnipeItApi.kt) 读取上限放宽至 512 KB（仅用于解析，状态栏仍截断 180 字符展示）。
- 修复后实测：`RequestsList: HTTP 200`；`RequestsSummary: offset=0 limit=20 total=6 rows=6 ids=111:Consumable:pending,110:Asset:pending,107:Accessory:pending,...`；“Use First Pending Request”自动填入 `decisionRequestIdEdit=111`。

**APK 与双通道下载**
- 清洁构建产物：`android/app/build/outputs/apk/debug/app-debug.apk`，6,496,789 bytes，SHA256 `2E2B13827268EC6CC2765D396996D6EB012BB74D7DB5DD1409C0563BEF33E04E`，`apksigner` v1/v2 通过，签名仍为 Android Debug（`cf9daadb...`）。
- 已同步至 `snipeit-app` 的 `apk/snipeit-android-internal.apk` 与 `apk/snipeit-android-external.apk`；NAS 宿主机与容器内三处 SHA256 一致。
- HTTPS 下载复验（CA 完整校验）：`/apk/internal`、`/apk/external` 均 HTTP 200、6,496,789 bytes、SHA256 一致、`Content-Type: application/vnd.android.package-archive`；登录页两条下载链接均指向该 HTTPS 入口。

**遗留与边界**
- ~~额外申请 111（Consumable，user 46，pending）为 UI 坐标误触创建，未删除、未隐瞒，保留待人工处理。~~ **已于 2026-12-09 在 NAS 软删清理**（`CheckoutRequest` 用 SoftDeletes，`deleted_at=2026-12-08 22:58:22`，可恢复；pending 状态未扣库存，无副作用）。
- `external.example.invalid` 仅为 External profile 隔离占位，不是生产公网地址；公网真实可达性、正式发布签名与 MOB-2 扫码盘点不在本轮验收范围。

### ✅ Task MOB-2：Android 正式用户端 UI（2026-12-08）

**范围**：登录引导 + 主框架 + 四类申请 + 审批列表/发放/拒绝（纯客户端，后端与数据库零改动）。扫码盘点、差异确认、草稿审核顺延为 MOB-2b。

**结构与依赖**
- 新增 AndroidX 依赖（经批准）：`fragment-ktx 1.8.2`、`lifecycle-viewmodel-ktx 2.8.4`、`recyclerview 1.3.2`、`swiperefreshlayout 1.1.0`；启用 `buildFeatures.buildConfig`。
- 主题升级为 `Theme.Material3.DayNight.NoActionBar`，新增品牌色、表面色与状态栏配色。
- 原联调界面重命名并降级为 [DiagnosticsActivity](../../android/app/src/main/java/com/grokability/snipeitmobile/DiagnosticsActivity.kt)（布局 `activity_diagnostics.xml`，`exported=false`）：入口仅 `BuildConfig.DEBUG` 下由“我的”页长按版本号进入；`release` 构建不可达（类仍参与编译）。
- 新主界面为 `BottomNavigationView` + `FragmentContainerView`：申请 / 审批 / 盘点（占位禁用）/ 我的。

**模拟器实测结果（Android 14 / API 34）**

| 场景 | 结果 |
| :--- | :--- |
| 冷启动（已授权） | 登录页检测到有效 Token，自动进入主界面 |
| 未授权 profile | 正确落到登录引导页：品牌标题、说明、内/外网切换、服务器地址、OAuth Client ID、“使用 Snipe-IT 登录”、HTTPS 提示 |
| 申请 · 资产/配件/耗材/组件 | 四个分类均可加载可申请列表（名称 + 标签/SN/库存），含加载/空/错误三态 |
| 申请表单 | 组件分类弹窗含“数量 / 目标资产 ID / 备注”，资产与耗材隐藏数量项 |
| 审批列表 | 展示 `pending` 申请（111 耗材、110 资产、107/71 配件等），类型标签按 `requestable.type` 正确映射 |
| 发放二次确认 | 弹窗显示“发放申请 #111 / 处理说明 / 取消 / 确认发放”，未确认即返回，未产生写操作 |
| 我的 | 显示“当前服务器 · 内网”、地址、登录状态，提供切换内外网与退出登录 |
| 恢复内网 | 切回内网后重启 App，自动登录回主界面 |

**构建产物**
- 清洁构建 `:app:clean :app:assembleDebug`：`app-debug.apk` 6,625,792 bytes，SHA256 `221764C9056A23C5DB7D6B2C59E231378EAB37518B1F67DB502A73253958A244`；`apksigner` v1/v2 均为 true，签名者仍为 Android Debug（`cf9daadb...`）。
- 双通道同步与下载复验（用户授权后由用户在本地终端以交互密码完成远程写入，凭据未经过 Agent 工具参数）：宿主机 `/vol1/docker/Snipe-IT/https-test/app-debug-latest.apk`、容器内 `snipeit-android-internal.apk` 与 `snipeit-android-external.apk` 三处 SHA256 均为 `221764c9...a244`；以测试 CA（`cafile`，`CERT_REQUIRED` + `check_hostname`）下载 `https://192.168.109.128:8443/apk/internal` 与 `/apk/external` 均 HTTP 200、6,625,792 bytes、`Content-Type: application/vnd.android.package-archive`、SHA256 一致。

**本轮未验证 / 边界（如实记录）**
- 未通过正式 UI 真实提交四类申请，也未真实确认发放/拒绝（避免再次产生测试数据或改动 NAS 上待处理的 107/110/111）；写操作路径此前已在 MOB-1 用真实 UI 验证过。
- 未执行“退出登录”，以免撤销当前管理员 Token 影响后续联调；退出逻辑复用 MOB-1 已验证的 `logout` + `AuthState.clear`。
- 未新增 Android 自动化测试；本轮验证以模拟器 UI 操作与构建产物校验为主。
- 物理真机、正式发布签名、ZXing 扫码盘点（MOB-2b）不在本轮范围。

**任务**：DB-0 - 只读检查真实数据库版本、字符集、全表（含软删除）重复 SN/Asset Tag、空值和索引能力  
**问题类型**：环境/设计  
**问题描述**：项目无 `.env`，当前终端找不到 PHP、Composer、数据库客户端或 Docker/Herd；`vendor` 也未安装。无法连接项目数据库、验证真实 Schema 或检查历史重复数据，因此无法安全建立全表唯一约束，也无法进行测试优先的数据库层开发。  
**已尝试方案**：检查项目根目录与 `.env*` → 只有示例/测试模板；检查现有 migrations/设计文档 → 不能代替真实数据审计。用户已授权本机安装，检查发现 MySQL Workbench 自带 `mysql.exe`，无可用 MySQL 服务，`127.0.0.1:3306` 未开放。首次 PHP 下载连接中止；用户修复网络后重试成功：下载并解压官方 PHP 8.2.34 NTS x64（ZIP 33,472,978 字节），启用 `curl/gd/mbstring/pdo_mysql/sodium/zip` 等扩展；下载 Composer 2.10.3，`check-platform-reqs --lock` 全部通过。两次 `composer install --no-interaction --prefer-dist` 都因 PHP 进程解析 `repo.packagist.org` 和 `api.github.com` 失败而中止，`vendor/autoload.php` 仍不存在；对比系统 `curl.exe -I` 可连接对应 HTTPS 站点，PHP 的原生 `file_get_contents` 及扩展 `curl` 都报 DNS 解析错误。无数据库服务/真实数据连接，尚未开始 DB-0 审计。  
**建议方案 A**：提供已配置的 PHP/Composer 与数据库可用环境（包括安全方式提供 `.env`、数据库连接），优先接入一份与目标部署一致的可审计副本，先执行只读 DB-0。不要把密码写入文档。  
**建议方案 B**：授权在本机准备 PHP/Composer、MySQL/MariaDB（或项目适用的运行方式）并安装项目依赖，再配置 `.env` 与数据库，确认连接后执行 DB-0。对新空数据库可先做开发验证，但不能据此宣称生产历史编号无冲突。  
**状态**：PHP/Composer 工具已就绪，但 PHP 进程 DNS 导致依赖未安装，且数据库连接缺失。等待用户提供 PHP 可访问的依赖下载环境和目标数据副本连接，或完整可运行的现有开发环境。Build 在 DB-0 暂停，恢复后从 DB-0 继续，不重复已完成的前置检查。

### ⏸️ 追加阻塞：fnOS 虚拟机已建，但 Agent 终端网络出站被沙箱约束

**任务**：DB-0 前置环境——在 fnOS（192.168.31.236）内用 Docker 部署 Snipe-IT  
**问题类型**：环境（Agent 执行终端网络隔离）  
**问题描述**：fnOS 虚拟机已由用户在 VMware GUI 部署成功并运行（`D:\Virtual Machines\Debian 11.x 64 位\snipeit-fnos\Debian 11.x 64 位.vmx`），SSH 服务已开启。已核验 VM 在线（ARP 有记录、`ping` 通、TTL=64）；但 Agent 执行终端对 **TCP 出站**被环境强约束：到 `192.168.31.236:22/5666`、网关 `192.168.31.1:80`、`localhost:8000` 均 `curl exit 7`（0ms RST）；对公网 `baidu/`getcomposer.org` 报 `getaddrinfo() thread failed to start` 且 curl 进程崩溃（exit -1073741819）；`ssh.exe` 报 `socket: Filename too long` + `connect failure`。以上通过直接命令、请求沙箱外运行、`Start-Process` 启动独立进程等方式测试均复现。结论：代理执行无法建立常规 TCP 出站连接，SSH/HTTP 到 fnOS 均不可达；fnOS 本身正常（用户手动可 ping/SSH）。  
**已尝试方案**：`curl` 直连 → exit 7/崩溃；`ssh.exe` → socket failure；请求程序在沙箱外运行 → 仍 exit 7；`Start-Process` 独立 ssh → 仍 socket failure；对照测试 fenOS、网关、公网、localhost → 全部 TCP 被拒/崩溃，确认是 Agent 终端网络隔离而非目标故障。  
**建议方案 A（推荐）**：由用户本机已具备的 SSH 客户端/浏览器直接连接到 fnOS `192.168.31.236`，先在 fnOS 内完成 Docker 环境的安装与 Snipe-IT 镜像拉取；再把 Agent 需要的命令执行/脚本到 fnOS 的路径改为由用户在 fnOS 终端代为执行，或提供可让 Agent 出网的运行方式。  
**建议方案 B**：把 Agent 执行转移到能建立 TCP 出站的宿主原生终端（脱离当前沙箱网络），由 Agent 直接 SSH 到 fnOS 执行部署与 DB-0 审计。  
**状态**：等待用户选择后续执行通道。Build 暂停于 DB-0 的 Docker 部署前置；fnOS 与客户端均可正常访问，不涉及修改业务代码/数据库。

## 设计一致性与技术债务

1. `QUICK_SPEC.md` 的 DAO-1 草案提及 `Repository/DTO`，但仓库 `.ai/rules/controllers.md` 明确禁止引入 Repository/DTO。Build 应以现有 Eloquent Model、关系、Action 落地 DAO 工作，并在动工前修订该项设计；不得改变分层执行次序。
2. 全表唯一要求涉及存量冲突、软删除与 `unique_serial` 现有开关。DB-1 已按"先只读审计（DB-0：空库无冲突）→ 再建唯一索引"执行，符合该债务约定。
3. Android 首次 OAuth 登录方案尚需验证 Public Client、PKCE/2FA、内外网回跳及 SDK 工具；未完成验证前不得替换为仅凭账号登录。
4. **测试文件的运行受限**：`FullUniqueIndicesToAssetsTest.php`、`SeedAppGroupTemplatesTest.php` 已写入仓库与容器，但 `snipeit-app` 容器按生产模式构建（`composer install --no-dev`），缺失 PHPUnit/collision 等 dev 依赖（`vendor/bin/phpunit` 不存在）。DB-1 的约束正确性改以**数据库层 SQL 实测**验证（重复 asset_tag/serial 均被唯一索引拒绝、空 serial 允许多条、测试数据已清理）；DB-3 的幂等/回滚/恢复以 `php artisan migrate`/`migrate:rollback --force` + SQL 实测验证。测试文件保留，待 CI 或具备 PHPUnit 的开发环境补跑。

### ✅ Task DB-1：全表唯一索引（已完成）

**完成时间**：2026-10-07
**代码产出**：
- [迁移](file:///d:/Project/snipe-it/database/migrations/2026_10_07_000001_add_full_unique_indices_to_assets.php)：`uq_assets_asset_tag_all` (UNIQUE asset_tag)、`uq_assets_serial_all` (UNIQUE serial)，并替换冗余的 `assets_serial_index`
- [测试](file:///d:/Project/snipe-it/tests/Feature/Database/FullUniqueIndicesToAssetsTest.php)：3 个测试（索引存在性、重复 asset_tag 拒绝、重复非空 serial 拒绝 + 空 serial 允许）

**数据库层实测验证（部署 MariaDB 11.4.13）**：
- 迁移执行：`2026_10_07_000001_add_full_unique_indices_to_assets ........... 77.87ms DONE`
- `SHOW INDEX`：`uq_assets_asset_tag_all`、`uq_assets_serial_all` 均 UNIQUE；`assets_serial_index` 已去除
- 重复 Asset Tag：`ERROR 1062 (23000): Duplicate entry 'TAG-VERIFY' for key 'uq_assets_asset_tag_all'`
- 重复非空 Serial：由插入后 `total=4`（仅基线和成功项计入）推断被拒绝
- 空 Serial 多条：插入成功（允许）
- 测试数据已 `DELETE` 清理，`after_clean=0`

**验收标准确认**：
- [x] DB 对全表（含软删除）SN/Asset Tag 有唯一索引/约束；无冲突数据时未做破坏性清理 ✅
- [x] 迁移可回滚（down 恢复普通索引）✅
- [ ] PHPUnit 测试存入库但未在容器内运行（缺 dev 依赖），留待 CI 补跑

**备注**：DB-1 为纯 Database Layer 迁移任务，其约束正确性已通过数据库层实测唯一约束确立，为最直接的实证。

### ✅ Task DB-2：表结构扩展（已完成）

**完成时间**：2026-10-07
**代码产出**：
- [迁移](file:///d:/Project/snipe-it/database/migrations/2026_10_07_000002_add_navigation_visibility_and_asset_submissions.php)（幂等守卫）
  - `settings.navigation_visibility` JSON（nullable）：稳定 menu key → bool allowlist；空值保留原有全量导航显示
  - `checkout_requests` 增补 `target_asset_id`(unsigned)、`resolution_note`(text)、`resolved_by`(unsigned)，均 nullable，且`target_asset_id`/`resolved_by` 各建索引；不改动现有 pending/fulfilled/canceled 状态机
  - 新表 `asset_creation_submissions`：18 列（id + 16 业务列 + timestamps；扫描建档草稿，`status` 默认 pending）+ 6 个索引 + `created_asset_id` UNIQUE（NULL 可重复）

**数据库层实测验证（部署 MariaDB 11.4.13）**：
- 迁移执行：`2026_10_07_000002_add_navigation_visibility_and_asset_submissions  218.30ms DONE`
- 容器内 `php -l` 无语法错误，`wc -c` 与本地一致（5256）
- 核验：`settings.navigation_visibility`=longtext/NULL ✓；`checkout_requests` 三新列 ✓ + 两索引 ✓；`asset_creation_submissions` 18 列 ✓ + 6 索引 + 1 unique + PRIMARY ✓（2026-10-29 复核修正：此前记录"19 列"为统计口径误差，库与迁移文件一致为 18 列）

**验收标准确认**：
- [x] 三张表结构扩展在部署库执行成功，Schema 与设计完全一致 ✅
- [x] 迁移幂等（hasColumn/hasTable/getIndexes 守卫），down() 可逆 ✅
- [ ] PHPUnit 测试存入库但未在容器内运行（缺 dev 依赖），留待 CI 补跑

**备注**：传输工作流改进——DB-2 起改用 **heredoc(`<<'EOF'`) + `docker cp`** 同步源码，彻底规避 base64 超长单行被终端截断的问题。

### ✅ Task DB-3：Group 模板（已完成）

**完成时间**：2026-10-07
**代码产出**：
- [迁移](file:///d:/Project/snipe-it/database/migrations/2026_10_07_000003_seed_app_group_templates.php)：幂等预置两个权限组模板
  - `系统管理员` → `{"superuser":1}`
  - `app用户` → `{"app.login":1,"assets.view.requestable":1}`
  - 应用层幂等（`permission_groups.name` 无唯一索引，按 name 查重用 `exists()`）；不覆盖同名组、不改用户/成员
  - down() 仅删除本迁移创建的无成员、权限 JSON 与模板完全匹配、`created_by` 为空的组（不误删用户自建/改动的同名组）
- [config/permissions.php](file:///d:/Project/snipe-it/config/permissions.php)：新增 `Mobile (App)` 权限分组，含 `app.login` 键（供 Group UI/Gate 识别；`app.login` 的 Gate 消费在 DAO/BIZ 层实现）
- [测试](file:///d:/Project/snipe-it/tests/Feature/Database/SeedAppGroupTemplatesTest.php)：4 个测试（幂等、模板权限匹配、不覆盖同名组、down 保留既有组）

**数据库层实测验证（部署 MariaDB 11.4.13）**：
- 迁移执行：`2026_10_07_000003_seed_app_group_templates  40.57ms DONE`
- 预置结果：`系统管理员` `{"superuser":1}`、`app用户` `{"app.login":1,"assets.view.requestable":1}`，均 `created_by`=NULL
- 幂等：重复运行迁移 `Nothing to migrate`，groups 仍为 2
- 回滚：无 `--force` 时被 production 保护拒绝（预期安全行为）；`--force` 后 `groups_after_rollback=0`，再迁移可逆恢复两组

**验收标准确认**：
- [x] 两组模板可重复初始化且不覆盖已有用户/同名组（幂等实测）✅
- [x] down() 仅删除本迁移创建的组（回滚实测）✅
- [ ] PHPUnit 测试存入库但未在容器内运行（缺 dev 依赖），留待 CI 补跑

**备注**：无密钥泄漏；`app.login` 权限键已注册但 Gate 校验留待 DAO/BIZ 层消费。

### ✅ Task DAO-1：扩展 Model + 新增 AssetCreationSubmission Model（已完成）

**完成时间**：2026-10-07
**代码产出**：
- [AssetCreationSubmission](../../app/Models/AssetCreationSubmission.php)：新表 `asset_creation_submissions` 的 Eloquent Model；fillable 覆盖全部 16 个业务列 + casts（`status` → `AssetCreationSubmissionState`、`proposed_fields` → array）+ 7 个 `BelongsTo`（submitter/reviewer/createdAsset/assetModel/statuslabel/company/location）+ `pending`/`approved`/`rejected` 三个状态作用域；无 Presenter（走 API Transformer / review Action 消费）
- [AssetCreationSubmissionState](../../app/Enums/AssetCreationSubmissionState.php)：枚举 `pending`/`approved`/`rejected`，`isOpen()`/`isTerminal()`；status 列 varchar 便于将来扩展
- [CheckoutRequest](../../app/Models/CheckoutRequest.php)：fillable 增补 `target_asset_id`/`resolution_note`/`resolved_by`；casts 增补 `target_asset_id`/`resolved_by` int；新增 `targetAsset()`/`resolvedBy()` BelongsTo 关联
- [Setting](../../app/Models/Setting.php)：`navigation_visibility` 增补 `array` cast；新增 `isNavigationVisible(string $menuKey): bool` 帮助方法（空值→全显示，显式 false→隐藏，未知 key→可见）
- [AssetCreationSubmissionFactory](../../database/factories/AssetCreationSubmissionFactory.php)：配套 `approved()`/`rejected()` 状态工厂

**测试产出**：
- [AssetCreationSubmissionTest](../../tests/Unit/Models/AssetCreationSubmissionTest.php)：7 用例（默认 pending 与枚举 cast、fillable 批量赋值、submitter/reviewer、assetModel/statuslabel、createdAsset、三状态作用域计数、approved 终态）
- [SettingNavigationVisibilityTest](../../tests/Unit/Models/SettingNavigationVisibilityTest.php)：4 用例（空列全显示、显式 false、已知 true/未知 key、空数组默认可见）
- [CheckoutRequestTest](../../tests/Unit/Models/CheckoutRequestTest.php)：新增 3 用例（targetAsset 关系、resolver/note 批量赋值、target/resolver 默认 null）

**验收标准确认**：
- [x] 新增 `AssetCreationSubmission` Model 及枚举，覆盖 DB-2 新表全部字段与关联 ✅
- [x] `CheckoutRequest`/`Setting` 扩展与 DB-2 字段一致，未破坏现有 pending/fulfilled/canceled 状态机 ✅
- [x] 遵循 `.ai/rules/controllers.md`（未引入 Repository/DTO）与 `.ai/rules/boost/models.md`（新建 Model 配套 factory）✅
- [x] 8 个 PHP 文件在容器 `php -l` 无语法错误 ✅
- [ ] PHPUnit 测试存入库但未在容器内运行（缺 dev 依赖），留待 CI 补跑

**备注**：DAO-1 修订了 `QUICK_SPEC.md` 设计项（去 Repository/DTO，落地 Eloquent Model + Action），消除设计债第 1 条；Android 客户端模块命名（`AuthSessionRepository`/`RequestRepository`/`InventoryRepository`）属客户端命名，不是服务端 PHP Repository，无需修改。

### ✅ Task DAO-2：导航 key allowlist 与 Group 能力映射统一读取（已完成）

**完成时间**：2026-10-07
**代码产出**：
- [NavigationVisibility](../../app/Services/NavigationVisibility.php)：导航 key 注册 + 能力映射 + allowlist 读写统一层
  - `KEYS` 常量：17 个稳定 menu key → 所需权限（Group 能力）映射（hardware→assets.view、licenses→licenses.view、…、companies→companies.view）
  - `allowedKeys(): array`：注册表 key 全集
  - `requiredPermission(string $key): ?string`：key → Group 能力；未知 key 返回 null
  - `isVisible(string $key): bool`：站点 allowlist 判断，委托 `Setting::isNavigationVisible()`
  - `hiddenKeys(): array`：当前隐藏的 key 列表
  - `saveHidden(array $keys): void`：持久化 allowlist（指定 key 隐藏、其余显式 true、未知 key 忽略），走属性直写非批量赋值
  - 内部经 `Setting::getSettings()` 读取，无需外部注入 Model；避免在 Blade 直接解析 settings JSON
- [Setting](../../app/Models/Setting.php)：`navigation_visibility` 补入 `$fillable`（供 Web 导航设置页与测试工厂批量赋值）

**测试产出**：
- [NavigationVisibilityTest](../../tests/Unit/Services/NavigationVisibilityTest.php)：7 用例（key 集合、每 key 有权限映射、未知 key null、空 allowlist 全显、saveHidden 持久化且只隐藏指定 key、忽略未知 key、复存恢复已隐藏 key）

**验收标准确认**：
- [x] 导航 key allowlist 与 Group 能力映射统一由一个服务读取（符合 DAO-2 定义）✅
- [x] 遵循 `.ai/rules`（服务类，无 Repository/DTO）；`Setting::isNavigationVisible()`（DAO-1）被复用 ✅
- [x] 3 个 PHP 文件容器 `php -l` 无语法错误 ✅
- [ ] PHPUnit 测试存入库但未在容器内运行（缺 dev 依赖），留待 CI 补跑

**备注**：隐藏导航项为 UI 层变更，不得作为鉴权手段；BIZ-4/API-1 仍须通过 Policy/Gate 在服务端校验权限。

### ✅ Task BIZ-0：验证 Passport PKCE、2FA/SSO、OAuth client 与双地址，冻结认证方案（已完成）

**完成时间**：2026-10-07
**类型**：受控 PoC 与安全验证（只读探测，无代码改动）

**探测方法**：在部署容器 `snipeit-app`/`snipeit-db` 上只读查询；密钥类（APP_KEY、DB 密码、LDAP/SAML 私钥、client secret）一律只报 `present/absent`，不回显值。

**探测结果（部署事实）**：

| 检查项 | 结论 |
| :--- | :--- |
| 框架 | Laravel Framework 12.68.0 |
| guard 结构 | `web`→session；`api`→**passport**；`oidc`→oidc（存在，未启用 SSO） |
| Passport 表 | 5 张 oauth 表齐全，migrations 已执行 |
| OAuth clients | ① Personal Access Client；② Password Grant Client（provider=users）；**无 Authorization Code + PKCE client** |
| config.passport | `personal_access_client.id=null`、`secret=null`（config 未填，仅 DB 有 id=1）；`client_uuids=false`；`expiration_years=20`；`cookie_name=snipeit_passport_token` |
| 登录方式开关 | `ldap_enabled=null`、`saml_enabled=0`、`google_login=0`、`login_remote_user_enabled=0`、`login_common_disabled=0` —— 均为默认关闭 |
| 2FA | `two_factor_enabled=null`（未启用） |
| APP_URL | `http://192.168.31.236:8000`（http，非 https；内网部署） |

**冻结的认证方案（供 F2/APP-1/BIZ-4 引用）**：
1. **Android 首次登录用 Authorization Code + PKCE**：现状无此 client，需在 APP-1 前用 `php artisan passport:client --grant_type=authorization` 新增（用户态/`--no-interaction` 传 redirect）；**client secret 生成后由用户安全保存，不写入仓库/文档**。App 授权码换 token + refresh token 续期，符合 F2"系统浏览器验证 + Token 会话"。
2. **无需处理 2FA/SSO 浏览器回跳**：探测显示 2FA 未启用、无 LDAP/SAML/Google/远程登录，当前纯本地账号。归档为"后置可选项"，将来启用时须复测 OAuth 回跳。
3. **双地址（内外网）与 OAuth**：APP_URL 现为单个内网地址；切换内外网时每个地址各自维护 OAuth client 授权与 Token（F7 已定义），且须保证配置的 redirect 与实际访问地址一致。
4. **纯 App 用户 Web 禁入**：仅 UI 隐藏，不用于鉴权；BIZ-4 须经 Middleware/Gate 在服务端校验。

**遗留动作**：新增 `authorization` grant client 属于 APP-1/BIZ-4 实施步骤，非 BIZ-0 范围，已在此冻结参数与安全约束，届时执行。

**验收标准确认**：
- [x] 认证现状（guard/Passport/oauth clients/登录方式/2FA/APP_URL）已探测并记录 ✅
- [x] 认证方案已冻结，明确 PKCE client 新增与 secret 安全处理 ✅
- [x] 只读探测，无敏感值泄漏（密钥仅报存在与否） ✅

**备注**：未改动任何代码；BIZ-4 依赖 BIZ-0 的冻结结论，可在其实现中落地 Web 禁入豁免逻辑。

### Task BIZ-1：扩展申请动作（Component 目标资产 + Accessory 数量）✅ 已完成

**完成时间**：2026-10-16
**代码产出**：

| 文件 | 变更 |
| :--- | :--- |
| `app/Actions/CheckoutRequests/CreateCheckoutRequestAction.php` | 返回值 `bool` → `CheckoutRequest`（新流程可取申请 ID，4 处既有调用方均忽略返回值、源码兼容）；补 `use App\Models\CheckoutRequest`；通知块 `catch (\Exception)` → `catch (\Throwable)`（通知失败不中断申请） |
| `app/Models/Traits/Requestable.php` | `request()` 显式返回落库后的 `CheckoutRequest` 实例 |
| `tests/Feature/Requests/CreateCheckoutRequestActionTest.php` | 6 个测试：组件目标资产落库、他人资产拒绝、缺失资产拒绝、配件数量落库、**返回新建 pending 申请（新增）**、重复申请去重 |

**远程测试结果**（NAS 192.168.109.128，容器 `snipeit-app` 真实 MariaDB，tinker 端到端实测）：
- ✅ T1 组件申请带目标资产+数量：request id=5，state=pending，target_asset_id=10，qty=2
- ✅ T2 配件申请带数量：request id=6，qty=3，target_asset_id=NULL
- ✅ T3 重复申请：DuplicateCheckoutRequest（跨会话验证，上次运行的 pending 记录正确拦截）
- ✅ T4 他人目标资产：AuthorizationException
- ✅ T5 不可申请项：ItemNotRequestable
- ✅ DB 落库核对：requestable_type/requestable_id/state/target_asset_id/quantity/user_id 全部正确
- 测试脚本：`storage/app/biz1_test.php`（可重复执行，幂等清理）

**验收标准确认**：
- [x] Action 支持 Component `target_asset_id`（存在性/借用人/assigned_type/FMCS `canCheckoutTo` 校验）✅
- [x] Action 支持 Accessory/数量型 `qty` ✅
- [x] 复用既有去重（`DuplicateCheckoutRequest`）与通知（`RequestAssetNotification`）路径 ✅
- [x] 返回新建申请供新流程取 ID，既有调用兼容 ✅
- [x] 单元测试入库（6 个），远程功能测试全部通过 ✅

**环境变更记录**（本轮同步开发时发生）：
1. NAS IP 由 192.168.31.236 变更为 **192.168.109.128**（fnOS `MyNas`），容器重建为官方 stock 镜像，APP_URL 已随新 IP 配置
2. 数据库 bind mount（`/vol1/docker/Snipe-IT/data/mysql`）保留：DB-1/DB-2/DB-3 迁移成果、Group 种子、admin 账号全部在位
3. 容器缺本迭代 DAO/BIZ 代码 → 已重新同步 12 个 PHP 文件（Action/Model/Trait/Service/Enum/Factory/迁移/config）并逐一 `php -l` 通过
4. 官方镜像 `.env` 的 `MAIL_PORT=${MAIL_PORT_587_TCP_PORT}` 未解析导致非法 SMTP Dsn → 测试环境已改 `MAIL_MAILER=log`（通知写日志）
5. 测试环境新增可复用测试数据（`BIZ1` 前缀）：用户 biz1_test_user/biz1_other_user/biz1_t4_requester、资产 BIZ1-TAG-1/2、组件/配件各 2、分类/型号、checkout_requests 2 条 pending（供 BIZ-2 整单发放继续使用）

**备注**：PHPUnit 测试运行仍受限于容器无 dev 依赖（入库待 CI）；本轮 BIZ-1 已通过远程功能实测补偿验证。

### ✅ Task BIZ-2：申请 ID 整单发放/拒绝事务 ✅ 已完成

**完成时间**：2026-10-29
**代码产出**：

| 文件 | 变更 |
| :--- | :--- |
| `app/Actions/CheckoutRequests/ResolveCheckoutRequestAction.php`（新增） | `fulfill($request, $reviewer, ?$note)` / `reject($request, $reviewer, $reason)` 双入口：事务内 `lockForUpdate` 锁申请行并复查 pending（并发/重复提交防双发）→ 锁库存/目标行 → 复查余量与 FMCS → 复用四类 Checkout 写入核心（Asset 走 `Asset::checkOut()` 含事件+自动结算；Accessory 逐行 `AccessoryCheckout`；Consumable 逐行 `consumables_users`；Component 单行 `components_assets` 到 `target_asset_id`）→ 同事务 `FulfillCheckoutRequestAction` 结算 + `resolution_note` 落库；事务后派发 `CheckoutableCheckedOut`（通知+Actionlog，`catch \Throwable` 不中断）。拒绝：锁行 → `state=canceled + canceled_at + resolved_by + resolution_note` → Asset `requests_counter` 回减。Legacy License/AssetModel 请求前置拒绝；库存不足抛 `CheckoutNotAllowed` 整体回滚保持 pending |
| `tests/Feature/Requests/ResolveCheckoutRequestActionTest.php`（新增） | 12 个测试：四类整单发放 happy path、无权限拒绝、重复 fulfill 防双发、库存不足保持 pending、Component 无目标/目标属他人拒绝、拒绝含理由+counter 回减、拒绝非 pending 抛异常、空理由 InvalidArgumentException |

**关键设计决策**（与 QUICK_SPEC 374 行内部契约逐条对应）：
- 不经 HTTP 调用现有 Checkout Controller；四类写入核心逐行复刻各 Web Controller 事务内写入（锁定顺序统一为"先锁请求行、再锁库存行"防死锁）
- Asset 分支由 `checkOut()` 内部事件驱动结算（`fulfilled_by=auth()`，即 API 调用方 reviewer）；Accessory/Consumable/Component 分支事务内显式结算（`fulfilled_by=$reviewer->id`）；事件 listener 仅处理 pending 行，无双结算
- 整单语义：一次事务交付 `remainingQuantity()` 全部剩余；**不得部分发放**

**远程测试结果**（NAS 192.168.109.128，容器 tinker 端到端实测，脚本 `storage/app/biz2_test.php` 增量断言模式）：
- ✅ T1 Asset 整单发放：state=fulfilled，fulfilled_qty=1/1，fulfilled_by=reviewer，资产指派申请人
- ✅ T2 Accessory 整单发放：fulfilled_qty=3，增量 checkout 行 +3（单次 fulfill 仅写 qty 行，无双写）
- ✅ T3 Component 整单发放到目标资产：fulfilled_qty=2，pivot 增量 +1（assigned_qty=2）
- ✅ T4 Consumable 整单发放：fulfilled_qty=2，pivot 增量 +2
- ✅ T5 重复 fulfill：InvalidCheckoutRequestTransition，发放行数 8→8（无双发）
- ✅ T6 库存不足（qty=999 > 余量）：CheckoutNotAllowed，请求保持 pending，发放行数不变（整单回滚）
- ✅ T7 无 checkout 权限 reviewer：AuthorizationException
- ✅ T8 拒绝：state=canceled，resolved_by/reason/canceled_at 落库，Asset requests_counter 1→0，资产未指派
- ✅ T9 空理由拒绝：InvalidArgumentException，请求保持 pending
- ✅ DB 落库核对：id 39/40/41/42（四类 fulfilled）、id 44（canceled）字段全部正确

**执行中的问题与修复**（过程留痕）：
1. 测试脚本 v1 用绝对行数断言，把历史轮残留发放行误判为"双写"（31/35 两批时间戳实际为脚本两次运行的累积）→ 改**增量断言**（fulfill 前后行数差）后 9/9 通过；最小复现（单次 fulfill qty=2 → 行 0→2）确认 Action 单次写入正确
2. `User::firstOrCreate` 的 `permissions` 属性不落库（mass-assignment 受限）→ superuser reviewer 需 `forceFill(['permissions' => '{"superuser":"1"}'])->save()`；该坑已记入验证脚本注释
3. 内联 `tinker --execute` 中文字符串经多层 shell 传输损坏（查询返回 null → TypeError）→ 一律改用 UTF-8 脚本文件 `require` 方式执行

**验收标准确认**：
- [x] 事务内锁定请求及库存（lockForUpdate 固定顺序），核查 checkout 权限、目标用户、Component 目标 Asset、FMCS、余量、幂等性 ✅
- [x] 复用原有 Checkout 写入与 Actionlog/通知（事件路径），不经 HTTP 调用 Controller ✅
- [x] 同一事务内由既有 `FulfillCheckoutRequestAction` 结算 ✅
- [x] 库存不足保持 pending，不得部分发放（T6 实测整单回滚）✅
- [x] 并发防双发（T5 实测：重复 fulfill 抛异常且发放行数不变）✅
- [x] Legacy License/AssetModel 请求由既有 Web 流程负责（前置类型守卫拒绝整单发放）✅
- [x] 拒绝记录 resolved_by/resolution_note（reason 必填 1-1000 字）+ Asset requests_counter 回减 ✅
- [ ] PHPUnit 测试存入库（12 用例），运行待 CI（容器无 dev 依赖）

**备注**：测试数据 `BIZ2` 前缀（reviewer=5、plainReviewer=6、t6User、BIZ2-TAG-1/2、耗材）留在测试库供后续 Presentation 层 API-1 集成测试复用；`storage/app/biz2_test.php` 为可重复执行的幂等验证脚本。

### ✅ Task BIZ-3：盘点字段分权、草稿提交/审核建档、审前再查重 ✅ 已完成

**完成时间**：2026-10-29
**代码产出**：

| 文件 | 变更 |
| :--- | :--- |
| `app/Actions/AssetCreationSubmissions/CreateAssetCreationSubmissionAction.php`（新增） | `run($submitter, $scanKind, $scanValue, $assetTag, $serial, $modelId, $statusId, $proposedFields, $companyId, $locationId): AssetCreationSubmission` 静态入口：`$submitter->can('audit', Asset::class)` 门禁（盘点员分权）→ `scan_kind` 白名单 `['asset_tag','serial']` → scan_value trim 后拒含 `"://"`（不信任扫码 URL）→ asset_tag 必填 1-255 → model_id/status_id 存在性校验 → **提交时查重**（`Asset::withTrashed()` 按 tag/serial，DB-1 全表唯一语义）冲突抛 `AssetIdentifierConflict` → `proposed_fields` 经 `array_intersect_key` 白名单（仅 `name`,`notes`）→ 事务内 `status=pending` 落库 |
| `app/Actions/AssetCreationSubmissions/AssetSubmissionReviewAction.php`（新增） | `approve($submission, $reviewer, ?$note): Asset` / `reject($submission, $reviewer, $reason): AssetCreationSubmission`（QUICK_SPEC 368 行类契约）。approve：`assets.create` 权限 → 事务内 `lockForUpdate` 锁草稿 + pending 复查（防双审）→ **审前再查重**（withTrashed，冲突抛异常且草稿保持 pending）→ 逐属性构造 Asset（绝不写 assigned_to/assigned_type）→ save 失败抛异常回滚 → 草稿落 `approved + reviewed_by/at + review_note + created_asset_id`（UNIQUE 至多一资产）。reject：理由 1-1000 字 → 锁行复查 → `rejected + reviewed_by/at + review_note`，绝不创建资产 |
| `app/Exceptions/AssetIdentifierConflict.php`（新增） | 提交/审前查重冲突异常（API 层将映射 409），风格照 `DuplicateCheckoutRequest` |
| `app/Exceptions/AssetSubmissionAlreadyReviewed.php`（新增） | 草稿已被审核异常（409） |
| `tests/Feature/AssetCreationSubmissions/CreateAssetCreationSubmissionActionTest.php`（新增） | 10 用例：提交落库 pending、白名单过滤、无 audit 权限拒绝、scan_kind 白名单、URL/空白扫码拒绝、现有与软删除 tag 冲突、serial 冲突、同码草稿堆叠、model/status 缺失 |
| `tests/Feature/AssetCreationSubmissions/AssetSubmissionReviewActionTest.php`（新增） | 9 用例：approve 建档+actionlog+关草稿、审前 tag/serial/软删除冲突保持 pending、双审拒绝、无 create 权限拒绝、拒绝留痕不建资产、双重拒绝、空理由 |

**关键设计决策**：
- 权限分权：提交者持 `assets.audit`（AssetPolicy::audit），审核者持 `assets.create`（SnipePermissionsPolicy::create），与 QUICK_SPEC 107 行验收一致
- 查重两道防线：提交时（用户即时反馈）+ 审前再查（覆盖提交到审核窗口期被抢占的竞态），均含软删除行
- `created_asset_id` 列级 UNIQUE 提供最终兜底：即便守卫回归，一草稿至多一资产
- 审核通过的标准 `create` Actionlog 由 `AssetObserver::created` 在 save 时自动写入（归属审核者会话），Action 内不再显式 `logCreate()` 以免重复记日志；审核备注保留在草稿 `review_note`

**远程测试结果**（NAS 192.168.109.128，容器 tinker 端到端实测，脚本 `storage/app/biz3_test.php` v2 幂等模式，`$sfx` per-run 后缀）：
- ✅ T1 提交落库 pending（tag/model/status/submitted_by 正确）
- ✅ T2 proposed_fields 白名单（name/notes 保留，其余键被剔除）
- ✅ T3 无 audit 权限用户提交被拒
- ✅ T4.1-T4.3 畸形扫码拒绝（scan_kind=url、scan_value 含 `https://`、纯空白）
- ✅ T5.1 现有资产 tag 冲突 / T5.2 软删除资产 tag 冲突 / T5.3 现有 serial 冲突均抛 `AssetIdentifierConflict`
- ✅ T6 同码多草稿可堆叠（pending=2，等审核择一）
- ✅ T7 approve 建档 + 单条 create Actionlog + 草稿关闭（approved、reviewed_by/at、created_asset_id 关联）
- ✅ T8 双重 approve 抛 `AssetSubmissionAlreadyReviewed`，资产数不变
- ✅ T9 审时冲突（审前窗口被建同 tag 资产）抛异常，草稿保持 pending，无资产产生
- ✅ T10 无 create 权限审核者被拒
- ✅ T11 reject 关闭草稿（reason 留痕），不创建资产
- ✅ T12 空理由拒绝抛 InvalidArgumentException，草稿保持 pending
- ✅ DB 落库核对：id 24（approved→asset 37）/25/26（pending 堆叠）/27（竞态保持 pending）/28（rejected）字段全部正确

**执行中的问题与修复**（过程留痕）：
1. v1 测试脚本非幂等（固定 tag 撞上一轮产物抛冲突，连锁 7 项 FAIL）→ v2 全部标识符加 per-run 后缀 `$sfx`，可重复执行
2. v1 的 T9 `$assetsBefore9` 定义在 try 内、catch 内引用（作用域错误）→ 移到 try 外初始化
3. T7 首跑 actionlog=2：`AssetObserver::created` 已自动写 `create` 日志，Action 内显式 `logCreate()` 造成**重复记日志**（设计期误判"Asset 无 created Observer"，SQL 取证 id 104/105 两行证实）→ 删除 Action 内显式 `logCreate()`，复用 Observer 日志，`assertDatabaseHas` 断言不变，复跑 16/16 通过

**验收标准确认**（QUICK_SPEC 107 行）：
- [x] 扫描不存在时可提交草稿（T1）✅
- [x] `assets.create` 审核者可通过创建 Asset 或拒绝并记录原因（T7/T11）✅
- [x] 审前和提交时检查唯一性（T5/T9，含软删除）与必填字段（T4/T12）✅
- [x] 分权：提交 `assets.audit`、审核 `assets.create`（T3/T10）✅
- [ ] PHPUnit 测试存入库（19 用例），运行待 CI（容器无 dev 依赖）

**备注**：测试数据 `BIZ3` 前缀（biz3_auditor=8、biz3_reviewer=9、biz3_plain=10，草稿 id 24-28、资产 37）留在测试库供 API-2 集成测试复用；`storage/app/biz3_test.php` 为可重复执行的幂等验证脚本。

### ✅ Task BIZ-4：纯 App 用户业务 Web 禁入及 OAuth 豁免 ✅ 已完成（Business Layer 收官）

**完成时间**：2026-10-29
**代码产出**：

| 文件 | 变更 |
| :--- | :--- |
| `app/Http/Middleware/PureAppUserWebAccess.php`（新增） | 契约签名 `handle(Request $request, Closure $next): Response`（QUICK_SPEC 371 行）。判据为"**有效权限**而非 Group 名称"（QUICK_SPEC 409 行）：用户持 `app.login` 且有效授权权限全部落在 App-only 集合 `['app.login','assets.view.requestable','assets.audit','assets.create','self.api']` 之外没有任何一票 → 判为纯 App 用户；经 `User::hasAccess()` 逐 key 解析（合并直授/Group、尊重 -1 显式拒绝）。纯 App 用户命中业务 Web 路由 → 返回与既有 `authorize` 中间件一致的 403 视图；豁免按 URI **首段**精确匹配 `['oauth','login','logout','two-factor','two-factor-enroll','password','google','account']`（OAuth 授权/登录/2FA/找回/账户/退出全保留，`admin/...` 不会被前缀误豁免）；访客与非纯用户直接放行 |
| `app/Http/Kernel.php`（修改） | `PureAppUserWebAccess` 追加到 **web** 组末尾（SubstituteBindings 后）：所有 Web 路由统一受控；api 组不动——Passport Bearer（既有第三方 Token）不受影响 |
| `app/Providers/AuthServiceProvider.php`（修改） | 新增 `Gate::define('app.login')` → `User::hasAccess('app.login')`：使 `authorize:app.login` / `@can` / `Gate::allows` 对后续 App API 端点（API1/API2/API5/API8）可用；纯增量 Gate，无既有路由检查该能力，存量 Token 行为零变化 |
| `tests/Feature/Middleware/PureAppUserWebAccessTest.php`（新增） | 13 用例：纯用户业务 Web 403（HTTP 级）、account 200（HTTP 级）、7 条豁免路径放行、审计员（app.login+assets.audit）仍禁、checkout 持有者放行（表 406）、管理员组合放行（HTTP 级）、superuser 放行、无 app.login 放行、访客放行、Group 授予 app.login 仍禁（按有效权限）、Group 业务权限解封、app.login Gate 三态、web 组含/api 组不含中间件（第三方 Token 回归） |

**关键设计决策**：
- **纯 App 用户判据**（QUICK_SPEC 409 行"拥有 `app.login` 且没有有效管理权限；优先按有效权限而非 Group 名称"）：有效授权权限集合（直授 ∪ Groups，经 `hasAccess` 解析）中任何一票落在 App-only 集合之外即解封。App-only 集合 = `app.login`（入口本身）+ `assets.view.requestable`（app用户 组模板自带）+ `assets.audit`（盘点员按表 405 仍"仅 OAuth/认证必要页"）+ `assets.create`（草稿审核员同属 App 侧操作者）+ `self.api`（个人 Token 管理属账户域，account 页已豁免）；superuser/checkout/view 等任何业务权限即解封
- **豁免按 URI 首段匹配而非子串**，避免 `admin/login-attempts` 被误豁免；账户/退出/恢复入口可用（QUICK_SPEC 101 行）
- **放行顺序**：先判访客（登录流程零影响，HTTP 内核实测 302→/login）、再判非纯用户、纯用户仅拦截业务路径
- 403 复用 `layouts/basic + errors/403`，与 `CheckPermissions` 同一表现层，无新增文案键

**远程测试结果**（NAS 192.168.109.128，容器 tinker 实测 + HTTP 内核级，脚本 `storage/app/biz4_test.php` 幂等模式，两轮均 14/14）：
- ✅ T1 纯用户 GET /hardware → 403（中间件级）
- ✅ T2 纯用户 7 条豁免路径（oauth/authorize、login、two-factor、two-factor-enroll、password/reset、logout、account）全部放行
- ✅ T3 审计员（app.login+assets.audit）仍禁（表 405 语义）
- ✅ T4 checkout 持有者（app.login+accessories.checkout）放行（表 406 语义）
- ✅ T5 管理员（app.login+assets.view）放行；T6 superuser 放行
- ✅ T7 无 app.login 用户放行（新规则对其不适用）
- ✅ T8 访客放行
- ✅ T9 Group 授予 app.login（无直授权限）仍禁 → 按有效权限而非 Group 名称
- ✅ T10 Group 业务权限 + 直授 app.login 放行（"管理 Group + app用户"组合）
- ✅ T11 HTTP 内核级访客 GET /hardware → 302 → /login（登录流程零影响）
- ✅ T12 app.login Gate：pure=true / plain=false / super=true
- ✅ T13 web 组含中间件、api 组不含（既有第三方 Token 回归）
- ✅ T14 存量 admin（id=1）放行（存量管理员零误伤）

**验收标准确认**（QUICK_SPEC 102 行）：
- [x] 纯 `app用户` 禁止业务 Web（T1/T3/T9）✅
- [x] OAuth 登录与 App API 可用（T2/T11；api 组不受控 T13）✅
- [x] 兼管理组不被错误阻止（T4/T5/T6/T10/T14）✅
- [x] 既有第三方 Token 不受新规则误伤（T13 结构断言 + Gate 纯增量、无存量路由检查 app.login）✅
- [ ] PHPUnit 测试存入库（13 用例），运行待 CI（容器无 dev 依赖）

**备注**：测试数据 `biz4*` 前缀用户（id 19-42 两轮）与两个 BIZ4 Group 留在测试库；`storage/app/biz4_test.php` 为可重复执行的幂等验证脚本（两轮 14/14）。

### ✅ Task WEB-1：Admin Settings 导航卡片、导航设置页、菜单显示规则接入 ✅ 已完成

**完成时间**：2026-10-30
**代码产出**：

| 文件 | 变更 |
| :--- | :--- |
| `app/Http/Controllers/NavigationSettingsController.php`（新增） | QUICK_SPEC 361 行契约 `index(): View` / `update(UpdateNavigationSettingsRequest $request): RedirectResponse`。构造器注入 `NavigationVisibility`，读写全部经服务；页面按主菜单（7 key）/设置菜单（10 key）分两栏展示 17 个稳定 key 的当前勾选态；保存时 `hidden[]` 之外的所有 key 显式写 true（存储 JSON 自描述），空提交即恢复默认全显；标签复用布局菜单同一批 `trans()` 键避免两处文案漂移 |
| `app/Http/Requests/UpdateNavigationSettingsRequest.php`（新增） | `authorize()` 走 `Gate::allows('superuser')`（仅 Superuser 可改，QUICK_SPEC 验收要求）；`hidden` 数组内每项 `Rule::in(NavigationVisibility::allowedKeys())` 白名单校验，未知 key 拒绝（存储 JSON 不可被投毒） |
| `routes/web.php`（修改） | admin 组内新增 `GET /admin/navigation`（`settings.navigation.index`，含 breadcrumbs：Admin Settings → Navigation）与 `POST /admin/navigation`（`settings.navigation.save`） |
| `resources/views/settings/navigation.blade.php`（新增） | AdminLTE box 表单：17 个复选框（勾选=隐藏）分主菜单/设置菜单两栏、恢复默认按钮（JS 清空勾选并提交）、说明文字（隐藏仅影响显示，权限与直链不变）；CSRF 常规 POST |
| `resources/views/settings/index.blade.php`（修改） | Admin Settings 索引页新增 Navigation 卡片（`nav-toggle` 图标 + `navigation_help` 副标题 + 搜索 keywords），置于 localization 卡片前 |
| `resources/views/layouts/default.blade.php`（修改） | 顶部导航 6 个入口（hardware/licenses/accessories/consumables/components/users）与左侧 sidebar 7 个入口（含 users treeview、settings treeview 内 10 个子项）各包一层 `$navVisibility->isVisible(key)`，与原 `@can` 判定**叠加**（AND）：allowlist 只做显示裁剪，绝不替代 Policy；导航设置页自身不在 17 key 内，全隐藏时仍可进入=恢复入口 |
| `resources/lang/en-US/admin/settings/general.php`、`resources/lang/zh-CN/admin/settings/general.php`（修改） | 新增 `navigation`、`navigation_title`、`navigation_help`、`navigation_section_main/setup`、`navigation_restore_defaults`、`navigation_visibility_note` 键及搜索 `keywords.navigation`（中英双语） |
| `tests/Feature/Settings/NavigationSettingsTest.php`（新增） | 10 用例：访客 302、非 superuser 页面/保存 403、superuser 200、保存隐藏+持久化（JSON 自描述断言）、空提交恢复、未知 key 拒绝（Snipe-IT Handler 渲染 JSON 校验失败为 200+`status:error`，断言按此行为）、隐藏后布局无链接但设置页可达（恢复入口）、UI 隐藏不改变路由权限（403 不变）、Gate 判定与 allowlist 无关 |

**关键设计决策**：
- **恢复入口兜底**：`admin/navigation` 路由本身不在 17 个可隐藏 key 中，即便全部业务菜单被隐藏，superuser 仍可从 Admin Settings 卡片进入导航设置页恢复；Admin Settings 卡片入口也未纳入 allowlist
- **17 key 与 DAO-2 `NavigationVisibility::KEYS` 单一事实源**：页面遍历 `allowedKeys()` 渲染，controller 不硬编码清单；`hidden` 校验规则同样引用服务
- **显示裁剪与权限判定正交**：`@if(isVisible)` 包在原 `@can` 外层，两者叠加；删除 allowlist 判定不会影响任何权限行为（远程 T7 验证 plain user 隐藏前后均 403）
- Web POST 校验失败走 Snipe-IT 统一行为（302 回跳/JSON `status:error`），不自定义错误渲染

**远程测试结果**（NAS 192.168.109.128，**端到端 HTTP curl 实测**（真实登录 session、CSRF token、302/403 状态码、页面内容断言），脚本 `storage/app/web1_http_test.sh`，两轮 22/22）：
- ✅ T1 访客 GET /admin/navigation → 302 登录
- ✅ T2 superuser 登录成功且 session 确认非回跳
- ✅ T3 设置页渲染：标题/两栏分区/17 个复选框
- ✅ T4 保存 hidden=[licenses,components] → 302；重载后 licenses 复选框呈 checked（持久化）
- ✅ T5 隐藏后首页 HTML 无 /licenses、/components 链接，/hardware 仍在
- ✅ T6 恢复入口不受影响：admin settings 200、admin/navigation 200
- ✅ T7 plain user：GET /licenses 403（UI 隐藏≠授权）、GET /admin/navigation 403、带 CSRF POST 保存 403
- ✅ T8 未知 key → Snipe-IT JSON `{"status":"error"}` + `hidden.0` 校验消息
- ✅ T9 空提交恢复默认 → 302；/licenses、/components 回到菜单
- ✅ DB 终态核对：`settings.navigation_visibility` 恢复 17 key 全 true
- 夹具：`storage/app/web1_setup.php` 创建 web1_admin（superuser）/web1_plain，密码经 `Hash::make`（**User 无 password mutator，firstOrCreate 明文密码不可登录**——过程缺陷已修复）

**执行中的问题与修复**（过程留痕）：
1. 夹具密码明文：User 模型无 password mutator，`password` 直接落库不哈希 → setup 改用 `Hash::make()`（远程 T2 无法登录时 SQL/Hash::check 取证定位）
2. 登录字段名：Snipe-IT 登录表单字段是 `username` 而非 `email` → 测试脚本改传 username
3. bash 脚本用 `HOME` 作变量名覆盖了导出的 `$HOME` 环境变量 → 后续所有 curl/env 子进程 "Argument list too long" 全数 FAIL；改名 `HTML` 后恢复
4. checkbox 断言口径：`nav-visibility-checkbox` 类名出现 18 次（恢复按钮 JS 里 1 次）→ 改数 `name="hidden[]"` 恰 17
5. JSON 校验失败预期 422，实际 Snipe-IT Handler 渲染 200+`status:error`（与既有全站行为一致）→ 远程脚本与 PHPUnit 断言均改为校验错误负载

**验收标准确认**（QUICK_SPEC WEB-1）：
- [x] Admin Settings 出现 Navigation 卡片，点击进入设置页 ✅（T2/T3）
- [x] 勾选隐藏→菜单消失，刷新仍生效 ✅（T4/T5）
- [x] 取消勾选/恢复默认→重新显示 ✅（T9）
- [x] 仅 Superuser 可见可保存 ✅（T2/T7 + FormRequest authorize）
- [x] 菜单全隐藏时仍可恢复（恢复入口不受 allowlist 约束）✅（T6）
- [ ] PHPUnit 测试存入库（10 用例），运行待 CI（容器无 dev 依赖）

**备注**：端到端 HTTP 脚本 `storage/app/web1_http_test.sh` 与夹具 `storage/app/web1_setup.php` 幂等可重跑；web1_admin/web1_plain 测试账号留在测试库（密码 `Web1Pass!2026`，仅测试环境）；测试结束已将 allowlist 恢复默认全显。


### Task API-1：申请端点扩展 + 整单审批/拒绝端点 + Capabilities 端点 ✅ 已完成

**完成时间**：2026-11-15
**代码产出**：
- `app/Http/Requests/StoreAccessoryRequest.php`（新增；app.login 门禁 + quantity/notes 校验 + 422/403 覆写）
- `app/Http/Requests/StoreComponentRequest.php`（新增；target_asset_id/quantity/notes 校验 + 422 覆写，不挂 app.login 保持存量兼容）
- `app/Http/Requests/FulfillCheckoutRequestRequest.php`、`app/Http/Requests/RejectCheckoutRequestRequest.php`（新增；reason 必填 1-1000）
- `app/Http/Controllers/Api/RequestDecisionController.php`（新增；API3 fulfill / API4 reject，异常→HTTP 映射）
- `app/Http/Controllers/Api/MobileCapabilitiesController.php`（新增；API8，OR 门准入 + capabilitiesFor 静态方法）
- `app/Http/Controllers/Api/CheckoutRequest.php`（扩展；storeAccessory、storeComponent 接 FormRequest、createRequestFor 支持 qty/notes/target 并在成功响应加 payload{request_id,state}、index 预载 targetAsset）
- `app/Http/Transformers/CheckoutRequestsTransformer.php`（扩展；target_asset 安全子集字段 {id,name,asset_tag,url}）
- `app/Actions/CheckoutRequests/ResolveCheckoutRequestAction.php`（扩展；fulfill 事务后事件派发后回填 checkout_actionlog_id，只链接既有日志不重复记）
- `routes/api.php`（4 条新路由 + ->missing() 404 JSON 信封；snake_case 占位符 {checkout_request} 避开 FormRequest $request 命名冲突）
- `resources/lang/en-US|zh-CN/admin/hardware/message.php`（5 个新语言键）

**测试结果**：
- 远程端到端（Bearer Token + curl，真实中间件栈）：HTTP 46/46 + DB 校验 18/18 = **64/64 全部通过**（两轮：首轮 61/63 定位 2 处测试脚本缺陷后全绿）
- PHPUnit 存入库：`tests/Feature/CheckoutRequests/Api/` 3 个文件（AccessoryComponentRequestApiTest 13 用例、RequestDecisionApiTest 13 用例、MobileCapabilitiesApiTest 6 用例），运行待 CI

**验收标准确认**（QUICK_SPEC API1/2/3/4/8）：
- [x] API1 accessory 申请端点：app.login 门禁 403/401/422/409/404/成功 payload{request_id,state:pending} ✅
- [x] API2 component 端点扩展：target_asset_id 归属校验 403、存量空请求兼容、quantity/notes 透传 ✅
- [x] API3 整单 fulfill：remainingQuantity 整单、fulfilled_quantity + checkout_actionlog_id 回填、双发 409、无权限 403、AssetModel 422、库存不足 409 且保持 pending ✅
- [x] API4 整单 reject：reason 必填 422、canceled_at/resolved_by/resolution_note 落库、Asset requests_counter 同步回减、双拒 409 ✅
- [x] API8 capabilities：superuser 全 true、纯 App 用户 request-only、审核员无 app.login 仍准入、无能力用户 403、未认证 401 ✅
- [x] GET /api/v1/requests 增加 target_asset 安全字段（Component 行输出对象、其余 null）✅
- [x] 新端点错误码符合 QUICK_SPEC 错误码表（FormRequest failedValidation 覆写为真 422，绕开全局 Handler 的 HTTP-200 信封）✅

**过程中发现并修复的缺陷**：
1. `CreateCheckoutRequestAction` 读取 `auth()->id()` 而非 `$user->id` —— CLI 场景须先 `loginUsingId`（与 biz2_test 同模式），属测试脚本问题非代码缺陷。
2. **真实缺陷**：非 Asset 类型整单发放的 `checkout_actionlog_id` 永远为 null —— 事务内结算先于事件日志写入，而 `FulfillCheckoutRequestListener` 只处理 pending 行无法回填。已在 Action 事务后事件派发处补回填（只链接既有日志行，不重复记日志）。
3. 测试脚本自身 2 处缺陷：T9 顺序（重复检查先于目标校验触发 409）、T21b 从不含 request_id 的旧端点响应提取 id（改为 DB 查询）。

**备注**：远程脚本 `storage/app/api1_http_test.sh` + `storage/app/api1_test.php` 幂等可重跑；api1_appuser/api1_admin/api1_plain 测试账号与 API1 前缀测试物料留在测试库（密码 `Api1Pass!2026`，仅测试环境）；技术债务：`store(Asset)` 等旧端点保持 HTTP-200 错误信封（存量兼容，未改动）。


### Task MOB-2b：ZXing 扫码盘点 + 建档草稿审核 App UI ✅ 已完成

**完成时间**：2026-12-08（构建与模拟器端到端）/ 2026-12-09（DB 复验与清理）
**范围**：Android 端盘点 Tab（能力探测 → 扫码/手输 lookup → 资产卡 → 确认盘点）+ 建档草稿（未命中提交 → 列表 → 通过建档/拒绝）。纯客户端，后端与数据库零改动。

**代码产出**：
- `android/app/build.gradle.kts`：minSdk 23→24（zxing core 3.4.x 要求）；versionName 0.1.0→0.3.0；新增 `com.journeyapps:zxing-android-embedded:4.3.0`
- `android/app/src/main/AndroidManifest.xml`：新增 `CAMERA` 权限 + `android.hardware.camera`（非必需）
- `android/app/src/main/res/menu/menu_bottom_nav.xml`：移除 `nav_audit` 的 `android:enabled="false"`，启用盘点 Tab
- `android/app/src/main/java/com/grokability/snipeitmobile/MainActivity.kt`：`when` 增加 `R.id.nav_audit -> InventoryFragment()`
- `android/app/src/main/java/com/grokability/snipeitmobile/api/SnipeItApi.kt`：新增 9 方法 `getCapabilities`/`getAssetByTag`/`getAssetBySerial`/`auditAsset`/`createSubmission`/`listSubmissions`/`reviewSubmission`/`listModels`/`listStatuslabels`
- `android/app/src/main/java/com/grokability/snipeitmobile/ui/InventoryFragment.kt`（新增）：数据模型 + JSON 解析（兜底 bytag 三种形态 + `payload` 解包）+ `InventoryViewModel` + `SubmissionAdapter` + Fragment（ZXing 扫码、相机权限、资产卡确认盘点、草稿表单、审核对话框、登出）
- 新增布局：`fragment_inventory.xml`、`dialog_asset_audit.xml`、`dialog_draft_submit.xml`、`item_pending_submission.xml`

**构建产物（初版，MOB-2b 功能验证用）**：`android/app/build/outputs/apk/debug/app-debug.apk`，6,973,296 bytes，SHA256 `4940D45EEA9B76F89278FD87535FE2D340CE07A283A75E344C7E92D25EBE1A27`，`apksigner` 校验 v2 通过（签名 Android Debug `cf9daadb…`）。`assembleDebug` BUILD SUCCESSFUL。

**构建产物（最终发布版，含登出修复 + versionCode 升级，2026-12-09）**：在用户反馈「App 内退出登录无法清除登录状态」后修复（详见下方缺陷 #7），并将 `versionCode` 1→2（避免真机上旧 0.1.0 同 versionCode 覆盖安装被拒）。`app-debug.apk` 6,898,665 bytes，versionCode=2 / versionName=0.3.0，SHA256 `A831EEF474E106FD05717DADC0BBC48D079B3F587BC4A937DE79D5EF427A111D`，`apksigner` v2 通过（签名 Android Debug `cf9daadb…`）。`:app:clean :app:assembleDebug` BUILD SUCCESSFUL。**已同步至网页下载链接**（见下「APK 双通道同步」）。

**验证环境**：Android 14（API 34）x86_64 模拟器 + AEHD；HTTPS `https://192.168.109.128:8443`（Apache 反代 → `snipeit-app:80`），仅信任测试 CA（debug-overrides），任何构建未关闭证书校验。后端 NAS fnOS Docker（`snipeit-app` + `snipeit-db` MariaDB 11.4.13）。App 端仅以 `uiautomator dump`/`screencap` 观测，不读取 token 等凭据存储。

**模拟器端到端 + DB 真实写库验证**（受控测试数据，已清理，见下）：

| # | 场景 | App 表现 | DB 复验 | 结果 |
| :--- | :--- | :--- | :--- | :--- |
| 1 | 无 `assets.audit` 用户进盘点 Tab | 显示「当前账号无盘点权限」，扫码/手输控件禁用 | — | ✅ |
| 2 | 授权 admin（`assets.audit`+`assets.create`）后能力探测 | 显示可盘点态文案，草稿列表渲染（原 2 条历史 MISS 草稿） | `capabilitiesFor(admin)` audit=1 create=1 | ✅ |
| 3 | 手输命中 `BIZ1-TAG-1` | 资产卡：名称/标签/状态「Ready to Deploy」/使用人「Tester BIZ1」/上次盘点「—」解析正确 | — | ✅ |
| 4 | 确认盘点 | 对话框关闭，Toast 回执 | `assets.last_audit_date=2026-12-08 21:51:06`（id=10）真实写入 | ✅ |
| 5 | 手输未命中 `MOB2B-TEST-001` | 弹「未找到匹配资产」确认框 → 建档表单（model「API1测试型号」/status「Pending」下拉正确填充） | `asset_creation_submissions` 新增 id=83 status=pending | ✅ |
| 6 | 提交草稿后列表即时刷新 | 列表出现 `MOB2B-TEST-001`（修复了成功后漏刷新缺陷） | — | ✅ |
| 7 | 草稿 #83 → 通过建档 | 从待审列表移除 | 新建资产 id=116 tag=`MOB2B-TEST-001` model_id=2；submission status=approved created_asset_id=116 | ✅ |
| 8 | 草稿 #84（`MOB2B-TEST-002`）→ 拒绝 | 理由框「拒绝理由（必填）」，未填则拒绝；填理由后从列表移除 | submission status=rejected review_note=`MOB2B-test-reject-reason` | ✅ |

**本轮发现并修复的代码缺陷**（均在构建/验证阶段暴露，未流入发布）：
1. `token` getter 自引用 `get() = token ?: ""` → StackOverflow 崩溃（进入盘点页即崩）。改为 `session.accessToken() ?: ""`。
2. 误用 `ApiResult.code` —— 项目统一字段是 `.httpCode`（无 `.code` 属性），导致级联 `Char.code` 误报。全文件改回 `.httpCode`。
3. `LoginActivity` 错误 import 到不存在的包（与 Fragment 同包，应删除 import）。
4. **核心解析缺陷**：`formatStandardApiResponse` 把数据包在 `payload` 键下，`parseCapabilities`/`parseSubmissions`/`parseOptions` 只读顶层 → 能力探测永远 `audit=false`（即使服务端授权）、草稿/下拉永远空。三处统一 `json.optJSONObject("payload") ?: json` 解包。`bytag` 的 `extractFirstAsset` 已在设计期覆盖 `payload` 形态，无需改。
5. `submitDraft` 成功后未调 `loadSubmissions` 刷新列表（approve/reject 都有，唯独 submit 漏）。已补刷新。
6. 无权限时盘点卡片被设为 `GONE`，而「无盘点权限」提示在卡片内 → 空白页。改为卡片始终可见 + 按状态切换提示文案，无权限时禁用扫描控件；能力探测失败（网络/401/403）也给出对应文案，不再空白。
7. **登出无法清除登录状态（用户反馈，2026-12-09 修复）**：`ProfileFragment.logout()` / `InventoryFragment.logout()` 把本地 token 清除放在网络撤销请求之后，且 `AuthStateStorage.clear()` 用 `apply()`（异步写盘）。当 HTTPS 到内网慢/不通时网络请求卡住，`clear` 不执行；即使执行，`apply()` 异步落盘在 `finishAffinity()` 进程退出时可能丢失 → 下次启动 token 仍在、自动登录。改为：本地登出优先（`clear` 前置 + 改 `commit()` 同步落盘，立即生效、不依赖网络），服务端撤销 token 改后台异步尽力而为（失败不影响本地登出）。只删 `auth_state_json_*` 一个 key，保留服务器地址/Client ID 配置（解决用户「Clear storage 会连配置一起清掉」的痛点）。模拟器冷启动验证：点退出 → 立即回登录页；冷启动不再自动登录、`isAuthorized()==false` 正常。**说明**：用户观察到的「点登录未跳浏览器、直接登录成功」是 OAuth 标准 SSO 行为——系统浏览器（Custom Tab）仍持有 Snipe-IT 的有效 session cookie，`/oauth/authorize` 跳过登录表单直接回跳 App；这是预期行为，非缺陷，已向用户解释（保持现状，未加 `prompt=login`）。

**APK 双通道同步（2026-12-09 完成）**：最终发布版（versionCode=2 / 0.3.0，SHA256 `A831EEF4…111D`）已由用户在本地终端用交互密码 `scp` 推到 NAS `/tmp`，再 `docker cp` 覆盖容器内 `snipeit-app:/var/www/html/apk/snipeit-android-internal.apk` 与 `snipeit-android-external.apk`（`ApkController` 从 `base_path('apk/')` 读取，路由 `/apk/internal`、`/apk/external` 公开下载）。三路 SHA256 一致（本地构建 / NAS 临时 / 容器内两路）。Agent 用 Python + CA（`CERT_REQUIRED`+`check_hostname`，不忽略证书）复验：`/apk/internal`、`/apk/external` 均 HTTP 200、6,898,665 bytes、SHA256 `A831EEF474E106FD05717DADC0BBC48D079B3F587BC4A937DE79D5EF427A111D`、`Content-Type: application/vnd.android.package-archive`；aapt 解析两路均 versionCode=2 / versionName=0.3.0。同步前网页登录页下载链接服务的是旧 0.1.0 包（SHA256 `221764C9…A244`，无 MOB-2b 功能），现已更新为 0.3.0。

**物理真机验证（2026-12-09，Redmi 22101320C / Android 14）**：

前置网络障碍与解决（不改虚拟机网络模式）：NAS 运行在虚拟机 NAT 网段 `192.168.109.0/24`，仅宿主机可达；手机在 WiFi `192.168.31.0/24`，无到 `109` 网段路由，原生 ping 不通。且 NAS 证书（`CN=192.168.109.128`，签发者 `SnipeIT Android Test CA`）SAN 仅含 `IP:192.168.109.128` 与 `DNS:snipeit-android.test`，App 的 `network_security_config.xml` 仅在 `debug-overrides` 信任用户 CA、**不关闭 hostname 校验**，故不能简单改用宿主机 IP。采用 **gnirehtet v2.5.1 反向网络共享**（USB + adb，免 root）：手机经 USB 借用宿主机网络访问 NAS。手机端 CA 已由用户手工安装。验证：手机 `curl https://192.168.109.128:8443/` 返回 `HTTP=302`，`tun0` 建立（10.0.0.2），relay 正常转发。App 经 `adb install -r` 安装 versionCode=2 / 0.3.0。

| # | 真机场景 | 结果 | DB / 证据 |
|---|---|---|---|
| 1 | OAuth 浏览器登录（PKCE） | ✅ 正常 | 复用已有 session，按预期回跳 |
| 2 | **真机相机权限 + ZXing 扫码** | ✅ 扫码成功 | 补上了模拟器无法覆盖的真机相机分支 |
| 3 | 扫码未命中 → 提示「未找到匹配资产」 | ✅ 预期行为 | 随后弹「提交草稿」对话框 |
| 4 | 手输标签 `BIZ1-TAG-1` → 资产卡 → 确认盘点 | ✅ 正常 | `last_audit_date=2026-12-09 02:32:08`（真实写入） |
| 5 | 扫码不存在标签 → 提交草稿 → 列表新增待审 | ✅ 正常 | submission id=85 `scan_value=9787302644347` `status=pending` `created=2026-12-09 02:38:29`；`PENDING` 18→19 |
| 6 | 「我的」→ 退出登录 | ✅ 立即回登录页 | 登出修复（缺陷 #7）真机生效 |
| 7 | 杀进程冷启动 | ✅ 停在登录页，不自动登录 | `isAuthorized()==false` 正常，核心修复真机确认 |

**受控测试数据清理**（用户确认「全部清理」，2026-12-09 已在 NAS 执行并核对）：
- 硬删资产 id=116（`MOB2B-TEST-001`）、草稿 id=83/84；`PENDING` 18→18 不变（两条本已处理）；`ASSET_REMAIN=0`。
- 撤除 admin（user=1）对测试组 `app盘点测试`（id=19，定义保留，便于复测重 attach）的归属。
- **保留** `BIZ1-TAG-1` 的 `last_audit_date=2026-12-08 21:51:06`——这是真实盘点操作的合法审计痕迹，回滚反而异常。
- 真机复测（2026-12-09）：`BIZ1-TAG-1` 再次盘点写入 `last_audit_date=2026-12-09 02:32:08`（合法痕迹保留）；真机测试草稿 id=85 已软删，`PENDING` 19→18 恢复原状。
- 已知残留：资产 116 forceDelete 后其 polymorphic `action_logs` 孤儿行（无外键，不影响功能），未扩大删除面清理。

**未验证 / 边界（如实记录，不冒充完成）**：
- ~~相机权限被拒后的手输回退~~：真机已完成扫码（相机权限分支通过）；但「**拒绝**相机权限后回退手输」这一负向分支仍未经真机实测（手输路径已全程验证为功能等价）。
- 401/409/422 各错误分支：代码路径存在且与后端契约对齐，但本轮未逐一触发（403 经能力探测无权限态间接覆盖）。
- ~~APK 双通道同步~~：已完成（见上「APK 双通道同步」），不再是未验证项。
- ~~物理真机基础走查~~：已完成（见上「物理真机验证」7 项）。
- 正式发布签名、公网可达性仍不在本轮范围（当前为 debug 签名包，真机已验证可装可用）。
- 真机测试产生的草稿 id=85（`9787302644347`）已于 2026-12-09 软删清理，`PENDING` 19→18 恢复原状；`BIZ1-TAG-1` 的 `last_audit_date` 作为真实盘点痕迹保留。

## 阶段质量门控

- [x] DB-0 环境和真实数据库检查通过（MariaDB 11.4.13，空库无冲突）。
- [x] DB-1 全表唯一索引迁移在部署库执行成功并经 SQL 实测唯一约束生效。
- [x] 按 Database → DAO → Business → Presentation 顺序完成任务（Database Layer：DB-0 至 DB-3 全部完成并通过实测）。
- [x] DAO-1 Model 扩展 + 新增 AssetCreationSubmission Model 已实现，遵循 `.ai/rules`（无 Repository/DTO，新 Model 配 factory）。
- [x] DAO-2 NavigationVisibility 统一读取导航 key allowlist 与 Group 能力映射，已实现并通过容器 php -l。
- [x] BIZ-0 认证方案经部署容器只读探测并冻结（guard/Passport/oauth clients/登录开关/2FA/APP_URL），无敏感值泄漏。
- [x] BIZ-1 申请动作扩展完成，远程端到端实测 5/5 通过。
- [x] BIZ-2 申请 ID 整单发放/拒绝事务完成，远程端到端实测 9/9 通过（锁/并发防双发/整单回滚/拒绝留痕）。
- [x] BIZ-3 盘点字段分权、草稿提交/审核建档、审前再查重完成，远程端到端实测 16/16 通过（提交/审核分权、双道查重、防双审、拒绝留痕、重复记日志缺陷已修复）。
- [x] BIZ-4 纯 App 用户业务 Web 禁入及 OAuth 豁免完成，远程实测两轮 14/14 通过（有效权限判据、豁免路径完整、存量管理员/第三方 Token 零误伤）；**Business Layer 全部收官**。
- [x] WEB-1 Admin Settings 导航卡片、导航设置页、菜单显示规则接入完成，远程端到端 HTTP 实测两轮 22/22 通过（真实登录 session/CSRF/302/403、恢复入口、UI 隐藏不改权限）；Presentation Layer 首任务完成。
- [x] API-1 申请端点扩展（accessory 新端点 + component 扩展）、按请求 ID 整单审批/拒绝端点、Capabilities 端点完成，远程端到端 HTTP+DB 实测两轮 64/64 通过（真实 Bearer 中间件栈、全部错误码语义、actionlog 回填缺陷已修复）。
- [x] MOB-1 Android 工程基础已落地（profile/token 隔离、Ping、四类申请、审批与列表）；Gradle Wrapper/JDK17 与 `assembleDebug` 构建验证已通过，APK v1/v2 签名有效。
- [x] MOB-1 模拟器安装、OAuth PKCE 首次登录（普通用户+管理员）、四类申请、审批发放/拒绝、列表解析与 Token 撤销已完成设备端验收。
- [x] MOB-2b 扫码盘点 + 建档草稿审核 UI 完成：ZXing 扫码/手输 lookup、资产卡确认盘点（DB 实测写入 `last_audit_date`）、未命中提交草稿、草稿列表通过建档/拒绝（DB 实测建资产 + 拒绝留痕）；minSdk 升至 24、版本 0.3.0，`assembleDebug` 通过，APK v2 签名有效。修复 7 处构建/运行期缺陷（含 `payload` 未解包导致能力探测恒 false 的核心缺陷、登出无法清除登录态）。测试数据已清理；最终版（versionCode=2）APK 双通道同步至网页下载链接并经 CA 下载复验通过。
- [x] MOB-2b **物理真机验证**（Redmi Android 14，gnirehtet 反向网络共享绕过网段隔离）：OAuth 登录、真机相机扫码、手输命中盘点（`last_audit_date=2026-12-09 02:32:08`）、未命中提交草稿（id=85 `9787302644347`、pending、`PENDING` 18→19）、登出立即回登录页、冷启动不自动登录——7 项全部通过。
- [x] 每项先写测试，再实现与验证（DB-1/DB-3/DAO-1/DAO-2 测试已入库）。
- [x] 单元/集成测试全部通过（隔离数据库 `OK (135 tests, 400 assertions)`；远程 HTTP 46/46 + DB 18/18）。
- [x] 核心功能和 Android 交互手动验证（模拟器真实 UI 操作与 DB/Actionlog 核对）。
- [x] 文档同步，无密钥泄漏、无遗留阻塞（额外申请 111 已于 2026-12-09 软删清理）。

当前阶段结论：**Database/DAO/Business 全部完成并在 NAS 测试环境端到端复验；Presentation Layer 的 WEB-1、API-1、API-2 与 MOB-1、MOB-2b 均已完成并通过验收。MOB-1 在 Android 14 模拟器上完成 OAuth PKCE（普通用户+管理员）、四类申请、审批发放/拒绝、列表解析、Token 撤销与 profile 隔离验证；MOB-2b 完成扫码盘点与建档草稿审核 UI，模拟器端到端 + DB 真实写库验证通过（盘点写 `last_audit_date`、草稿通过建资产、拒绝留痕），并已在 Redmi Android 14 真机完成 7 项验证（真机扫码、命中盘点、未命中提交草稿、登出与冷启动不自动登录），测试数据已清理。最终 Debug APK versionCode=2 / 0.3.0（SHA256 `A831EEF4…111D`）构建与 v2 签名校验通过，已同步至网页登录页 `/apk/internal`、`/apk/external` 下载链接（CA 下载复验 200/大小/哈希/MIME 一致）。正式发布签名与公网可达性不在本轮范围（当前为 debug 签名包，真机已验证可装可用）。**

# 快速规格说明 - 访客扫码申请（Guest QR Form）

> 状态：**已实现并部署**（截至 2026-12-12）；资产申请、资产退还、耗材申请三条扫码链路均已上线；管理页已支持二维码打印与作废记录删除
> 关联文档：[资产领用与退还表单/QUICK_SPEC.md](../资产领用与退还表单/QUICK_SPEC.md)、[技术文档/08-落地进度与迭代衔接.md](../技术文档/08-落地进度与迭代衔接.md)

## 一、需求概述

员工无需安装 App、无需登录账号，用手机扫描张贴的二维码即可打开移动端 H5 表单，提交**资产领用申请**与**资产退还申请**；管理员在 Web 后台生成/作废二维码，并可按模块开关访客通道。提交后的单据进入现有审批流程（与 App、Web 完全一致）。

## 二、决策记录（已与需求方确认）

| # | 议题 | 结论 |
| :--- | :--- | :--- |
| 1 | 身份验证 | 令牌免登录（方案 A）：URL 带 HMAC 签名令牌，服务端验签后以 guest 身份执行 |
| 2 | 是否需 guest 用户 | 需要。`user_id` 为 NOT NULL 且权限体系依赖 users 表 |
| 3 | 页面实现 | Blade 重做移动端 H5（不改 App） |
| 4 | 签名时机 | 沿用 App 流程：提交 → 管理员分配 → 页面出现签名区当场签 |
| 5 | 状态刷新 | 页面内置「刷新」按钮，原地刷新状态，无需重新扫码 |
| 6 | 工号匹配 | 允许未匹配提交；审批通过后自动建用户 |
| 7 | 建号规则 | `username=工号`（重复加 `-2/-3`），`email=工号@{配置域}`（默认 `arf.local`），随机 32 位密码，普通用户权限，`company_id` 取申请单公司 |
| 8 | 表单凭证 | 提交时生成 `form_token` 存库并返回前端，**不过期直至单据终审** |
| 9 | 防代签 | 不做校验（谁打开谁签，管理员事后核对） |
| 10 | 提交反馈 | 显示单号 + 进度查询页（凭本地 `form_token`；另支持「单号 + 工号」双因子查询） |
| 11 | 二维码库 | 允许引入 `qrcodejs`（MIT，打包进本地资源，不依赖外网） |
| 12 | 通道开关 | 中间件拦截（非注销路由）：关闭只拦**新提交**，在途单据刷新/签字保持可用；关闭时禁止生成新码 |
| 13 | 管理模块权限 | 「访客申请权限管理」对**管理员及以上**可见与保存 |
| 14 | 本期二维码范围 | 只做资产**申请**与**退还**两种真实可用的码；配件/耗材/组件仅开关占位，二维码区标注「表单未上线」 |
| 15 | 部署环境 | 内网先行验证；公网域名 + 有效 HTTPS 证书作为后续增强 |

## 三、架构设计

```
管理员 → 管理员设置 → 访客申请权限管理
            ├─ 通道开关（资产/配件/耗材/组件）
            └─ 二维码批次（生成/查看/下载/作废）
                        ↓ 打印张贴
员工扫码 → /m/request-form?k=<token> 或 /m/return-form?k=<token>
            ↓ EnsureGuestFormToken 中间件（验签 + 过期 + 类型匹配 + 通道开关）
H5 表单（申请人信息 + 放大镜查询 + 设备类型/资产选择 + canvas 签名）
            ↓ POST 提交（复用现有 Action 与校验规则）
asset_request_forms / asset_return_forms（source=qr, token_batch, client_ip, form_token）
            ↓
现有审批中心 / App 审批 → 分配 → 签字 → 终审签出/回收
```

### 3.1 令牌与凭证

- **二维码令牌**：`base64url(payload).hmac_sha256(payload, APP_KEY)`，payload=`{type, batch, exp}`；中间件校验签名、`exp`、`type` 与目标页面匹配、通道开关状态
- **表单凭证 `form_token`**：提交时生成 32 字节随机串存库，返回前端（`localStorage`），用于：
  - `GET /m/form/{id}?t=<form_token>`：查询状态/详情
  - `POST /m/form/{id}/sign?t=<form_token>`：签字
  - 单据终审（approved/rejected）后失效

### 3.2 通道开关

- 存储：`settings` 新增 4 列 `guest_asset_form_enabled`、`guest_accessory_form_enabled`、`guest_consumable_form_enabled`、`guest_component_form_enabled`
- 行为：关闭 → 表单页显示「该通道已关闭，请联系管理员」；提交接口 403；在途单据刷新/签字不受影响；管理页禁止新建该类型二维码

## 四、数据模型（待建）

### 4.1 新增表 `guest_form_tokens`

| 字段 | 类型 | 说明 |
| :--- | :--- | :--- |
| id | BIGINT | 主键 |
| batch_name | VARCHAR(100) | 批次名（如「一楼前台」） |
| form_type | VARCHAR(32) | `asset_request` / `asset_return` /（预留配件/耗材/组件） |
| token | VARCHAR(255) | 签名令牌（唯一） |
| expires_at | DATETIME NULL | 过期时间 |
| revoked_at | DATETIME NULL | 作废时间 |
| created_by | INT | 创建人 |
| created_at / updated_at | DATETIME | |

### 4.2 既有表扩展

| 表 | 新增列 |
| :--- | :--- |
| `asset_request_forms` | `source`(app/web/qr)、`token_batch`、`client_ip`、`form_token`、`created_by`、`match_status`(matched/unmatched) |
| `asset_return_forms` | `source`、`token_batch`、`client_ip`、`form_token` |
| `settings` | 4 个通道开关列 |

## 五、接口设计（`/m/*`，令牌或凭证校验，不走 Snipe-IT 登录）

| ID | 方法 | 路径 | 功能 |
| :--- | :--- | :--- | :--- |
| M1 | GET | `/m/request-form?k=<token>` | 申请表单页 |
| M2 | GET | `/m/return-form?k=<token>` | 退还表单页 |
| M3 | POST | `/m/request-form` | 提交申请单 |
| M4 | POST | `/m/return-form` | 提交退还单 |
| M5 | GET | `/m/form/{id}?t=<form_token>` | 进度查询 |
| M6 | POST | `/m/form/{id}/sign?t=<form_token>` | 签字 |
| M7 | GET | `/m/lookup-user?keyword=` | 姓名/工号查询（复用现有逻辑） |
| M8 | GET | `/m/user-assets?user_id=` | 该员工已领用资产（退还用） |
| M9 | GET | `/m/form-options` | 设备类型与型号 |

后端实现要求：**复用** `SubmitAssetRequestFormAction`、`SubmitAssetReturnFormAction`、`SignAssetRequestFormAction` 与现有 FormRequest 校验，禁止另写一套业务逻辑。

## 六、页面（Web）

| 页面 | 路由 | 内容 |
| :--- | :--- | :--- |
| 访客申请权限管理 | `admin/guest-forms` | 4 个通道开关 + 二维码批次列表（类型/批次名/有效期/状态/创建人）+ 新建/下载/作废 |

H5 页面：`resources/views/guest/`（`layout.blade.php`、`request-form.blade.php`、`return-form.blade.php`、`status.blade.php`），移动端优先、`noindex`、canvas 手写签名导出 PNG base64。

## 七、安全边界

1. guest 账号：随机密码、禁止交互登录、**不授予任何业务权限**（表单走令牌控制器）
2. 限流：按 IP 每分钟 10 次；按令牌每小时 30 单
3. 令牌类型与页面强绑定；批次可随时作废
4. 服务端全量校验（必填、手机号 11 位、签名 ≤200KB）
5. 提交记录留痕 `client_ip`、`token_batch`、`source`
6. 生产环境关闭 `APP_DEBUG`

## 八、微信 / 内网可行性

| 场景 | 结论 |
| :--- | :--- |
| 手机连内网 Wi-Fi 扫 `http://192.168.109.128/...` | 可打开，微信提示「非官方网页」，功能正常 |
| 手机用移动网络 | 打不开，需公网域名 |
| 公网化 | 需域名 + 受信任 HTTPS 证书（Let's Encrypt / Cloudflare Tunnel） |
| 微信 JS-SDK 高级能力 | 不需要 |

## 九、任务清单

| ID | 任务 | 依赖 |
| :--- | :--- | :--- |
| G-1 | 迁移：既有表加 `source/token_batch/client_ip/form_token/match_status`、新建 `guest_form_tokens`、`settings` 4 开关 | - |
| G-2 | `arf:make-guest` 命令（随机密码、禁用登录） | G-1 |
| G-3 | 令牌生成/校验中间件（含通道开关、类型匹配） | G-1 |
| G-4 | `/m/` 只读接口（M7/M8/M9） | G-3 |
| G-5 | H5 申请表单（含签名、刷新、进度查询） | G-4 |
| G-6 | H5 退还表单（先查员工再选其已领用资产） | G-4 |
| G-7 | 提交接口 M3/M4（复用 Action + 未匹配标记） | G-5/G-6 |
| G-8 | 审批通过时自动建用户（扩展 `ApproveAssetRequestFormAction`） | G-7 |
| G-9 | 管理页 `admin/guest-forms`（开关 + 二维码批次） | G-1 |
| G-10 | 审批列表「扫码」标识与来源筛选 | G-7 |
| G-11 | 内网扫码端到端验收 | 全部 |

## 十、验收标准

- [ ] 扫码打开表单页，未登录即可填写并提交，数据落库且 `source=qr`
- [ ] 工号不存在时允许提交，单据标「未匹配」；审批通过后自动建用户并按规则填字段
- [ ] 提交后显示单号，刷新按钮能原地看到状态推进
- [ ] 管理员分配后页面出现签名区，签字成功且审批详情可见签名图
- [ ] 通道关闭后新提交被拦，在途单据仍可刷新/签字
- [ ] 二维码可下载/作废，作废后链接失效
- [ ] 管理页仅管理员及以上可访问

## 十一、遗留与后续

- 公网域名 + HTTPS 证书（微信无提示扫码）
- 配件/耗材/组件表单与二维码（字段不同，需单独设计）
- 可选增强：签字前短信/邮件验证码、防代签

## 十二、实现对齐 as-built（2026-12-09 ~ 12-10）

### 12.1 已落地的结构与文件

| 层 | 落点 |
| :--- | :--- |
| 迁移 | `2026_12_09_000008_create_guest_form_tokens_table`、`..._000009_add_qr_columns_to_asset_request_forms_table`、`..._000010_add_qr_columns_to_asset_return_forms_table`、`..._000011_add_guest_switches_to_settings_table` |
| 模型 | `app/Models/GuestFormToken.php`（`issue()` / `resolve()`，令牌 `base64url(payload).hmac_sha256`） |
| 命令 | `php artisan arf:make-guest`（随机密码、`activated=0`） |
| 中间件 | `App\Http\Middleware\EnsureGuestFormToken`（签名 → 类型匹配 → 通道开关），别名 `guest.form` |
| 控制器 | `App\Http\Controllers\Guest\GuestFormController` |
| 视图 | `resources/views/guest/{layout,request-form,return-form,closed}.blade.php` |
| 管理页 | `App\Http\Controllers\Admin\GuestFormSettingsController` + `resources/views/settings/guest-forms.blade.php`（路由 `admin/guest-forms`，`authorize:admin`） |
| 配置 | `config/arf.php`（`guest_email_domain`、`qr_ttl_days`） |

### 12.2 路由清单（`/m` 前缀，`throttle:30,1` + `guest.form:类型`）

| 方法 | URI | 用途 |
| :--- | :--- | :--- |
| GET | `/m/request-form?k=` | 资产申请 H5 |
| POST | `/m/request-form?k=` | 提交申请单 |
| GET | `/m/return-form?k=` | 资产退还 H5 |
| POST | `/m/return-form?k=` | 提交退还单 |
| GET | `/m/form-options?k=` | 设备类型 / 型号 |
| GET | `/m/lookup-user?k=&keyword=` | 姓名 / 工号查员工 |
| GET | `/m/user-assets?k=&user_id=` | 员工名下已领用资产 |
| GET | `/m/find-record?k=&employee_number=&form_no=` | 工号（可选单号）找回单据 |
| GET | `/m/request-form/{id}/status?t=` | 申请单进度 |
| POST | `/m/request-form/{id}/sign?t=` | 分配后补签字 |
| GET | `/m/return-form/{id}/status?t=` | 退还单进度 |

### 12.3 与初版设计的差异（实现即约定）

1. **二维码生成不引入前端库**：直接用项目已有的 `bacon/bacon-qr-code` 由服务端输出 SVG。
2. **二维码管理入口**由原计划的「审批 → 资产页顶部」移至 **管理员设置 →「访客申请权限管理」**（用户后续指定）。
3. **查询支持两种**：`单号 + 工号` 定位单条；**只填工号**列出该工号最近 20 条单据（10 申请 + 10 退还）。
4. **H5 改为多单据列表**：`localStorage` 键 `arf_guest_forms`（按类型 + 单号去重，上限 30），页面常驻「我的申请单 / 我的退还单」与找回区；「再填一张」不清空历史。
5. **进度接口同时返回申请人信息**，用于找回场景回填部门/姓名/工号/手机/办公地点。
6. **建号兼容**：`users` 表无 `company_id` 列，公司归属写 `company_user` 关联表；`first_name` 必填，故中文姓名整名写入 `first_name`。
7. **申请人读取**跳过 FMCS 作用域（`withoutGlobalScope(CompanyableScope::class)`），否则扫码用户会被过滤成空。

### 12.4 已知取舍

- 仅凭工号即可列出并打开单据（可在分配环节后签字），按「便利优先」实现；如需收紧可加工号 + 手机号后四位校验。
- 历史单据若存在旧版单条键 `arf_guest_form`，不会自动迁移，需用「工号」找回一次。

### 12.5 实现约束（踩坑结论，后续改动不得回退）

| 约束 | 原因 |
| :--- | :--- |
| 中间件签名用 `string ...$expectedTypes` | Laravel 按逗号拆分 `guest.form:a,b` 为多个实参，单参数只认第一个，导致退还页 403 |
| `GuestFormController` 必须 import `App\Enums\AssetReturnFormState` | 否则按命名空间解析为 `...\Guest\AssetReturnFormState`，提交 500 |
| 建号不写 `users.company_id` | 该表无此列；公司归属写 `company_user` 关联表 |
| 中文姓名写 `first_name`（`last_name` 留空） | `User::$rules` 中 `first_name` required，`save()` 校验失败是静默返回 false |
| 读申请人/员工必须 `withoutGlobalScope(CompanyableScope::class)` | 无登录态下 FMCS 作用域会把记录过滤成空 |
| H5 本地存储用 `arf_guest_forms` 多条目列表 | 单条键会被第二张单覆盖，且无法回看历史单据 |

## 十三、管理页完善（2026-12-12）

> 基于用户在「管理员设置 → 访客申请权限管理」的实际使用反馈，对管理页做了如下完善，均已部署到 NAS 并经用户验证。

### 13.1 页面布局修复

- 「状态」列宽从 140px 放宽到 230px、「通道」列 160→180px，避免列被挤压导致单选圆圈与文字重叠。
- 两个单选（启用 / 关闭）用 flex 容器包裹、`gap` + `white-space: nowrap`，保证圆圈与文字间距稳定。样式加在页面内 `.guest-switch-*` 局部作用域，不影响全站按钮与单选。

### 13.2 移除失效的「保存开关」按钮

- 切换「启用 / 关闭」后表单已即时 `submit()` 到 `settings.guest_forms.save`，原「保存开关」按钮无实际作用且易造成「需要点保存」的误解，已移除。
- 底部提示改为「切换启用 / 关闭后即时保存，无需额外操作」。

### 13.3 新增二维码打印

- 批次列表中**有效**二维码行新增「打印」按钮，新标签页打开打印页（`GET admin/guest-forms/tokens/{id}/print`，路由 `settings.guest_forms.print`），加载后自动唤起浏览器本地打印对话框（`window.print()`）。
- 打印页内容：二维码类型名（如「耗材申请」）作为**上方大标题**（26px 加粗）、二维码（320×320 SVG）、批次名（非空才显示，14px）。
- **不显示二维码下发的 URL**；批次名为空时不打印「未命名」占位。
- `@media print` 隐藏「打印/关闭」按钮，只输出二维码卡片。
- 实现：`GuestFormSettingsController::print()` + 私有 `renderSvg()`（与 `qr()` 共用 SVG 生成）；视图 `settings/guest-form-print.blade.php`。

### 13.4 新增作废二维码记录删除

- 已**作废**的记录行，操作列由「作废」变为「删除」按钮，带二次确认。
- 路由 `DELETE admin/guest-forms/tokens/{id}`（`settings.guest_forms.destroy`）；控制器 `destroy()` 守卫：**非作废记录调用删除会被拒绝**并显示错误提示，防止误删有效/过期记录。
- **对历史数据无影响**：表单表的 `token_batch` 是无外键的快照整数，在途单据刷新/签字凭提交时独立生成的 `form_token`；删除作废记录不会破坏已提交表单数据，也不影响库存扣减/资产签出等业务回写。唯一损失是无法再反查某张历史表单的来源批次。
- 视图同步补了 `session('error')` 错误提示条。



# App 横屏独立签名页 — 规格说明

## 1. 需求概述

App 端（资产申请 / 耗材申请 / 资产退还）的电子签名目前内嵌在表单底部一个 180~200dp 高的竖屏小框中，空间局促、难以书写，体验与已优化的访客表单（点击触发 → 全屏画板）不一致。

需开发一个**点击触发、独立全屏、自动横屏**的签名页面，替换三处内嵌签名区，保持 App 端体验统一。

## 2. 范围

| 场景 | 文件 | 说明 |
|---|---|---|
| 资产申请签字 | AssetRequestFormActivity（signMode） | 流程到达 assigned 后签字 |
| 耗材申请签字 | ConsumableRequestFormActivity（signMode） | 同上 |
| 资产退还签字 | AssetReturnFormActivity | 签名作为表单必填字段，随提交一起发送 |

交互约定（已与用户确认）：
- 三处统一改造。
- 横屏签名页点「保存」后**返回预览，由用户在原页面手动点提交**（不自动提交）。

## 3. 技术方案

### 3.1 新建 SignatureActivity（横屏全屏签名页）

- 全屏沉浸式（隐藏状态栏 / 导航栏），最大化画板空间。
- Manifest 声明 `android:screenOrientation="sensorLandscape"`，进入即锁定横屏（原生支持，坐标无需换算，优于微信端 CSS 旋转方案）。
- 布局：顶部提示 → 中部 SignatureView（`layout_weight=1` 占满）→ 底部按钮栏（清除 / 取消 / 保存）。
- 复用现有 `SignatureView` 及其导出压缩逻辑（最长边 ≤600px，PNG/WebP，≤200KB，base64 返回）。
- 结果回传：`setResult(RESULT_OK, Intent().putExtra(EXTRA_SIGNATURE, base64))`；取消返回 `RESULT_CANCELED`。

### 3.2 调用方改造（三处一致）

- 原内嵌 `<SignatureView>` 从布局移除，签名区 `FrameLayout` 改造成**可点击触发框**（虚线/白底 + 水波纹）：
  - 未签：显示占位文字「点击此处全屏手写签名」。
  - 已签：显示 `signaturePreview` 预览图。
- 点击触发框 → `registerForActivityResult` 启动 `SignatureActivity` → 回调拿到 base64 → 存变量 + 显示预览 + 启用提交按钮。
- 资产/耗材（signMode）：签完显示「提交签字」按钮，点击才调 sign API。
- 退还：签完存 `newSignature`，点「提交退还申请」时 `newSignature ?: editingSignature` 随单提交；保留「清除签名」按钮可重置。

## 4. 文件清单

新增：
- `android/.../ui/SignatureActivity.kt`
- `android/.../res/layout/activity_signature.xml`

修改：
- `android/app/src/main/AndroidManifest.xml`（注册 Activity）
- `activity_asset_request_form.xml` / `AssetRequestFormActivity.kt`
- `activity_consumable_request_form.xml` / `ConsumableRequestFormActivity.kt`
- `activity_asset_return_form.xml` / `AssetReturnFormActivity.kt`

## 5. 验收标准

1. 三处签名区点击后均打开横屏全屏签名页，画板可正常书写。
2. 横屏签名页「清除」清空画板、「取消」不返回签名、「保存」返回 base64 并在原页面显示预览。
3. 资产/耗材：签完点「提交签字」成功提交签字；未签时提示。
4. 退还：签完点「提交退还申请」携带签名成功提交；未签时拦截提示。
5. `gradlew assembleDebug` 编译通过无错误。

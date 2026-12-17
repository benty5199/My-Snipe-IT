# App 移除快速申请通道 + 表单入口纵向重排 — 规格说明

## 1. 需求概述

App「申请」页当前存在两套申请入口：
1. **快速申请通道**：按 资产/配件/耗材/组件 分类展示「可申请资源列表」，点条目直接弹出提交对话框申请（绕过表单审批流程）。
2. **表单流程入口**：资产申请、资产退还、耗材申请（走 申请-审批-签字-发放 完整流程），以及耗材入库（开发中占位）。

用户要求：
1. **取消快速申请通道**及相关页面功能，只保留走表单流程的入口。
2. **重排表单入口按钮**：从「顶部横向并排吸顶」改为「页面内纵向堆叠」（每个按钮独占一行铺满宽度，可随页面滚动）。保留顶部 4 个分类标签；配件/组件无对应表单，显示空状态。

## 2. 范围与确认结论（已与用户对齐）

| 项 | 处置 |
|---|---|
| 可申请资源列表（`requestsList`） | **移除** |
| 点条目直接提交对话框（`showSubmitDialog`） | **移除** |
| `RequestsViewModel.load/submit/parseItems`、`RequestableAdapter`、`RequestableItem`、`RequestsUiState`、`SubmitOutcome` | **移除**（仅服务于快速申请） |
| 顶部 4 分类标签 TabLayout（资产/配件/耗材/组件） | **保留** |
| 资产申请 / 资产退还 / 耗材申请 / 耗材入库 按钮 | **保留**，布局改为纵向堆叠 |
| 配件 / 组件 分类页 | 无对应表单，显示「暂无表单申请入口」空状态 |

> 说明：App 目前仅有 资产申请、耗材申请、资产退还 三个表单 Activity；耗材入库为「开发中」占位 Toast，按用户要求保留入口。

## 3. 设计

### 3.1 布局 `fragment_requests.xml`

```
LinearLayout (vertical)
├── TabLayout categoryTabs          ← 保留：4 分类切换
├── LinearLayout assetFormEntry     ← 改为 vertical
│   ├── MaterialButton btnAssetRequestForm   (match_parent)
│   └── MaterialButton btnAssetReturnForm     (match_parent, marginTop)
├── LinearLayout consumableFormEntry ← 改为 vertical，默认 gone
│   ├── MaterialButton btnConsumableRequestForm
│   └── MaterialButton btnConsumableStockIn
└── TextView emptyStateText         ← 居中，仅配件/组件 tab 显示「暂无表单申请入口」
```

移除：`SwipeRefreshLayout`、`RecyclerView`、`ProgressBar`。

### 3.2 逻辑 `RequestsFragment.kt`

- 保留：`categoryTabs` 初始化与 4 个 tab、4 个按钮点击跳转、资产申请待办角标线程。
- tab 切换逻辑：
  - 资产 → 显示 `assetFormEntry`，隐藏其它 + 空状态；
  - 耗材 → 显示 `consumableFormEntry`，隐藏其它 + 空状态；
  - 配件 / 组件 → 隐藏两个入口，显示 `emptyStateText`。
- 移除：`RequestsViewModel` 引用、`render()`、`openRequest()`、`showSubmitDialog()`、下拉刷新。
- 同文件内移除仅服务于快速申请的类型：`RequestableItem`、`RequestsUiState`、`SubmitOutcome`、`RequestsViewModel`、`RequestableAdapter`；保留 `RequestCategory` 枚举（标签仍需要）。

### 3.3 不动的部分

- `SnipeItApi` 中的 pingRequestables / request* 方法保留（不影响其它模块，避免误删）。
- 未使用的布局 `item_requestable.xml`、`dialog_request_submit.xml` 暂保留（无引用，不影响构建）。
- 底部导航、其它 Fragment 不动。

## 4. 验收标准

1. 申请页顶部仍有 [资产][配件][耗材][组件] 4 个标签。
2. 资产页：[资产申请][资产退还] 纵向堆叠，可点击正常跳转。
3. 耗材页：[耗材申请][耗材入库] 纵向堆叠。
4. 配件/组件页：无列表，显示「暂无表单申请入口」。
5. 不再出现「可申请资源列表」和点条目直接提交对话框。
6. 资产申请按钮待办角标仍正常显示。
7. `gradlew assembleDebug` 编译通过；升版本部署到登录页下载链接。

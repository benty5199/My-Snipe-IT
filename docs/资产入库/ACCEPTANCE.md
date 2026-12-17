# 资产入库 验收记录（ACCEPTANCE）

> 阶段：Build 已完成，核心功能（单个入库 + 小旗子待审批提醒）已通过人工验收
> 规格：[QUICK_SPEC.md](./QUICK_SPEC.md)

## 一、任务完成记录

### Task 1：数据库层 ✅

- `asset_stock_in_forms`：入库申请单（单号、类型、状态、提交人、审批人、审批意见、源文件名、条数统计、软删除）
- `asset_stock_in_form_items`：入库明细（资产标签、型号/状态/供应商/位置 id + 名称快照、生成资产 id、行级错误）
- 遵循项目规范：不使用外键约束，关联完整性由应用层保证；`Schema::hasTable` 幂等判断
- 已在生产库执行迁移，两表均存在

### Task 2：模型与状态机 ✅

- `App\Enums\AssetStockInFormState`：submitted / viewed / approved / returned / rejected，含 label/color/终态/可编辑/待审批判定
- `App\Models\AssetStockInForm` / `AssetStockInFormItem`：状态流转断言 `assertCanTransitionTo()`、公司维度 scope、明细关系与快照字段

### Task 3：业务动作 ✅

| Action | 行为 |
| :--- | :--- |
| SubmitAssetStockInFormAction | 退回后重新提交，刷新提交时间 |
| ViewAssetStockInFormAction | 已提交 → 已查看（幂等） |
| ApproveAssetStockInFormAction | 事务内逐条生成资产、回写 items.asset_id、写 `action_logs(create)`；任一条冲突整体回滚 |
| ReturnAssetStockInFormAction | 退回并记录审批意见 |
| RejectAssetStockInFormAction | 拒绝（终态，不生成资产） |

- `App\Services\AssetStockInCsvParser`：CSV 解析（UTF-8/GBK、BOM、10 列中英别名）、逐行字典匹配与唯一性校验、行级错误汇总；单次上限 500 行

### Task 4：控制器与路由 ✅

- `Assets\StockInController`：入库首页、单个入库表单/提交、CSV 导入表单/提交/模板下载、详情、退回后编辑与重新提交
- `Approvals\ApprovalController`：入库待办合并进 `assets()`（审批 → 资产），详情与审批动作走 `showStockIn()` / `stockInAction()`；审批人不得审批自己提交的单据
- 路由：`/asset-stockin*`（10 条）、`/approvals/asset-stockins/{form}` 详情与动作（2 条），均带面包屑

### Task 5：视图 ✅

- `assets/stockin/index|create|import|show.blade.php`、`approvals/asset-stockins.blade.php`
- 详情页复用为提交人/审批人双视角；审批动作（通过/退回/拒绝）共用审批意见输入框
- 复用现有组件：`partials.forms.edit.model-select`、`status`、`supplier-select`、`location-select`、`x-form.error`

### Task 6：入口改造 ✅

- 移除资产列表 `+` 新增按钮（`partials/bootstrap-table.blade.php` 的 `btnAdd`）
- `hardware/create` 路由改指向 `StockInController@create`，原新增资产页即「单个资产入库」页
- 入库审批合并进「审批 → 资产」页（待处理入库单 + 最近处理折叠区块），不单设二级目录
- 资产记录页「入库记录」页签接真实数据（替换原「开发中」占位）

## 二、测试结果

| 测试 | 结果 |
| :--- | :--- |
| `tests/Unit/Models/AssetStockInFormStateTest.php` | 5 tests / 9 assertions 通过 |
| `tests/Feature/Assets/AssetStockInFlowTest.php` | 9 tests / 50 assertions 通过 |

覆盖场景：权限拦截、`hardware/create` 为入库表单、单个提交不生成资产、审批通过生成资产+审计日志、自审拦截、退回后编辑重提、拒绝不生成资产、CSV 导入生成明细、错误行整单拒绝。

其他验证：
- `php artisan view:cache` 编译通过
- `php artisan route:list --path=asset-stockin` 路由齐全
- Pint 全部通过

## 三、事故记录：生产库被测试清空 ⚠️

- **时间**：2026-12-12 19:07（NAS 时间）
- **现象**：执行 `vendor/bin/phpunit` 后，生产库 `snipeit` 被 `migrate:fresh` 清空（users/assets/settings 归零，站点跳转 `/setup`）
- **根因**：
  1. 容器将 `APP_ENV=production`、`DB_DATABASE=snipeit` 导出为真实环境变量
  2. `phpunit.xml` 的 `<env>` 默认不强制覆盖，`tests/TestCase.php` 的护栏只校验 `.env.testing` 文件存在
  3. 于是测试连接生产库，`LazilyRefreshDatabase` 执行 `migrate:fresh`
- **恢复**：NAS 无 binlog / 无 btrfs 快照 / 无 SQL 备份，由用户自行重建环境
- **加固措施（已实施并验证）**：
  1. 新增 `tests/bootstrap.php`：应用启动前强制 `APP_ENV=testing`、`DB_DATABASE=snipeit_test`
  2. `phpunit.xml`：`bootstrap` 指向 `tests/bootstrap.php`，`APP_ENV` / `DB_DATABASE` 增加 `force="true"`
  3. `tests/TestCase.php`：新增 `setUpTraits()` 前置护栏——非 `testing` 环境或库名不以 `_test` 结尾立即抛异常（在 `migrate:fresh` 之前）
- **验证**：裸跑 `vendor/bin/phpunit` 只作用于 `snipeit_test`（68 张表），生产库行数不变（users=1、settings=1）

## 四、遗留事项

| 项 | 说明 |
| :--- | :--- |
| 状态标签中文化 | ✅ 已重新执行：待定 / 可部署 / 已归档（id=1/2/3） |
| 资产台账 | 重建后 assets=0，历史 32 台资产需重新录入；可用本功能的 CSV 导入批量补录 |
| 人工验收 | ✅ 2026-12-12 用户确认：单个资产入库功能已验证通过；顶部小旗子待审批提醒已验证通过。CSV 批量导入与审批动作细节沿用功能测试覆盖 |
| 运行测试 | 已加固，直接 `vendor/bin/phpunit` 即可；如需指定库，仍可 `-e APP_ENV=testing` |

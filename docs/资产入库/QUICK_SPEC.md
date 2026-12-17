# 资产入库 规格说明（QUICK_SPEC）

> 阶段：Analyze + Design 合并稿
> 任务：资产 → 资产入库（单个入库 + Excel/CSV 批量导入 + 审批 + 入库记录）

## 1. 需求概述

| 编号 | 需求 | 说明 |
| :--- | :--- | :--- |
| R1 | 单个资产入库 | 填写单个资产信息提交入库申请，审批通过后生成正式资产 |
| R2 | 批量导入入库 | 按资产列表字段格式上传 CSV（Excel 另存为 CSV）批量提交入库申请 |
| R3 | 必须审批 | 所有入库必须经审批中心「资产入库」审批通过后才落库为资产 |
| R4 | 保留入库记录 | 资产记录页新增「入库记录」页签，保留全部入库申请与结果 |
| R5 | 收敛新增入口 | 移除资产列表 `+` 新增按钮；`hardware/create` 页面改为「单个资产入库」页 |

## 2. 已确认的关键决策

| 决策点 | 结论 |
| :--- | :--- |
| 导入文件格式 | **CSV**（UTF-8 / GBK 自动转码，Excel 另存为 CSV 即可），提供模板下载 |
| 审批权限 | 具备 `assets.create` 且**不是提交人本人** |
| 入库后状态标签 | 提交时选择（默认可部署），批量导入支持 `状态` 列，留空默认可部署 |
| 审批层级 | 单级：提交 → 已查看 → 通过 / 退回 / 拒绝 |

## 3. 数据模型

### 3.1 asset_stock_in_forms（入库申请单）

| 字段 | 类型 | 说明 |
| :--- | :--- | :--- |
| id | bigint PK | |
| form_no | string(32) unique | `ZCRK` + Ymd + 3 位流水 |
| type | string(16) | `single` / `import` |
| status | string(32) | submitted / viewed / approved / returned / rejected |
| company_id | int nullable | FMCS 归属公司 |
| created_by | int | 提交人 |
| submitted_at | datetime nullable | 提交（含退回后重新提交）时间 |
| reviewed_by / reviewed_at | int / datetime nullable | 审批人 / 审批时间 |
| review_note | text nullable | 审批意见、退回理由 |
| note | text nullable | 入库说明 |
| source_file_name | string(191) nullable | 导入文件名 |
| item_count | int | 明细条数 |
| created_asset_count | int | 审批通过后实际生成资产数 |
| created_at / updated_at / deleted_at | | |

### 3.2 asset_stock_in_form_items（入库明细）

| 字段 | 类型 | 说明 |
| :--- | :--- | :--- |
| id | bigint PK | |
| asset_stock_in_form_id | bigint | 所属单 |
| row_number | int nullable | 导入行号 |
| asset_tag | string(191) | 资产标签（唯一性在提交与审批时校验） |
| name | string(191) nullable | 资产名称 |
| model_id / model_name | int / string nullable | 型号及快照 |
| status_id / status_name | int / string nullable | 状态标签及快照 |
| serial | string(191) nullable | 序列号 |
| purchase_cost | decimal(20,2) nullable | 采购成本 |
| purchase_date | date nullable | 采购日期 |
| supplier_id / supplier_name | int / string nullable | 供应商及快照 |
| rtd_location_id / location_name | int / string nullable | 默认位置及快照 |
| notes | text nullable | 备注 |
| asset_id | int nullable | 审批通过后生成的资产 |
| error_message | text nullable | 导入/审批校验失败原因 |
| created_at / updated_at | | |

> 遵循项目迁移规范：不建外键约束，关联完整性由应用层保证。

## 4. 状态机

```
submitted ──► viewed ──► approved（生成资产，终态）
    │            │
    ├────────────┴──► returned ──► submitted（修改后重新提交）
    │
    └──► rejected（终态）
```

- `approved` 为唯一会写入 `assets` 表的状态；同事务内逐条生成资产并回写 `items.asset_id`。
- 退回后：单个入库可编辑明细后重新提交；批量导入需重新上传文件替换明细后重新提交。
- 审批人不得审批自己提交的单据（提交人非审批人）。

## 5. 接口设计

### 5.1 资产入库（Web）

| 方法 | 路径 | 路由名 | 说明 |
| :--- | :--- | :--- | :--- |
| GET | /asset-stockin | assets.stockin | 入库首页：入口 + 我的入库申请 |
| GET | /asset-stockin/create | assets.stockin.create | 单个资产入库表单 |
| POST | /asset-stockin | assets.stockin.store | 提交单个入库申请 |
| GET | /asset-stockin/import | assets.stockin.import | 批量导入表单 |
| POST | /asset-stockin/import | assets.stockin.import.store | 上传 CSV 生成入库申请 |
| GET | /asset-stockin/template | assets.stockin.template | 下载 CSV 模板 |
| GET | /asset-stockin/{form} | assets.stockin.show | 入库单详情 |
| GET | /asset-stockin/{form}/edit | assets.stockin.edit | 编辑（仅退回状态的单个单） |
| PUT | /asset-stockin/{form} | assets.stockin.update | 保存并重新提交 |
| POST | /asset-stockin/{form}/submit | assets.stockin.submit | 退回后重新提交 |

### 5.2 审批中心

| 方法 | 路径 | 路由名 | 说明 |
| :--- | :--- | :--- | :--- |
| GET | /approvals/asset-stockins | approvals.asset-stockins | 资产入库待办 + 最近处理 |
| GET | /approvals/asset-stockins/{form} | approvals.asset-stockins.show | 入库单审批详情 |
| POST | /approvals/asset-stockins/{form}/{action} | approvals.asset-stockins.action | view / approve / return / reject |

## 6. CSV 模板格式

表头（中英双兼容，取交集匹配）：

```
资产标签,名称,型号,状态,序列号,采购日期,采购成本,供应商,位置,备注
```

校验规则（任一行失败则整单不入库，提示前 10 条错误）：

- 资产标签：必填、≤191 字符、全局唯一（含待审批单据内唯一）
- 型号：必填，按型号名称精确匹配（大小写不敏感）
- 状态：选填，按标签名称匹配，留空取「可部署」（deployable=1 的第一个标签）
- 序列号：选填，需全局唯一
- 采购日期：支持 `Y-m-d` / `Y/m/d`
- 采购成本：数字，可带 `¥` `,`
- 供应商 / 位置：选填，按名称匹配，名称不存在则报错
- 单次最多 500 行

## 7. 验收标准

1. 单个入库提交后生成 `status=submitted` 的入库单，`assets` 表无新增记录。
2. 审批通过后逐条生成资产（含资产标签、型号、状态、序列号、成本、日期、供应商、位置、备注），并写入 `action_logs`（action_type=create）。
3. 批量导入生成的入库单明细数量与文件有效行数一致；存在错误行时不允许提交。
4. 退回后提交人可修改并重新提交；拒绝为终态且不生成资产。
5. 提交人无法审批自己提交的单据。
6. 资产记录页「入库记录」页签可查看入库单及状态。
7. 资产列表不再出现 `+` 新增按钮；`hardware/create` 打开的是单个资产入库页面。
8. 全部新增 PHP 文件通过 Pint；新增测试用例全部通过。

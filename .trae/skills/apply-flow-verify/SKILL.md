---
name: "apply-flow-verify"
description: "Verifies application-to-issue workflows with positive, return/reject and permission cases. Invoke after developing or changing asset/consumable request flows on App, Web or guest H5."
---

# 申请到发放流程验证

用于新申请流程开发完成、状态机/审批动作/表单权限变更后的自动验证。适用于资产领用与耗材申请，覆盖 App API、Web 审批和访客 H5；资产退还单不在本 skill 范围内。

完整用例见 [references/test-cases.md](references/test-cases.md)。

## 唯一流程基准

```text
draft → submitted → viewed → assigned → signed → approved
                      ↑          │          │
                      └──────────┴──────────┴── 审批员可退回
```

- 申请人只能编辑 `draft / submitted / returned`；审批员查看后不可修改。
- 审批员退回：`submitted / viewed / assigned → returned`，`signed → assigned` 并清空签名。
- 审批员拒绝：`submitted / viewed / assigned / signed / returned → rejected`。
- `assigned` 是申请人签字环节，申请人只能签字前进，不能修改、撤回或关闭。
- 只有 `signed → approved` 可以回写业务数据：资产签出、耗材扣库存。
- `approved / rejected` 为终态，禁止退回、拒绝、修改、签字和再次终审。
- 申请人没有退回、拒绝、终审权限；审批权限按模块区分：资产 `assets.create`，耗材 `consumables.create`。

若实际代码与该基准不一致，记录为代码缺陷，不得修改用例去迁就实现。

## 输入

| 参数 | 必填 | 默认值/示例 |
|---|---|---|
| `module` | 是 | `asset` / `consumable` / `all` |
| `channel` | 否 | `api` / `h5` / `web` / `app` / `all`，默认 `api+h5` |
| `env` | 否 | `nas` / `local`，默认 `nas` |
| `base_url` | 否 | `http://192.168.109.128:8000` |
| `run_id` | 否 | `yyyyMMddHHmmss` |
| `cleanup` | 否 | `true` |
| `keep_on_fail` | 否 | `true` |
| `ui_smoke` | 否 | `false`；为 `true` 时补 App/H5 元素状态检查 |

执行前必须取得独立测试申请人、审批员、无审批权限用户，以及可分配的测试资产/耗材。不得使用真实业务单据做逆向验证。

## 模块路由映射

| 动作 | 资产 API | 耗材 API |
|---|---|---|
| 创建草稿 | `POST /api/v1/asset-request-forms` | `POST /api/v1/consumable-request-forms` |
| 查看前修改 | `PATCH /api/v1/asset-request-forms/{id}` | `PATCH /api/v1/consumable-request-forms/{id}` |
| 提交 | `POST .../{id}/submit` | `POST .../{id}/submit` |
| 签字 | `POST .../{id}/sign` | `POST .../{id}/sign` |
| 审批 | `POST .../{id}/review`，`action=view/assign/approve/return/reject` | 同左 |
| 可分配选项 | `.../assignable-models`、`.../{id}/assignable-assets` | `.../form-options` 中按 `category_id` 过滤耗材 |

访客 H5 使用 `/m/request-form`、`/m/consumable-request-form` 及各自的 `status/resubmit/sign/clear-signature` 路由；进度与写操作必须带有效 `form_token`（参数 `t`）。

## 执行步骤

1. **前置检查**：路由存在、迁移完成、测试分类及可分配条目存在；确认审批员权限与申请人权限隔离。
2. **建立隔离数据**：所有员工号、单号备注、二维码批次和测试耗材名称带 `run_id`；记录初始库存/资产签出状态。
3. **跑正向用例**：`P-01` 至 `P-12`，逐步断言 HTTP 响应、数据库状态和业务回写。
4. **跑逆向用例**：退回 `R-*`、拒绝 `X-*`、非法流转 `I-*`；每个审批节点都要覆盖。
5. **跑权限用例**：`A-*`，包括申请人越权、跨用户、跨模块权限、访客无效凭证和 FMCS。
6. **可选 UI 冒烟**：按 `U-*` 只检查按钮与输入区状态，不用 UI 代替接口/数据库断言。
7. **输出报告**：逐条记录 `PASS / FAIL / BLOCKED`、请求、响应码、状态前后值、库存/签出前后值和失败原因。
8. **清理**：删除自建单据、签名、二维码令牌及自建签出记录；恢复并复核初始库存。失败现场默认保留，先输出 `form_id/form_no/form_token` 供排查。

## 判定规则

- 状态、字段、库存任一硬断言失败即该用例失败。
- 申请人越权、终态再操作、非法流转必须返回 403/409/422 中项目既定的错误码，且数据库不得变化。
- 耗材库存不足时终审必须整体回滚：单据仍为 `signed`，库存和签出记录均不变化。
- 不得只看接口 200 就判定通过；必须核对数据库最终状态。
- UI 显示与接口冲突时，以接口和数据库验证为主，并将 UI 问题单独记为缺陷。
- 任一失败都应给出文件/接口/状态证据；不要反复重试同一个失败动作。

## 报告格式

```text
run_id: ...
module / channel / env: ...
P-01 PASS  submitted；单号与快照正确
R-04 PASS  signed → assigned；signature_data=NULL；signed_at=NULL
X-06 PASS  approved → reject 返回 409；库存未回滚
A-05 FAIL  耗材无权限用户仍返回 200（证据：...）
清理：单据 N/N，临时令牌 N/N，库存恢复：是/否
```

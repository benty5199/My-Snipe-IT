package com.grokability.snipeitmobile.ui

import android.content.Intent
import android.os.Bundle
import android.text.InputType
import android.view.Gravity
import android.view.View
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.android.material.textfield.TextInputEditText
import com.grokability.snipeitmobile.R
import com.grokability.snipeitmobile.api.SnipeItApi
import com.grokability.snipeitmobile.api.SnipeItApi.ApiResult
import com.grokability.snipeitmobile.auth.ActiveSession
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject

// P4：采购审批详情。
//
// 按订单状态分支：
//   submitted            → 采购审批：通过（主管签字，必填）/ 退回（理由必填）/ 驳回（理由可选）
//   stockin_submitted /
//   discrepancy          → 入库审批：无差异→确认入库（免签字）；有差异→确认按实际入库（主管签字必填）/ 退回（理由必填）
//   其它                 → 只读展示
//
// 后端约定：validate 失败渲染为 HTTP 200 + body.status=error，手动 422 也带 status=error，
// 因此写操作成功与否一律看 HccgUi.isSuccess(body)，而非 HTTP 状态码。
class ConsumablePurchaseApprovalDetailActivity : AppCompatActivity() {

    companion object {
        const val EXTRA_ORDER_ID = "order_id"
    }

    private enum class PendingSigAction { APPROVE_PURCHASE, APPROVE_STOCKIN_ACTUAL }

    private lateinit var session: ActiveSession
    private val baseUrl: String get() = session.baseUrl
    private val token: String get() = session.accessToken() ?: ""

    private lateinit var content: LinearLayout
    private lateinit var loading: ProgressBar
    private lateinit var swipeRefresh: SwipeRefreshLayout

    private var orderId = -1
    private var detail: JSONObject? = null
    private var pendingSigAction: PendingSigAction? = null

    private val signLauncher = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
        val sig = result.data?.getStringExtra(SignatureActivity.EXTRA_SIGNATURE)
        val action = pendingSigAction
        pendingSigAction = null
        if (result.resultCode == RESULT_OK && !sig.isNullOrBlank() && action != null) {
            when (action) {
                PendingSigAction.APPROVE_PURCHASE -> approvePurchase(sig)
                PendingSigAction.APPROVE_STOCKIN_ACTUAL -> approveStockIn(sig, acceptActual = true)
            }
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_consumable_purchase_approval_detail)

        session = buildHccgSession(this)
        orderId = intent.getIntExtra(EXTRA_ORDER_ID, -1)

        findViewById<MaterialToolbar>(R.id.toolbar).setNavigationOnClickListener { finish() }
        content = findViewById(R.id.content)
        loading = findViewById(R.id.loading)
        swipeRefresh = findViewById(R.id.swipeRefresh)
        swipeRefresh.setOnRefreshListener { load() }

        if (orderId <= 0) {
            Toast.makeText(this, "无效的采购单", Toast.LENGTH_SHORT).show()
            finish()
            return
        }
        load()
    }

    private fun load() {
        loading.visibility = View.VISIBLE
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) { SnipeItApi.getConsumablePurchase(baseUrl, token, orderId) }
            loading.visibility = View.GONE
            swipeRefresh.isRefreshing = false

            when (result.httpCode) {
                401 -> {
                    Toast.makeText(this@ConsumablePurchaseApprovalDetailActivity, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                    finish()
                    return@launch
                }
                403 -> {
                    Toast.makeText(this@ConsumablePurchaseApprovalDetailActivity, "当前账号无权审批", Toast.LENGTH_LONG).show()
                    finish()
                    return@launch
                }
            }

            val payload = HccgUi.payloadOf(result.body)
            if (payload == null) {
                Toast.makeText(
                    this@ConsumablePurchaseApprovalDetailActivity,
                    HccgUi.errorMessageOf(result.body) ?: "加载失败",
                    Toast.LENGTH_LONG,
                ).show()
                return@launch
            }
            detail = payload
            render(payload)
        }
    }

    private fun render(d: JSONObject) {
        content.removeAllViews()

        content.addView(
            HccgUi.title(
                this,
                HccgUi.jsonText(d, "form_no") ?: "#$orderId",
                HccgUi.jsonText(d, "status_label").orEmpty(),
            ),
        )
        content.addView(
            HccgUi.sub(
                this,
                "申请人：${HccgUi.jsonText(d, "creator_name").orEmpty()}　提交：${HccgUi.jsonText(d, "submitted_at").orEmpty()}",
            ),
        )
        HccgUi.jsonText(d, "applicant_note")?.let { content.addView(HccgUi.sub(this, "申请说明：$it")) }
        HccgUi.jsonText(d, "leader_review_note")?.let {
            content.addView(HccgUi.sub(this, "主管意见：$it", 0xFFE65100.toInt()))
        }
        HccgUi.jsonText(d, "stockin_return_note")?.let { note ->
            val whenText = HccgUi.jsonText(d, "stockin_returned_at")?.let { "（$it 退回）" } ?: ""
            content.addView(HccgUi.sub(this, "上次退回留痕$whenText：$note", 0xFFE65100.toInt()))
        }

        content.addView(HccgUi.sub(this, "采购明细", 0xFF212121.toInt()))
        val items = d.optJSONArray("items")
        if (items == null || items.length() == 0) {
            content.addView(HccgUi.hint(this, "该采购单暂无明细"))
        } else {
            for (i in 0 until items.length()) {
                items.optJSONObject(i)?.let { content.addView(buildItemRow(it)) }
            }
        }

        val pending = d.optJSONArray("pending_stockin")
        if (pending != null && pending.length() > 0) {
            content.addView(HccgUi.sub(this, "本次入库登记（待审批）", 0xFF212121.toInt()))
            val hasDiscrepancy = d.optBoolean("pending_stockin_has_discrepancy", false)
            if (hasDiscrepancy) {
                content.addView(HccgUi.sub(this, "⚠ 本次入库量与要货量不一致，需主管签字确认", 0xFFD32F2F.toInt()))
            } else {
                content.addView(HccgUi.sub(this, "✓ 本次入库量与要货量一致，可免签字确认", 0xFF2E7D32.toInt()))
            }
            for (i in 0 until pending.length()) {
                val row = pending.optJSONObject(i) ?: continue
                content.addView(
                    HccgUi.sub(
                        this,
                        "· ${HccgUi.jsonText(row, "name").orEmpty()}：要货 ${row.optInt("requested_qty", 0)} / 本次入库 ${row.optInt("qty", 0)}",
                    ),
                )
            }
        }

        HccgUi.jsonText(d, "leader_signed_at")?.let {
            content.addView(HccgUi.sub(this, "主管签字时间：$it", 0xFF2E7D32.toInt()))
        }

        buildActions(d)
    }

    private fun buildItemRow(item: JSONObject): View {
        val row = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(0, HccgUi.dp(this@ConsumablePurchaseApprovalDetailActivity, 8), 0, HccgUi.dp(this@ConsumablePurchaseApprovalDetailActivity, 8))
        }
        row.addView(HccgUi.sub(this, HccgUi.jsonText(item, "name") ?: "#${item.optInt("id")}", 0xFF212121.toInt()))
        row.addView(
            HccgUi.sub(
                this,
                "要货 ${item.optInt("requested_qty", 0)} / 已入库 ${item.optInt("stocked_qty", 0)} / 剩余 ${item.optInt("remaining_qty", 0)}　${HccgUi.jsonText(item, "row_status").orEmpty()}",
            ),
        )
        return row
    }

    private fun buildActions(d: JSONObject) {
        val status = HccgUi.jsonText(d, "status").orEmpty()
        val actions = HccgUi.actionRow(this)
        when (status) {
            "submitted" -> {
                actions.addView(HccgUi.actionButton(this, "通过（签名）") { startSign(PendingSigAction.APPROVE_PURCHASE) })
                actions.addView(
                    HccgUi.actionButton(this, "退回") {
                        showNoteDialog("退回理由", required = true) { note -> returnPurchase(note) }
                    },
                )
                actions.addView(
                    HccgUi.actionButton(this, "驳回") {
                        showNoteDialog("驳回原因（可选）", required = false) { note -> rejectPurchase(note) }
                    },
                )
            }
            "stockin_submitted", "discrepancy" -> {
                val hasDiscrepancy = d.optBoolean("pending_stockin_has_discrepancy", false)
                if (hasDiscrepancy) {
                    actions.addView(
                        HccgUi.actionButton(this, "确认按实际入库（签名）") {
                            startSign(PendingSigAction.APPROVE_STOCKIN_ACTUAL)
                        },
                    )
                } else {
                    actions.addView(
                        HccgUi.actionButton(this, "确认入库（免签字）") {
                            approveStockIn(null, acceptActual = false)
                        },
                    )
                }
                actions.addView(
                    HccgUi.actionButton(this, "退回") {
                        showNoteDialog("退回理由", required = true) { note -> returnStockIn(note) }
                    },
                )
            }
            else -> {
                content.addView(HccgUi.sub(this, "当前状态无需审批操作", 0xFF9E9E9E.toInt()))
            }
        }
        if (actions.childCount > 0) {
            content.addView(actions)
        }
    }

    private fun startSign(action: PendingSigAction) {
        pendingSigAction = action
        signLauncher.launch(Intent(this, SignatureActivity::class.java))
    }

    private fun approvePurchase(sig: String) {
        val body = JSONObject().put("leader_signature_data", sig)
        write("通过", { SnipeItApi.approveConsumablePurchase(baseUrl, token, orderId, body.toString()) }, "审批已通过")
    }

    private fun returnPurchase(note: String) {
        val body = JSONObject().put("leader_review_note", note)
        write("退回", { SnipeItApi.returnConsumablePurchase(baseUrl, token, orderId, body.toString()) }, "已退回")
    }

    private fun rejectPurchase(note: String) {
        val body = JSONObject()
        if (note.isNotBlank()) {
            body.put("leader_review_note", note)
        }
        write("驳回", { SnipeItApi.rejectConsumablePurchase(baseUrl, token, orderId, body.toString()) }, "已驳回")
    }

    private fun approveStockIn(sig: String?, acceptActual: Boolean) {
        val body = JSONObject()
        if (acceptActual) {
            body.put("accept_actual", true)
        }
        sig?.takeIf { it.isNotBlank() }?.let { body.put("leader_signature_data", it) }
        write("确认入库", { SnipeItApi.approveConsumableStockIn(baseUrl, token, orderId, body.toString()) }, "入库已确认")
    }

    private fun returnStockIn(note: String) {
        val body = JSONObject().put("return_note", note)
        write("退回", { SnipeItApi.returnConsumableStockIn(baseUrl, token, orderId, body.toString()) }, "已退回")
    }

    private fun write(label: String, call: suspend () -> ApiResult, successMsg: String) {
        loading.visibility = View.VISIBLE
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) { runCatching { call() }.getOrNull() }
            loading.visibility = View.GONE
            if (result == null) {
                Toast.makeText(this@ConsumablePurchaseApprovalDetailActivity, "网络错误，请重试", Toast.LENGTH_LONG).show()
                return@launch
            }
            when (result.httpCode) {
                401 -> {
                    Toast.makeText(this@ConsumablePurchaseApprovalDetailActivity, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                    finish()
                    return@launch
                }
                403 -> {
                    Toast.makeText(this@ConsumablePurchaseApprovalDetailActivity, "当前账号无权操作", Toast.LENGTH_LONG).show()
                    return@launch
                }
            }
            if (HccgUi.isSuccess(result.body)) {
                Toast.makeText(this@ConsumablePurchaseApprovalDetailActivity, successMsg, Toast.LENGTH_SHORT).show()
                finish()
            } else {
                Toast.makeText(
                    this@ConsumablePurchaseApprovalDetailActivity,
                    HccgUi.errorMessageOf(result.body) ?: "${label}失败（${result.httpCode}）",
                    Toast.LENGTH_LONG,
                ).show()
            }
        }
    }

    private fun showNoteDialog(title: String, required: Boolean, onConfirm: (String) -> Unit) {
        val input = TextInputEditText(this).apply {
            hint = if (required) "请填写${title}" else "请填写${title}（可选）"
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_MULTI_LINE
            minLines = 3
            gravity = Gravity.TOP or Gravity.START
        }
        val wrapper = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 16, 48, 0)
            addView(
                input,
                LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.MATCH_PARENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                ),
            )
        }
        val errorText = TextView(this).apply {
            setTextColor(0xFFD32F2F.toInt())
            textSize = 13f
            visibility = View.GONE
        }
        wrapper.addView(errorText)

        val dialog = MaterialAlertDialogBuilder(this)
            .setTitle(title)
            .setView(wrapper)
            .setNegativeButton("取消", null)
            .setPositiveButton("确定", null)
            .create()

        dialog.setOnShowListener {
            dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                val note = input.text?.toString()?.trim().orEmpty()
                if (required && note.isBlank()) {
                    errorText.text = "请填写${title}"
                    errorText.visibility = View.VISIBLE
                    return@setOnClickListener
                }
                dialog.dismiss()
                onConfirm(note)
            }
        }
        dialog.show()
    }
}

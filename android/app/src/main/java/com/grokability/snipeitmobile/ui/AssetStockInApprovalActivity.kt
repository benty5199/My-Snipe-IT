package com.grokability.snipeitmobile.ui

import android.content.Intent
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.button.MaterialButton
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.android.material.textfield.TextInputEditText
import com.grokability.snipeitmobile.R
import com.grokability.snipeitmobile.api.SnipeItApi
import com.grokability.snipeitmobile.auth.ActiveSession
import com.grokability.snipeitmobile.auth.AuthStateStorage
import com.grokability.snipeitmobile.auth.OAuthClientStorage
import com.grokability.snipeitmobile.auth.ServerProfileStorage
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject

/**
 * 资产入库单审批详情（管理员）。
 *
 * 展示入库单信息与明细列表，按状态提供 查看 / 通过 / 退回 / 拒绝；
 * 通过后由后端逐条生成资产。镜像 Web 端 ApprovalController::showStockIn / stockInAction。
 */
class AssetStockInApprovalActivity : AppCompatActivity() {

    private lateinit var session: ActiveSession
    private val token: String get() = session.accessToken() ?: ""
    private val baseUrl: String get() = session.baseUrl

    private var formId = -1
    private var status = ""

    private lateinit var formTitle: TextView
    private lateinit var statusText: TextView
    private lateinit var detailText: TextView
    private lateinit var itemsContainer: LinearLayout
    private lateinit var errorText: TextView
    private lateinit var approvalActions: LinearLayout
    private lateinit var btnViewForm: MaterialButton
    private lateinit var btnApproveForm: MaterialButton
    private lateinit var btnReturnForm: MaterialButton
    private lateinit var btnRejectForm: MaterialButton

    companion object {
        const val EXTRA_FORM_ID = "extra_stock_in_form_id"
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_asset_stock_in_approval)
        session = buildSession()

        formId = intent.getIntExtra(EXTRA_FORM_ID, -1)
        if (formId <= 0) {
            Toast.makeText(this, "缺少入库单编号", Toast.LENGTH_SHORT).show()
            finish()
            return
        }

        bindViews()
        findViewById<MaterialToolbar>(R.id.toolbar).setNavigationOnClickListener { finish() }

        btnViewForm.setOnClickListener { review("view") }
        btnApproveForm.setOnClickListener { confirmApprove() }
        btnReturnForm.setOnClickListener { askNote("退回意见") { note -> review("return", note) } }
        btnRejectForm.setOnClickListener { askNote("拒绝原因") { note -> review("reject", note) } }

        load()
    }

    private fun bindViews() {
        formTitle = findViewById(R.id.formTitle)
        statusText = findViewById(R.id.statusText)
        detailText = findViewById(R.id.detailText)
        itemsContainer = findViewById(R.id.itemsContainer)
        errorText = findViewById(R.id.formErrorText)
        approvalActions = findViewById(R.id.approvalActions)
        btnViewForm = findViewById(R.id.btnViewForm)
        btnApproveForm = findViewById(R.id.btnApproveForm)
        btnReturnForm = findViewById(R.id.btnReturnForm)
        btnRejectForm = findViewById(R.id.btnRejectForm)
    }

    /** 拉取入库单详情并渲染（非提交人首次查看 submitted 会被后端自动标记已查看）。 */
    private fun load() {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.getAssetStockInForm(baseUrl, token, formId)
            }
            if (handleUnauthorized(result.httpCode)) return@launch
            if (!isSuccess(result)) {
                showError(messageOf(result.body) ?: "加载失败（${result.httpCode}）")
                return@launch
            }
            val detail = payloadOf(result.body) ?: return@launch
            render(detail)
        }
    }

    private fun render(detail: JSONObject) {
        status = jsonText(detail, "status").orEmpty()
        formTitle.text = jsonText(detail, "form_no") ?: "入库单 #$formId"
        statusText.text = "状态：${jsonText(detail, "status_label").orEmpty()}"

        val creator = detail.optJSONObject("creator")
        val reviewer = detail.optJSONObject("reviewer")

        val lines = listOf(
            "单据类型" to jsonText(detail, "type_label"),
            "明细数量" to jsonText(detail, "item_count")?.let { "$it 条" },
            "已生成资产" to jsonText(detail, "created_asset_count")?.takeIf { it != "0" }?.let { "$it 条" },
            "创建人" to jsonText(creator, "name"),
            "提交时间" to jsonText(detail, "submitted_at"),
            "审批人" to jsonText(reviewer, "name"),
            "审批时间" to jsonText(detail, "reviewed_at"),
            "审批意见" to jsonText(detail, "review_note"),
            "备注" to jsonText(detail, "note"),
            "源文件" to jsonText(detail, "source_file_name"),
        )
        detailText.text = lines
            .mapNotNull { (label, value) -> value?.takeIf { it.isNotBlank() }?.let { "$label：$it" } }
            .joinToString("\n")

        renderItems(detail.optJSONArray("items"))
        applyStatus()
    }

    /** 渲染明细列表：行号 / 资产标签 / 名称 / 型号 / 序列号；导入错误信息标红。 */
    private fun renderItems(items: JSONArray?) {
        itemsContainer.removeAllViews()
        if (items == null || items.length() == 0) {
            itemsContainer.addView(itemHint("暂无明细"))
            return
        }
        for (index in 0 until items.length()) {
            val item = items.optJSONObject(index) ?: continue
            val row = itemRow()
            val rowNo = item.optInt("row_number", index + 1)
            val head = buildString {
                append("#").append(rowNo)
                jsonText(item, "asset_tag")?.let { append("  标签：").append(it) }
            }
            row.addView(itemText(head, 0xFF212121.toInt(), 13f, bold = true))
            val nameLine = buildString {
                jsonText(item, "name")?.let { append(it) }
                jsonText(item, "model_name")?.let { append(" / ").append(it) }
                jsonText(item, "serial")?.let { append(" / SN:").append(it) }
            }
            if (nameLine.isNotBlank()) {
                row.addView(itemText(nameLine, 0xFF616161.toInt(), 12f, bold = false))
            }
            jsonText(item, "error_message")?.let {
                row.addView(itemText("错误：$it", 0xFFD32F2F.toInt(), 12f, bold = false))
            }
            itemsContainer.addView(row)
        }
    }

    /** 按状态显示可执行动作：submitted→查看，viewed→通过，终态隐藏退回/拒绝。 */
    private fun applyStatus() {
        btnViewForm.visibility = if (status == "submitted") View.VISIBLE else View.GONE
        btnApproveForm.visibility = if (status == "viewed") View.VISIBLE else View.GONE
        val finished = status == "approved" || status == "rejected"
        btnReturnForm.visibility = if (finished) View.GONE else View.VISIBLE
        btnRejectForm.visibility = if (finished) View.GONE else View.VISIBLE
    }

    /** 通过前二次确认：通过后逐条生成资产，不可撤销。 */
    private fun confirmApprove() {
        MaterialAlertDialogBuilder(this)
            .setTitle("确认通过入库")
            .setMessage("通过后将逐条生成资产，操作不可撤销。是否继续？")
            .setNegativeButton("取消", null)
            .setPositiveButton("确认通过") { _, _ -> review("approve") }
            .show()
    }

    /** 审批动作：view / approve / return / reject。 */
    private fun review(action: String, note: String? = null) {
        errorText.visibility = View.GONE
        setButtonsEnabled(false)

        val body = JSONObject().apply {
            put("action", action)
            if (!note.isNullOrBlank()) {
                put("review_note", note)
            }
        }

        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.reviewAssetStockInForm(baseUrl, token, formId, body.toString())
            }
            if (handleUnauthorized(result.httpCode)) return@launch
            if (isSuccess(result)) {
                Toast.makeText(this@AssetStockInApprovalActivity, "操作完成", Toast.LENGTH_SHORT).show()
                setResult(RESULT_OK)
                finish()
            } else {
                setButtonsEnabled(true)
                showError(messageOf(result.body) ?: "操作失败（${result.httpCode}）")
            }
        }
    }

    private fun setButtonsEnabled(enabled: Boolean) {
        btnViewForm.isEnabled = enabled
        btnApproveForm.isEnabled = enabled
        btnReturnForm.isEnabled = enabled
        btnRejectForm.isEnabled = enabled
    }

    /** 退回/拒绝意见输入框。 */
    private fun askNote(title: String, onConfirm: (String) -> Unit) {
        val input = TextInputEditText(this).apply { hint = "请填写$title" }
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
        MaterialAlertDialogBuilder(this)
            .setTitle(title)
            .setView(wrapper)
            .setNegativeButton("取消", null)
            .setPositiveButton("确定") { _, _ -> onConfirm(input.text?.toString()?.trim().orEmpty()) }
            .show()
    }

    private fun showError(message: String) {
        errorText.text = message
        errorText.visibility = View.VISIBLE
    }

    // ---- 明细行视图构造 ----

    private fun itemRow(): LinearLayout = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        setPadding(20, 12, 20, 12)
        setBackgroundColor(0xFFFFFFFF.toInt())
        layoutParams = LinearLayout.LayoutParams(
            LinearLayout.LayoutParams.MATCH_PARENT,
            LinearLayout.LayoutParams.WRAP_CONTENT,
        ).apply { bottomMargin = 8 }
    }

    private fun itemText(text: String, color: Int, size: Float, bold: Boolean): TextView =
        TextView(this).apply {
            this.text = text
            textSize = size
            setTextColor(color)
            setPadding(0, 2, 0, 2)
            if (bold) {
                paint.isFakeBoldText = true
            }
        }

    private fun itemHint(text: String): TextView = TextView(this).apply {
        this.text = text
        textSize = 13f
        gravity = Gravity.CENTER
        setTextColor(0xFF9E9E9E.toInt())
        setPadding(0, 24, 0, 24)
    }

    // ---- JSON / 响应辅助 ----

    private fun isSuccess(result: SnipeItApi.ApiResult): Boolean =
        result.httpCode in 200..299 && statusOf(result.body) == "success"

    private fun statusOf(body: String?): String? =
        runCatching { JSONObject(body ?: "{}").optString("status").takeIf { it.isNotBlank() } }.getOrNull()

    private fun jsonText(obj: JSONObject?, key: String): String? {
        if (obj == null || !obj.has(key) || obj.isNull(key)) return null
        return obj.optString(key).takeIf { it.isNotBlank() && it != "null" }
    }

    private fun payloadOf(body: String?): JSONObject? {
        if (body.isNullOrBlank()) return null
        return runCatching { JSONObject(body).optJSONObject("payload") }.getOrNull()
    }

    private fun messageOf(body: String?): String? {
        if (body.isNullOrBlank()) return null
        return try {
            val obj = JSONObject(body)
            when (val messages = obj.opt("messages")) {
                is String -> messages.takeIf { it.isNotBlank() && it != "null" }
                is JSONObject -> messages.optString("message").takeIf { it.isNotBlank() && it != "null" }
                is JSONArray -> (0 until messages.length())
                    .mapNotNull { messages.optString(it).takeIf { t -> t.isNotBlank() && t != "null" } }
                    .joinToString("；")
                    .takeIf { it.isNotBlank() }
                else -> obj.optString("message").takeIf { it.isNotBlank() && it != "null" }
            }
        } catch (e: Exception) {
            null
        }
    }

    /** 独立 Activity 自行构造登录会话（不能强转 MainActivity）。 */
    private fun buildSession(): ActiveSession {
        val profiles = ServerProfileStorage(this)
        val auth = AuthStateStorage(this)
        val oauth = OAuthClientStorage(this)
        val profile = profiles.getActiveProfile()
        return ActiveSession(
            profile = profile,
            baseUrl = profiles.getBaseUrl(profile),
            clientId = oauth.getClientId(profile),
            authState = auth.load(profile),
        )
    }

    private fun handleUnauthorized(httpCode: Int): Boolean {
        if (httpCode != 401) return false
        AuthStateStorage(this).clear(session.profile)
        Toast.makeText(this, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
        startActivity(Intent(this, LoginActivity::class.java))
        finish()
        return true
    }
}

package com.grokability.snipeitmobile.ui

import android.content.Intent
import android.graphics.BitmapFactory
import android.os.Bundle
import android.util.Base64
import android.view.View
import android.widget.ImageView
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
 * 资产退还单审批详情（与资产申请单一致：点审批卡片进入）。
 *
 * 展示申请人信息、退还资产、电子签名，并按状态提供 查看 / 通过并回收 / 退回 / 拒绝。
 */
class AssetReturnApprovalActivity : AppCompatActivity() {

    private lateinit var session: ActiveSession
    private val token: String get() = session.accessToken() ?: ""
    private val baseUrl: String get() = session.baseUrl

    private var formId = -1
    private var status = ""

    private lateinit var formTitle: TextView
    private lateinit var statusText: TextView
    private lateinit var detailText: TextView
    private lateinit var signatureLabel: TextView
    private lateinit var signatureImage: ImageView
    private lateinit var signatureEmptyText: TextView
    private lateinit var errorText: TextView
    private lateinit var approvalActions: LinearLayout
    private lateinit var btnViewForm: MaterialButton
    private lateinit var btnApproveForm: MaterialButton
    private lateinit var btnReturnForm: MaterialButton
    private lateinit var btnRejectForm: MaterialButton

    companion object {
        const val EXTRA_FORM_ID = "extra_return_form_id"
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_asset_return_approval)
        session = buildSession()

        formId = intent.getIntExtra(EXTRA_FORM_ID, -1)

        if (formId <= 0) {
            Toast.makeText(this, "缺少退还单编号", Toast.LENGTH_SHORT).show()
            finish()
            return
        }

        bindViews()
        findViewById<MaterialToolbar>(R.id.toolbar).setNavigationOnClickListener { finish() }

        btnViewForm.setOnClickListener { review("view") }
        btnApproveForm.setOnClickListener { review("approve") }
        btnReturnForm.setOnClickListener { askNote("退回意见") { note -> review("return", note) } }
        btnRejectForm.setOnClickListener { askNote("拒绝原因") { note -> review("reject", note) } }

        load()
    }

    private fun bindViews() {
        formTitle = findViewById(R.id.formTitle)
        statusText = findViewById(R.id.statusText)
        detailText = findViewById(R.id.detailText)
        signatureLabel = findViewById(R.id.signatureLabel)
        signatureImage = findViewById(R.id.signatureImage)
        signatureEmptyText = findViewById(R.id.signatureEmptyText)
        errorText = findViewById(R.id.formErrorText)
        approvalActions = findViewById(R.id.approvalActions)
        btnViewForm = findViewById(R.id.btnViewForm)
        btnApproveForm = findViewById(R.id.btnApproveForm)
        btnReturnForm = findViewById(R.id.btnReturnForm)
        btnRejectForm = findViewById(R.id.btnRejectForm)
    }

    /** 拉取退还单详情并渲染。 */
    private fun load() {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.getAssetReturnForm(baseUrl, token, formId)
            }
            if (handleUnauthorized(result.httpCode)) return@launch

            if (result.httpCode !in 200..299) {
                showError(messageOf(result.body) ?: "加载失败（${result.httpCode}）")
                return@launch
            }

            val detail = payloadOf(result.body) ?: return@launch
            render(detail)
        }
    }

    private fun render(detail: JSONObject) {
        status = jsonText(detail, "status").orEmpty()

        formTitle.text = jsonText(detail, "form_no") ?: "退还单 #$formId"
        statusText.text = "状态：${jsonText(detail, "status_label").orEmpty()}"

        val applicant = detail.optJSONObject("applicant")
        val asset = detail.optJSONObject("asset")

        val lines = listOf(
            "部门名称" to jsonText(applicant, "department"),
            "姓名" to jsonText(applicant, "name"),
            "员工号" to jsonText(applicant, "employee_number"),
            "手机号码" to jsonText(applicant, "phone"),
            "办公地点" to jsonText(applicant, "office_location"),
            "设备型号" to jsonText(asset, "device_model"),
            "资产号" to jsonText(asset, "asset_tag"),
            "序列号" to jsonText(asset, "serial"),
            "补充说明" to jsonText(detail, "extra_note"),
            "提交时间" to jsonText(detail, "created_at"),
            "管理员意见" to jsonText(detail, "review_note"),
            "签字时间" to jsonText(detail, "signed_at"),
            "回收时间" to jsonText(detail, "returned_at"),
        )

        detailText.text = lines
            .mapNotNull { (label, value) -> value?.takeIf { it.isNotBlank() }?.let { "$label：$it" } }
            .joinToString("\n")

        renderSignature(jsonText(detail, "signature_data"))
        applyStatus()
    }

    private fun renderSignature(signature: String?) {
        val bytes = signature?.let { runCatching { Base64.decode(it, Base64.DEFAULT) }.getOrNull() }
        val bitmap = bytes?.let { BitmapFactory.decodeByteArray(it, 0, it.size) }

        if (bitmap != null) {
            signatureImage.setImageBitmap(bitmap)
            signatureImage.visibility = View.VISIBLE
            signatureEmptyText.visibility = View.GONE
        } else {
            signatureImage.visibility = View.GONE
            signatureEmptyText.text = "申请人尚未签字"
            signatureEmptyText.visibility = View.VISIBLE
        }
    }

    /** 按状态显示可执行动作。 */
    private fun applyStatus() {
        btnViewForm.visibility = if (status == "submitted") View.VISIBLE else View.GONE
        btnApproveForm.visibility = if (status == "viewed") View.VISIBLE else View.GONE

        val finished = status == "approved" || status == "rejected"
        btnReturnForm.visibility = if (finished) View.GONE else View.VISIBLE
        btnRejectForm.visibility = if (finished) View.GONE else View.VISIBLE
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
                SnipeItApi.reviewAssetReturnForm(baseUrl, token, formId, body.toString())
            }
            if (handleUnauthorized(result.httpCode)) return@launch

            if (result.httpCode in 200..299) {
                Toast.makeText(this@AssetReturnApprovalActivity, "操作完成", Toast.LENGTH_SHORT).show()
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
                is String -> messages.takeIf { text -> text.isNotBlank() && text != "null" }
                is JSONObject -> messages.optString("message").takeIf { text -> text.isNotBlank() && text != "null" }
                is JSONArray -> (0 until messages.length())
                    .mapNotNull { index -> messages.optString(index).takeIf { text -> text.isNotBlank() && text != "null" } }
                    .joinToString("；")
                    .takeIf { text -> text.isNotBlank() }
                else -> obj.optString("message").takeIf { text -> text.isNotBlank() && text != "null" }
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

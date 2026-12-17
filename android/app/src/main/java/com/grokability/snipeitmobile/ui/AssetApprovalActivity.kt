package com.grokability.snipeitmobile.ui

import android.os.Bundle
import android.view.View
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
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
import org.json.JSONObject

/**
 * 资产审批：领用申请单与退还单待办（管理员）。
 *
 * 动作与 Web 审批中心一致：查看 / 分配 / 通过 / 退回 / 拒绝；
 * 退还单「通过」会由后端自动回收资产。
 */
class AssetApprovalActivity : AppCompatActivity() {

    private lateinit var session: ActiveSession
    private val baseUrl: String get() = session.baseUrl
    private val token: String get() = session.accessToken() ?: ""

    private lateinit var requestContainer: LinearLayout
    private lateinit var returnContainer: LinearLayout
    private lateinit var loading: ProgressBar
    private lateinit var swipeRefresh: SwipeRefreshLayout
    private var loaded = false

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_asset_approval)

        session = buildSession()

        findViewById<MaterialToolbar>(R.id.toolbar).setNavigationOnClickListener { finish() }
        requestContainer = findViewById(R.id.requestContainer)
        returnContainer = findViewById(R.id.returnContainer)
        loading = findViewById(R.id.loading)
        swipeRefresh = findViewById(R.id.swipeRefresh)
        swipeRefresh.setOnRefreshListener { load() }

        load()
        loaded = true
    }

    /** 从表单审批返回后刷新待办。 */
    override fun onResume() {
        super.onResume()

        if (loaded) {
            load()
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

    private fun load() {
        loading.visibility = View.VISIBLE

        lifecycleScope.launch {
            val requests = withContext(Dispatchers.IO) {
                SnipeItApi.getPendingAssetRequestForms(baseUrl, token)
            }
            val returns = withContext(Dispatchers.IO) {
                SnipeItApi.getPendingAssetReturnForms(baseUrl, token)
            }

            loading.visibility = View.GONE
            swipeRefresh.isRefreshing = false

            if (requests.httpCode == 401 || returns.httpCode == 401) {
                Toast.makeText(this@AssetApprovalActivity, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                finish()
                return@launch
            }
            if (requests.httpCode == 403 || returns.httpCode == 403) {
                Toast.makeText(this@AssetApprovalActivity, "当前账号无权审批", Toast.LENGTH_LONG).show()
                finish()
                return@launch
            }

            requestContainer.removeAllViews()
            returnContainer.removeAllViews()

            rowsOf(requests.body).forEach { requestContainer.addView(buildRequestCard(it)) }
            rowsOf(returns.body).forEach { returnContainer.addView(buildReturnCard(it)) }

            if (requestContainer.childCount == 0) {
                requestContainer.addView(hint("暂无待处理申请单"))
            }
            if (returnContainer.childCount == 0) {
                returnContainer.addView(hint("暂无待处理退还单"))
            }
        }
    }

    private fun buildRequestCard(item: JSONObject): View {
        val id = item.optInt("id")
        val status = jsonText(item, "status").orEmpty()
        val applicant = item.optJSONObject("applicant")
        val category = item.optJSONObject("requested_category")
        val assigned = item.optJSONObject("assigned")

        val card = card()
        card.addView(title(jsonText(item, "form_no") ?: "#$id", jsonText(item, "status_label").orEmpty()))
        card.addView(sub("申请人：${jsonText(applicant, "name").orEmpty()} / ${jsonText(applicant, "employee_number").orEmpty()}"))
        card.addView(sub("部门：${jsonText(applicant, "department").orEmpty()}　设备类型：${jsonText(category, "name").orEmpty()}"))
        card.addView(sub("提交时间：${jsonText(item, "created_at").orEmpty()}"))
        if (assigned != null) {
            card.addView(sub("已分配：${jsonText(assigned, "asset_tag").orEmpty()} / ${jsonText(assigned, "serial").orEmpty()}"))
        }
        jsonText(item, "review_note")?.let { card.addView(sub("管理员意见：$it", 0xFFD32F2F.toInt())) }

        val actions = actionRow()
        when (status) {
            "submitted" -> actions.addView(actionButton("查看") {
                submit("request", id, JSONObject().put("action", "view"))
            })

            "viewed" -> actions.addView(actionButton("分配") { showAssignDialog(id) })

            "signed" -> actions.addView(actionButton("通过") {
                submit("request", id, JSONObject().put("action", "approve"))
            })
        }
        actions.addView(actionButton("退回") {
            showNoteDialog("退回意见") { note ->
                submit("request", id, JSONObject().put("action", "return").put("review_note", note))
            }
        })
        actions.addView(actionButton("拒绝") {
            showNoteDialog("拒绝原因") { note ->
                submit("request", id, JSONObject().put("action", "reject").put("review_note", note))
            }
        })
        card.addView(actions)

        // 点击整张卡片进入表单审批（复用资产申请表单）
        card.setOnClickListener {
            startActivity(
                android.content.Intent(this, AssetRequestFormActivity::class.java)
                    .putExtra(AssetRequestFormActivity.EXTRA_FORM_ID, id),
            )
        }

        return card
    }

    private fun buildReturnCard(item: JSONObject): View {
        val id = item.optInt("id")
        val status = jsonText(item, "status").orEmpty()
        val applicant = item.optJSONObject("applicant")
        val asset = item.optJSONObject("asset")

        val card = card()
        card.addView(title(jsonText(item, "form_no") ?: "#$id", jsonText(item, "status_label").orEmpty()))
        card.addView(sub("申请人：${jsonText(applicant, "name").orEmpty()} / ${jsonText(applicant, "employee_number").orEmpty()}"))
        card.addView(sub("部门：${jsonText(applicant, "department").orEmpty()}"))
        card.addView(sub("资产号：${jsonText(asset, "asset_tag").orEmpty()} / ${jsonText(asset, "serial").orEmpty()}"))
        card.addView(sub("提交时间：${jsonText(item, "created_at").orEmpty()}"))
        jsonText(item, "review_note")?.let { card.addView(sub("管理员意见：$it", 0xFFD32F2F.toInt())) }

        val actions = actionRow()
        when (status) {
            "submitted" -> actions.addView(actionButton("查看") {
                submit("return", id, JSONObject().put("action", "view"))
            })

            "viewed" -> actions.addView(actionButton("通过并回收") {
                submit("return", id, JSONObject().put("action", "approve"))
            })
        }
        actions.addView(actionButton("退回") {
            showNoteDialog("退回意见") { note ->
                submit("return", id, JSONObject().put("action", "return").put("review_note", note))
            }
        })
        actions.addView(actionButton("拒绝") {
            showNoteDialog("拒绝原因") { note ->
                submit("return", id, JSONObject().put("action", "reject").put("review_note", note))
            }
        })
        card.addView(actions)

        // 点击整张卡片进入退还单审批详情（含电子签名）
        card.setOnClickListener {
            startActivity(
                android.content.Intent(this, AssetReturnApprovalActivity::class.java)
                    .putExtra(AssetReturnApprovalActivity.EXTRA_FORM_ID, id),
            )
        }

        return card
    }

    /** 分配资产：拉取同分类未签出的候选资产供选择。 */
    private fun showAssignDialog(formId: Int) {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.getAssignableAssets(baseUrl, token, formId)
            }

            if (result.httpCode == 401) {
                Toast.makeText(this@AssetApprovalActivity, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                finish()
                return@launch
            }

            val rows = rowsOf(result.body)
            if (rows.isEmpty()) {
                Toast.makeText(this@AssetApprovalActivity, "该分类下暂无可用资产", Toast.LENGTH_LONG).show()
                return@launch
            }

            val labels = rows.map { row ->
                val tag = jsonText(row, "asset_tag").orEmpty()
                val model = jsonText(row, "model").orEmpty()
                if (model.isBlank()) tag else "$tag / $model"
            }.toTypedArray()

            MaterialAlertDialogBuilder(this@AssetApprovalActivity)
                .setTitle("选择要分配的资产")
                .setItems(labels) { _, which ->
                    val assetId = rows[which].optInt("id")
                    submit("request", formId, JSONObject().put("action", "assign").put("asset_id", assetId))
                }
                .setNegativeButton("取消", null)
                .show()
        }
    }

    private fun showNoteDialog(title: String, onConfirm: (String) -> Unit) {
        val input = TextInputEditText(this).apply { hint = "请填写${title}" }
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

    private fun submit(kind: String, id: Int, body: JSONObject) {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                if (kind == "request") {
                    SnipeItApi.reviewAssetRequestForm(baseUrl, token, id, body.toString())
                } else {
                    SnipeItApi.reviewAssetReturnForm(baseUrl, token, id, body.toString())
                }
            }

            if (result.httpCode == 401) {
                Toast.makeText(this@AssetApprovalActivity, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                finish()
                return@launch
            }

            if (result.httpCode in 200..299) {
                Toast.makeText(this@AssetApprovalActivity, "操作完成", Toast.LENGTH_SHORT).show()
                load()
            } else {
                Toast.makeText(
                    this@AssetApprovalActivity,
                    messageOf(result.body) ?: "操作失败（${result.httpCode}）",
                    Toast.LENGTH_LONG,
                ).show()
            }
        }
    }

    private fun rowsOf(body: String?): List<JSONObject> {
        if (body.isNullOrBlank()) return emptyList()
        val json = runCatching { JSONObject(body) }.getOrNull() ?: return emptyList()
        val payload = json.optJSONObject("payload") ?: json
        val rows = payload.optJSONArray("rows") ?: return emptyList()
        return (0 until rows.length()).mapNotNull { rows.optJSONObject(it) }
    }

    private fun messageOf(body: String?): String? {
        if (body.isNullOrBlank()) return null
        val json = runCatching { JSONObject(body) }.getOrNull() ?: return null
        val fromPayload = json.optJSONObject("payload")?.optString("message", "").orEmpty()
        if (fromPayload.isNotBlank() && fromPayload != "null") return fromPayload
        val fromMessages = json.optString("messages", "")
        if (fromMessages.isNotBlank() && fromMessages != "null") return fromMessages
        val top = json.optString("message", "")
        return if (top.isNotBlank() && top != "null") top else null
    }

    private fun jsonText(obj: JSONObject?, key: String): String? {
        if (obj == null || !obj.has(key) || obj.isNull(key)) return null
        return obj.optString(key).takeIf { it.isNotBlank() && it != "null" }
    }

    private fun card(): LinearLayout = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        setPadding(24, 20, 24, 20)
        setBackgroundColor(0xFFFFFFFF.toInt())
        layoutParams = LinearLayout.LayoutParams(
            LinearLayout.LayoutParams.MATCH_PARENT,
            LinearLayout.LayoutParams.WRAP_CONTENT,
        ).apply { bottomMargin = 12 }
    }

    private fun title(left: String, statusLabel: String): TextView = TextView(this).apply {
        text = if (statusLabel.isBlank()) left else "$left · $statusLabel"
        textSize = 15f
        setTextColor(0xFF212121.toInt())
    }

    private fun sub(text: String, color: Int = 0xFF616161.toInt()): TextView = TextView(this).apply {
        this.text = text
        textSize = 13f
        setTextColor(color)
        setPadding(0, 6, 0, 0)
    }

    private fun hint(text: String): TextView = TextView(this).apply {
        this.text = text
        textSize = 13f
        gravity = android.view.Gravity.CENTER
        setTextColor(0xFF9E9E9E.toInt())
        setPadding(0, 24, 0, 24)
    }

    private fun actionRow(): LinearLayout = LinearLayout(this).apply {
        orientation = LinearLayout.HORIZONTAL
        setPadding(0, 12, 0, 0)
    }

    private fun actionButton(text: String, onClick: () -> Unit): MaterialButton =
        MaterialButton(this, null, com.google.android.material.R.attr.materialButtonOutlinedStyle).apply {
            this.text = text
            textSize = 12f
            minWidth = 0
            minimumWidth = 0
            setPadding(24, 0, 24, 0)
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.WRAP_CONTENT,
                40.dp(),
            ).apply { marginEnd = 8.dp() }
            setOnClickListener { onClick() }
        }

    private fun Int.dp(): Int = (this * resources.displayMetrics.density).toInt()
}

package com.grokability.snipeitmobile.ui

import android.content.Intent
import android.os.Bundle
import android.text.InputType
import android.view.View
import android.widget.CheckBox
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.button.MaterialButton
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
 * P2：采购到货登记表单。
 *
 * 展示订单明细，耗材管理员勾选本次到货行并填写本次入库量；收货人在本机手写签名（D2=A）。
 * 若手机扫码已留下在途签字，后端会自动复用，无需重复签名。提交后返回列表刷新。
 */
class ConsumableStockInReceiveActivity : AppCompatActivity() {

    companion object {
        const val EXTRA_ORDER_ID = "order_id"
    }

    private lateinit var session: ActiveSession
    private val baseUrl: String get() = session.baseUrl
    private val token: String get() = session.accessToken() ?: ""

    private lateinit var content: LinearLayout
    private lateinit var loading: ProgressBar
    private lateinit var swipeRefresh: SwipeRefreshLayout
    private lateinit var btnSignature: MaterialButton
    private lateinit var btnSubmit: MaterialButton

    private var orderId: Int = -1
    private var order: JSONObject? = null
    private var receiverSignature: String? = null
    private val rows = mutableListOf<StockInRow>()

    private val signLauncher = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
        if (result.resultCode == RESULT_OK) {
            val data = result.data?.getStringExtra(SignatureActivity.EXTRA_SIGNATURE)
            if (!data.isNullOrBlank()) {
                receiverSignature = data
                btnSignature.text = "重新签名（已签）"
            }
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_consumable_stockin_receive)

        session = buildSession()
        orderId = intent.getIntExtra(EXTRA_ORDER_ID, -1)

        findViewById<MaterialToolbar>(R.id.toolbar).setNavigationOnClickListener { finish() }
        content = findViewById(R.id.content)
        loading = findViewById(R.id.loading)
        swipeRefresh = findViewById(R.id.swipeRefresh)
        btnSignature = findViewById(R.id.btnSignature)
        btnSubmit = findViewById(R.id.btnSubmit)

        swipeRefresh.setOnRefreshListener { load() }
        btnSignature.setOnClickListener { signLauncher.launch(Intent(this, SignatureActivity::class.java)) }
        btnSubmit.setOnClickListener { submit() }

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
                    Toast.makeText(this@ConsumableStockInReceiveActivity, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                    finish()
                    return@launch
                }
                403 -> {
                    Toast.makeText(this@ConsumableStockInReceiveActivity, "当前账号无权登记到货", Toast.LENGTH_LONG).show()
                    finish()
                    return@launch
                }
            }

            val payload = HccgUi.payloadOf(result.body)
            if (payload == null) {
                Toast.makeText(this@ConsumableStockInReceiveActivity, HccgUi.errorMessageOf(result.body) ?: "加载失败", Toast.LENGTH_LONG).show()
                return@launch
            }
            order = payload
            render(payload)
        }
    }

    private fun render(detail: JSONObject) {
        content.removeAllViews()
        rows.clear()
        receiverSignature = null
        btnSignature.text = "收货人签名"

        // 头部信息
        content.addView(HccgUi.title(this, HccgUi.jsonText(detail, "form_no") ?: "#$orderId", HccgUi.jsonText(detail, "status_label").orEmpty()))
        content.addView(HccgUi.sub(this, "申请人：${HccgUi.jsonText(detail, "creator_name").orEmpty()}　提交：${HccgUi.jsonText(detail, "submitted_at").orEmpty()}"))

        // 退回留痕横幅
        HccgUi.jsonText(detail, "stockin_return_note")?.let { note ->
            val who = HccgUi.jsonText(detail, "stockin_returned_at")?.let { "（$it 退回）" } ?: ""
            content.addView(HccgUi.sub(this, "上次退回留痕$who：$note", 0xFFE65100.toInt()))
        }

        // 已存在在途签字提示
        if (HccgUi.jsonText(detail, "pending_receiver_signature_data") != null) {
            content.addView(HccgUi.sub(this, "检测到在途收货人签字，可直接提交；重新签名将覆盖。", 0xFF2E7D32.toInt()))
        }

        // 明细表头
        content.addView(HccgUi.sub(this, "到货明细（勾选项并填写本次入库量）", 0xFF212121.toInt()))

        val items = detail.optJSONArray("items")
        if (items == null || items.length() == 0) {
            content.addView(HccgUi.hint(this, "该采购单暂无明细"))
            return
        }
        for (i in 0 until items.length()) {
            val item = items.optJSONObject(i) ?: continue
            content.addView(buildItemRow(item))
        }
    }

    private fun buildItemRow(item: JSONObject): View {
        val itemId = item.optInt("id")
        val name = HccgUi.jsonText(item, "name") ?: "#$itemId"
        val requested = item.optInt("requested_qty", 0)
        val stocked = item.optInt("stocked_qty", 0)
        val remaining = item.optInt("remaining_qty", 0)
        val completed = item.optBoolean("is_completed", false)

        val checkBox = CheckBox(this).apply {
            text = name
            isChecked = !completed
            isEnabled = !completed
        }
        val qtyEdit = EditText(this).apply {
            inputType = InputType.TYPE_CLASS_NUMBER
            setText(if (remaining > 0) remaining.toString() else "0")
            isEnabled = !completed
            setPadding(HccgUi.dp(this@ConsumableStockInReceiveActivity, 8), 0, HccgUi.dp(this@ConsumableStockInReceiveActivity, 8), 0)
            layoutParams = LinearLayout.LayoutParams(HccgUi.dp(this@ConsumableStockInReceiveActivity, 90), LinearLayout.LayoutParams.WRAP_CONTENT)
        }
        val info = TextView(this).apply {
            text = "要货 $requested / 已入库 $stocked / 剩余 $remaining"
            textSize = 12f
            setTextColor(0xFF616161.toInt())
        }

        val row = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(0, HccgUi.dp(this@ConsumableStockInReceiveActivity, 8), 0, HccgUi.dp(this@ConsumableStockInReceiveActivity, 8))
        }
        row.addView(checkBox)
        row.addView(info)
        row.addView(qtyEdit)

        rows.add(StockInRow(itemId, checkBox, qtyEdit))
        return row
    }

    private fun submit() {
        val lines = mutableListOf<Int>()
        val qtyObj = JSONObject()
        for (row in rows) {
            if (!row.checkBox.isChecked) continue
            val qty = row.qtyEdit.text?.toString()?.trim()?.toIntOrNull() ?: 0
            if (qty <= 0) continue
            lines.add(row.itemId)
            qtyObj.put(row.itemId.toString(), qty)
        }
        if (lines.isEmpty()) {
            Toast.makeText(this, "请至少勾选一行并填写大于 0 的本次入库量", Toast.LENGTH_LONG).show()
            return
        }

        val body = JSONObject().apply {
            put("lines", JSONArray(lines))
            put("qty", qtyObj)
            receiverSignature?.takeIf { it.isNotBlank() }?.let { put("receiver_signature_data", it) }
        }

        btnSubmit.isEnabled = false
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.submitConsumableStockIn(baseUrl, token, orderId, body.toString())
            }
            btnSubmit.isEnabled = true

            when (result.httpCode) {
                401 -> {
                    Toast.makeText(this@ConsumableStockInReceiveActivity, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                    finish()
                    return@launch
                }
                403 -> {
                    Toast.makeText(this@ConsumableStockInReceiveActivity, "当前账号无权登记到货", Toast.LENGTH_LONG).show()
                    return@launch
                }
            }

            if (HccgUi.isSuccess(result.body)) {
                Toast.makeText(this@ConsumableStockInReceiveActivity, "到货登记已提交", Toast.LENGTH_SHORT).show()
                finish()
            } else {
                Toast.makeText(
                    this@ConsumableStockInReceiveActivity,
                    HccgUi.errorMessageOf(result.body) ?: "提交失败（${result.httpCode}）",
                    Toast.LENGTH_LONG,
                ).show()
            }
        }
    }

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

    private data class StockInRow(val itemId: Int, val checkBox: CheckBox, val qtyEdit: EditText)
}

package com.grokability.snipeitmobile.ui

import android.content.Intent
import android.os.Bundle
import android.view.View
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.appbar.MaterialToolbar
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
 * P1：耗材入库列表（采购到货登记入口）。
 *
 * 只展示「可登记到货」的在途采购单（scope=stockin，未完结），不展示历史已完结单（D3=A）。
 * 卡片展示单号 / 申请人 / 状态 / 要货量 vs 已入库量；点击进入 P2 到货登记表单。
 */
class ConsumableStockInListActivity : AppCompatActivity() {

    private lateinit var session: ActiveSession
    private val baseUrl: String get() = session.baseUrl
    private val token: String get() = session.accessToken() ?: ""

    private lateinit var orderContainer: LinearLayout
    private lateinit var loading: ProgressBar
    private lateinit var swipeRefresh: SwipeRefreshLayout
    private var loaded = false

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_consumable_stockin_list)

        session = buildSession()

        findViewById<MaterialToolbar>(R.id.toolbar).setNavigationOnClickListener { finish() }
        orderContainer = findViewById(R.id.orderContainer)
        loading = findViewById(R.id.loading)
        swipeRefresh = findViewById(R.id.swipeRefresh)
        swipeRefresh.setOnRefreshListener { load() }

        load()
        loaded = true
    }

    /** 从到货登记返回后刷新列表（状态可能已变化）。 */
    override fun onResume() {
        super.onResume()
        if (loaded) {
            load()
        }
    }

    private fun load() {
        loading.visibility = View.VISIBLE
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.listConsumablePurchases(baseUrl, token, scope = "stockin")
            }

            loading.visibility = View.GONE
            swipeRefresh.isRefreshing = false

            when (result.httpCode) {
                401 -> {
                    Toast.makeText(this@ConsumableStockInListActivity, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                    finish()
                    return@launch
                }
                403 -> {
                    Toast.makeText(this@ConsumableStockInListActivity, "当前账号无权登记到货", Toast.LENGTH_LONG).show()
                    finish()
                    return@launch
                }
            }

            orderContainer.removeAllViews()
            HccgUi.rowsOf(result.body).forEach { orderContainer.addView(buildCard(it)) }

            if (orderContainer.childCount == 0) {
                orderContainer.addView(HccgUi.hint(this@ConsumableStockInListActivity, "暂无可登记到货的采购单"))
            }
        }
    }

    private fun buildCard(item: JSONObject): View {
        val id = item.optInt("id")
        val card = HccgUi.card(this)
        card.addView(HccgUi.title(this, HccgUi.jsonText(item, "form_no") ?: "#$id", HccgUi.jsonText(item, "status_label").orEmpty()))
        card.addView(HccgUi.sub(this, "申请人：${HccgUi.jsonText(item, "creator_name").orEmpty()}"))
        card.addView(
            HccgUi.sub(
                this,
                "要货量：${item.optInt("total_requested_qty", 0)}　已入库：${item.optInt("total_stocked_qty", 0)}　" +
                    "在途行数：${item.optInt("pending_items_count", 0)}",
            ),
        )
        HccgUi.jsonText(item, "submitted_at")?.let { card.addView(HccgUi.sub(this, "提交时间：$it")) }
        if (item.optBoolean("has_stockin_return")) {
            HccgUi.jsonText(item, "stockin_return_note")?.let {
                card.addView(HccgUi.sub(this, "上次退回：$it", 0xFFE65100.toInt()))
            }
        }

        card.setOnClickListener {
            startActivity(
                Intent(this, ConsumableStockInReceiveActivity::class.java)
                    .putExtra(ConsumableStockInReceiveActivity.EXTRA_ORDER_ID, id),
            )
        }
        return card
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
}

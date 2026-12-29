package com.grokability.snipeitmobile.ui

import android.content.Context
import android.content.Intent
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.fragment.app.Fragment
import androidx.lifecycle.lifecycleScope
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.grokability.snipeitmobile.R
import com.grokability.snipeitmobile.api.SnipeItApi
import com.grokability.snipeitmobile.auth.ActiveSession
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject

// 采购审批列表：展示待主管审批的采购单（scope=pending：submitted / stockin_submitted / discrepancy）。
// 在耗材审批枢纽（D1=B）的「采购审批」Tab 内嵌展示，也可由独立 Activity 宿主打开。
class ConsumablePurchaseApprovalFragment : Fragment() {

    private lateinit var session: ActiveSession
    private val baseUrl: String get() = session.baseUrl
    private val token: String get() = session.accessToken() ?: ""

    private lateinit var listContainer: LinearLayout
    private lateinit var loading: ProgressBar
    private lateinit var swipeRefresh: SwipeRefreshLayout
    private lateinit var subtitle: TextView
    private var loaded = false

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?,
    ): View = inflater.inflate(R.layout.fragment_hccg_list, container, false)

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        session = buildHccgSession(requireContext())
        subtitle = view.findViewById(R.id.subtitle)
        subtitle.text = "待我审批的采购单"
        listContainer = view.findViewById(R.id.listContainer)
        loading = view.findViewById(R.id.loading)
        swipeRefresh = view.findViewById(R.id.swipeRefresh)
        swipeRefresh.setOnRefreshListener { load() }
        load()
        loaded = true
    }

    // 从详情页返回后刷新（状态可能已变化，单据会离开待办）。
    override fun onResume() {
        super.onResume()
        if (loaded) {
            load()
        }
    }

    private fun load() {
        val ctx = context ?: return
        loading.visibility = View.VISIBLE
        viewLifecycleOwner.lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.listConsumablePurchases(baseUrl, token, scope = "pending")
            }
            if (!isAdded) {
                return@launch
            }
            loading.visibility = View.GONE
            swipeRefresh.isRefreshing = false

            when (result.httpCode) {
                401 -> {
                    Toast.makeText(ctx, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                    activity?.finish()
                    return@launch
                }
                403 -> {
                    Toast.makeText(ctx, "当前账号无权审批采购单", Toast.LENGTH_LONG).show()
                    activity?.finish()
                    return@launch
                }
            }

            listContainer.removeAllViews()
            HccgUi.rowsOf(result.body).forEach { listContainer.addView(buildCard(it, ctx)) }
            if (listContainer.childCount == 0) {
                listContainer.addView(HccgUi.hint(ctx, "暂无待审批的采购单"))
            }
        }
    }

    private fun buildCard(item: JSONObject, ctx: Context): View {
        val id = item.optInt("id")
        val card = HccgUi.card(ctx)
        card.addView(
            HccgUi.title(
                ctx,
                HccgUi.jsonText(item, "form_no") ?: "#$id",
                HccgUi.jsonText(item, "status_label").orEmpty(),
            ),
        )
        card.addView(
            HccgUi.sub(
                ctx,
                "申请人：${HccgUi.jsonText(item, "creator_name").orEmpty()}　要货量：${item.optInt("total_requested_qty", 0)}",
            ),
        )
        HccgUi.jsonText(item, "submitted_at")?.let { card.addView(HccgUi.sub(ctx, "提交时间：$it")) }
        if (item.optBoolean("has_pending_stockin")) {
            card.addView(HccgUi.sub(ctx, "含待审批的在途入库（${item.optInt("pending_items_count", 0)} 行）"))
        }
        card.setOnClickListener {
            startActivity(
                Intent(ctx, ConsumablePurchaseApprovalDetailActivity::class.java)
                    .putExtra(ConsumablePurchaseApprovalDetailActivity.EXTRA_ORDER_ID, id),
            )
        }
        return card
    }
}

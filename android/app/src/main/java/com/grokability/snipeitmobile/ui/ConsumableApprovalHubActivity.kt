package com.grokability.snipeitmobile.ui

import android.os.Bundle
import androidx.appcompat.app.AppCompatActivity
import androidx.fragment.app.Fragment
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.tabs.TabLayout
import com.grokability.snipeitmobile.R
import com.grokability.snipeitmobile.api.SnipeItApi
import org.json.JSONObject

// 耗材审批枢纽（D1=B）：Tabs 整合「领用审批」与「采购审批」。
//
// - Tab 0 领用审批：ConsumableRequisitionApprovalFragment（复刻现有 ConsumableApprovalActivity）
// - Tab 1 采购审批：ConsumablePurchaseApprovalFragment（HCCG 采购入库审批待办）
// 「领用审批」「采购审批」Tab 文案均带待办角标（pending-count.total），失败/无权限按 0 处理。
class ConsumableApprovalHubActivity : AppCompatActivity() {

    private val requisitionFragment = ConsumableRequisitionApprovalFragment()
    private val purchaseFragment = ConsumablePurchaseApprovalFragment()

    private lateinit var tabs: TabLayout
    private var active: Fragment? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_consumable_approval_hub)

        findViewById<MaterialToolbar>(R.id.toolbar).setNavigationOnClickListener { finish() }
        tabs = findViewById(R.id.tabs)
        tabs.addTab(tabs.newTab().setText("领用审批"))
        tabs.addTab(tabs.newTab().setText("采购审批"))
        tabs.addOnTabSelectedListener(object : TabLayout.OnTabSelectedListener {
            override fun onTabSelected(tab: TabLayout.Tab) {
                show(tab.position)
            }

            override fun onTabUnselected(tab: TabLayout.Tab) = Unit

            override fun onTabReselected(tab: TabLayout.Tab) = Unit
        })

        if (savedInstanceState == null) {
            supportFragmentManager.beginTransaction()
                .add(R.id.container, requisitionFragment)
                .commit()
            active = requisitionFragment
        }

        refreshPurchaseBadge()
        refreshRequestBadge()
    }

    override fun onResume() {
        super.onResume()
        // 从审批详情返回后，待办数量可能变化，刷新角标。
        refreshPurchaseBadge()
        refreshRequestBadge()
    }

    private fun show(position: Int) {
        val target = if (position == 0) requisitionFragment else purchaseFragment
        if (active === target) {
            return
        }
        val tx = supportFragmentManager.beginTransaction()
        active?.let { tx.hide(it) }
        if (target.isAdded) {
            tx.show(target)
        } else {
            tx.add(R.id.container, target)
        }
        tx.commit()
        active = target
    }

    private fun refreshPurchaseBadge() {
        val session = runCatching { buildHccgSession(this) }.getOrNull() ?: return
        Thread {
            try {
                val result = SnipeItApi.getConsumablePurchasePendingCount(session.baseUrl, session.accessToken() ?: "")
                val total = if (result.httpCode in 200..299) {
                    JSONObject(result.body ?: "{}").optJSONObject("payload")?.optInt("total") ?: 0
                } else {
                    0
                }
                runOnUiThread { BadgeDot.applyToTab(tabs.getTabAt(1), total) }
            } catch (ignored: Exception) {
                // 角标失败不影响主流程
            }
        }.start()
    }

    private fun refreshRequestBadge() {
        val session = runCatching { buildHccgSession(this) }.getOrNull() ?: return
        Thread {
            try {
                val result = SnipeItApi.getConsumableRequestPendingCount(session.baseUrl, session.accessToken() ?: "")
                val total = if (result.httpCode in 200..299) {
                    JSONObject(result.body ?: "{}").optJSONObject("payload")?.optInt("total") ?: 0
                } else {
                    0
                }
                runOnUiThread { BadgeDot.applyToTab(tabs.getTabAt(0), total) }
            } catch (ignored: Exception) {
                // 角标失败不影响主流程
            }
        }.start()
    }
}

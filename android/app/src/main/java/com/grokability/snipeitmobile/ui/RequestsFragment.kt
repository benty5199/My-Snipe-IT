package com.grokability.snipeitmobile.ui

import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.TextView
import android.widget.Toast
import androidx.fragment.app.Fragment
import com.google.android.material.button.MaterialButton
import com.google.android.material.tabs.TabLayout
import com.grokability.snipeitmobile.R

enum class RequestCategory(val label: String) {
    ASSET("资产"),
    ACCESSORY("配件"),
    CONSUMABLE("耗材"),
    COMPONENT("组件"),
}

/**
 * 申请页：按 资产/配件/耗材/组件 分类展示表单流程入口。
 *
 * 已移除「可申请资源列表 + 点条目直接提交」的快速申请通道，仅保留走
 * 申请-审批-签字-发放 流程的表单入口（资产申请、资产退还、耗材申请、耗材入库）。
 * 入口按钮在各分类页内纵向堆叠；配件/组件暂无对应表单，显示空状态。
 */
class RequestsFragment : Fragment() {

    private lateinit var tabs: TabLayout
    private lateinit var assetFormEntry: View
    private lateinit var consumableFormEntry: View
    private lateinit var emptyStateText: TextView
    private lateinit var btnAssetRequestForm: MaterialButton

    private var category: RequestCategory = RequestCategory.ASSET

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?,
    ): View = inflater.inflate(R.layout.fragment_requests, container, false)

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        tabs = view.findViewById(R.id.categoryTabs)
        assetFormEntry = view.findViewById(R.id.assetFormEntry)
        consumableFormEntry = view.findViewById(R.id.consumableFormEntry)
        emptyStateText = view.findViewById(R.id.emptyStateText)
        btnAssetRequestForm = view.findViewById(R.id.btnAssetRequestForm)

        RequestCategory.entries.forEach { entry ->
            tabs.addTab(tabs.newTab().setText(entry.label).setTag(entry))
        }

        btnAssetRequestForm.setOnClickListener {
            startActivity(android.content.Intent(requireContext(), AssetRequestFormActivity::class.java))
        }
        view.findViewById<View>(R.id.btnAssetReturnForm).setOnClickListener {
            startActivity(android.content.Intent(requireContext(), AssetReturnFormActivity::class.java))
        }
        view.findViewById<View>(R.id.btnConsumableRequestForm).setOnClickListener {
            startActivity(android.content.Intent(requireContext(), ConsumableRequestFormActivity::class.java))
        }
        view.findViewById<View>(R.id.btnConsumableStockIn).setOnClickListener {
            Toast.makeText(requireContext(), "耗材入库功能开发中", Toast.LENGTH_SHORT).show()
        }

        // 资产申请按钮显示待处理总数角标
        Thread {
            try {
                val s = (requireActivity() as com.grokability.snipeitmobile.MainActivity).activeSession()
                val r = com.grokability.snipeitmobile.api.SnipeItApi
                    .getAssetFormPendingCount(s.baseUrl, s.accessToken() ?: "")
                if (r.httpCode in 200..299) {
                    val total = org.json.JSONObject(r.body ?: "{}")
                        .optJSONObject("payload")?.optInt("total") ?: 0
                    if (total > 0) {
                        activity?.runOnUiThread {
                            btnAssetRequestForm.text = "资产申请（$total）"
                        }
                    }
                }
            } catch (ignored: Exception) {
                // 角标失败不影响主流程
            }
        }.start()

        tabs.addOnTabSelectedListener(object : TabLayout.OnTabSelectedListener {
            override fun onTabSelected(tab: TabLayout.Tab) {
                category = tab.tag as? RequestCategory ?: RequestCategory.ASSET
                updateCategoryUi()
            }

            override fun onTabUnselected(tab: TabLayout.Tab) = Unit

            override fun onTabReselected(tab: TabLayout.Tab) = Unit
        })

        // 默认资产分类
        updateCategoryUi()
    }

    /** 按当前分类显示对应表单入口或空状态。 */
    private fun updateCategoryUi() {
        val showAsset = category == RequestCategory.ASSET
        val showConsumable = category == RequestCategory.CONSUMABLE
        assetFormEntry.visibility = if (showAsset) View.VISIBLE else View.GONE
        consumableFormEntry.visibility = if (showConsumable) View.VISIBLE else View.GONE
        // 配件/组件等无对应表单的分类显示空状态
        emptyStateText.visibility =
            if (!showAsset && !showConsumable) View.VISIBLE else View.GONE
    }
}

package com.grokability.snipeitmobile.ui

import android.content.Intent
import android.os.Bundle
import android.text.InputType
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.ArrayAdapter
import android.widget.AutoCompleteTextView
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.fragment.app.Fragment
import androidx.lifecycle.lifecycleScope
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.button.MaterialButton
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.android.material.textfield.TextInputEditText
import com.google.android.material.textfield.TextInputLayout
import com.grokability.snipeitmobile.R
import com.grokability.snipeitmobile.api.SnipeItApi
import com.grokability.snipeitmobile.auth.ActiveSession
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject

// 领用审批列表（耗材申请单审批）Fragment 版。
//
// 忠实复刻 ConsumableApprovalActivity 的列表 / 分配 / 通过 / 退回 / 拒绝逻辑，
// 供耗材审批枢纽（D1=B）的「领用审批」Tab 内嵌使用；不修改原有 Activity，以保证现有入口零回归风险。
// （技术债：两份逻辑重复，后续可把 Activity 改造成该 Fragment 的宿主以消除重复。）
class ConsumableRequisitionApprovalFragment : Fragment() {

    private lateinit var session: ActiveSession
    private val baseUrl: String get() = session.baseUrl
    private val token: String get() = session.accessToken() ?: ""

    private lateinit var requestContainer: LinearLayout
    private lateinit var loading: ProgressBar
    private lateinit var swipeRefresh: SwipeRefreshLayout
    private var loaded = false

    /** 等待「通过」签字的申请单 id（原生签字画板返回后据此提交）。 */
    private var pendingApproveFormId = -1
    private val signLauncher = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
        val sig = result.data?.getStringExtra(SignatureActivity.EXTRA_SIGNATURE)
        val formId = pendingApproveFormId
        pendingApproveFormId = -1
        if (result.resultCode == android.app.Activity.RESULT_OK && !sig.isNullOrBlank() && formId > 0) {
            submit(formId, JSONObject().put("action", "approve").put("reviewer_signature_data", sig))
        }
    }

    private val consumables = mutableListOf<Triple<Int, String, Int>>()

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?,
    ): View = inflater.inflate(R.layout.fragment_hccg_list, container, false)

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        session = buildHccgSession(requireContext())

        view.findViewById<TextView>(R.id.subtitle).text = "待处理耗材申请单"
        requestContainer = view.findViewById(R.id.listContainer)
        loading = view.findViewById(R.id.loading)
        swipeRefresh = view.findViewById(R.id.swipeRefresh)
        swipeRefresh.setOnRefreshListener { load() }

        load()
        loaded = true
    }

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
                SnipeItApi.listConsumablePending(baseUrl, token)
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
                    Toast.makeText(ctx, "当前账号无权审批", Toast.LENGTH_LONG).show()
                    activity?.finish()
                    return@launch
                }
            }

            requestContainer.removeAllViews()
            rowsOf(result.body).forEach { requestContainer.addView(buildCard(it)) }
            if (requestContainer.childCount == 0) {
                requestContainer.addView(hint("暂无待处理耗材申请单"))
            }
        }
    }

    private fun buildCard(item: JSONObject): View {
        val id = item.optInt("id")
        val status = jsonText(item, "status").orEmpty()
        val applicant = item.optJSONObject("applicant")
        val category = item.optJSONObject("requested_category")
        val assigned = item.optJSONObject("assigned")

        val card = card()
        card.addView(title(jsonText(item, "form_no") ?: "#$id", jsonText(item, "status_label").orEmpty()))
        card.addView(sub("申请人：${jsonText(applicant, "name").orEmpty()} / ${jsonText(applicant, "employee_number").orEmpty()}"))
        card.addView(sub("部门：${jsonText(applicant, "department").orEmpty()}　申请耗材类型：${jsonText(category, "name").orEmpty()}"))
        card.addView(sub("申请数量：${item.optInt("requested_quantity", 0)}"))
        card.addView(sub("回收数量：${item.optInt("recycle_quantity", 0)}"))
        card.addView(sub("提交时间：${jsonText(item, "created_at").orEmpty()}"))
        if (assigned != null) {
            card.addView(sub("已分配：${jsonText(assigned, "consumable_name").orEmpty()} × ${assigned.optInt("quantity", 0)}"))
        }
        jsonText(item, "review_note")?.let { card.addView(sub("管理员意见：$it", 0xFFD32F2F.toInt())) }
        if (item.optBoolean("reviewer_has_signature", false)) {
            card.addView(sub("✓ 管理员已签字，可直接通过", 0xFF388E3C.toInt()))
        }

        val actions = actionRow()
        when (status) {
            "submitted" -> actions.addView(actionButton("查看") {
                submit(id, JSONObject().put("action", "view"))
            })

            "viewed" -> actions.addView(actionButton("分配") {
                showAssignDialog(id, category?.optInt("id", -1) ?: -1)
            })

            "signed" -> actions.addView(actionButton("通过") {
                // 管理员电子签字为通过的强制前置：
                // 已在 Web 扫码签字（列表返回 reviewer_has_signature=true）则直接通过；
                // 否则唤起原生签字画板，签名随 approve 提交，由后端校验。
                if (item.optBoolean("reviewer_has_signature", false)) {
                    submit(id, JSONObject().put("action", "approve"))
                } else {
                    pendingApproveFormId = id
                    signLauncher.launch(Intent(requireContext(), SignatureActivity::class.java))
                }
            })
        }
        actions.addView(actionButton("退回") {
            showNoteDialog("退回意见") { note ->
                submit(id, JSONObject().put("action", "return").put("review_note", note))
            }
        })
        actions.addView(actionButton("拒绝") {
            showNoteDialog("拒绝原因") { note ->
                submit(id, JSONObject().put("action", "reject").put("review_note", note))
            }
        })
        card.addView(actions)

        card.setOnClickListener {
            startActivity(
                Intent(requireContext(), ConsumableRequestFormActivity::class.java)
                    .putExtra(ConsumableRequestFormActivity.EXTRA_FORM_ID, id),
            )
        }

        return card
    }

    private fun showAssignDialog(formId: Int, categoryId: Int) {
        val ctx = context ?: return
        viewLifecycleOwner.lifecycleScope.launch {
            if (consumables.isEmpty()) {
                val result = withContext(Dispatchers.IO) {
                    SnipeItApi.getConsumableRequestFormOptions(baseUrl, token)
                }
                if (!isAdded) {
                    return@launch
                }
                if (result.httpCode == 401) {
                    Toast.makeText(ctx, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                    activity?.finish()
                    return@launch
                }

                val payload = payloadOf(result.body)
                val rows = payload?.optJSONArray("consumables")
                if (rows != null) {
                    for (i in 0 until rows.length()) {
                        val consumable = rows.optJSONObject(i) ?: continue
                        consumables.add(
                            Triple(
                                consumable.optInt("id"),
                                consumable.optString("name"),
                                consumable.optInt("category_id", -1),
                            ),
                        )
                    }
                }

                if (consumables.isEmpty()) {
                    Toast.makeText(ctx, "暂无可分配的耗材型号", Toast.LENGTH_LONG).show()
                    return@launch
                }
            }

            renderAssignDialog(formId, categoryId)
        }
    }

    private fun renderAssignDialog(formId: Int, categoryId: Int) {
        val ctx = context ?: return
        val filtered = consumables.filter { it.third == categoryId }
        if (filtered.isEmpty()) {
            Toast.makeText(ctx, "该申请耗材类型下暂无可分配的耗材", Toast.LENGTH_LONG).show()
            return
        }
        val container = LinearLayout(ctx).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 16, 48, 0)
        }

        val consumableInput = AutoCompleteTextView(ctx).apply {
            inputType = InputType.TYPE_NULL
            hint = "耗材型号"
            setAdapter(
                ArrayAdapter(
                    ctx,
                    android.R.layout.simple_list_item_1,
                    filtered.map { it.second },
                ),
            )
            setOnClickListener { showDropDown() }
        }
        var selectedConsumableId = -1
        consumableInput.setOnItemClickListener { _, _, position, _ ->
            selectedConsumableId = filtered.getOrNull(position)?.first ?: -1
        }
        container.addView(wrapInput("耗材型号", consumableInput))

        val quantityInput = TextInputEditText(ctx).apply {
            inputType = InputType.TYPE_CLASS_NUMBER
            hint = "分配数量"
        }
        container.addView(wrapInput("分配数量", quantityInput))

        val noteInput = TextInputEditText(ctx).apply {
            hint = "补充说明（非标准信息）"
            inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_MULTI_LINE
            minLines = 3
            gravity = android.view.Gravity.TOP or android.view.Gravity.START
        }
        container.addView(wrapInput("补充说明（非标准信息）", noteInput))

        val errorText = TextView(ctx).apply {
            setTextColor(0xFFD32F2F.toInt())
            textSize = 13f
            visibility = View.GONE
        }
        container.addView(errorText)

        val dialog = MaterialAlertDialogBuilder(ctx)
            .setTitle("分配耗材（申请 #$formId）")
            .setView(container)
            .setNegativeButton("取消", null)
            .setPositiveButton("保存分配", null)
            .create()

        dialog.setOnShowListener {
            dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                if (selectedConsumableId <= 0) {
                    errorText.text = "请选择耗材型号"
                    errorText.visibility = View.VISIBLE
                    return@setOnClickListener
                }
                val quantity = quantityInput.text?.toString()?.trim()?.toIntOrNull()
                if (quantity == null || quantity <= 0) {
                    errorText.text = "分配数量必须大于 0"
                    errorText.visibility = View.VISIBLE
                    return@setOnClickListener
                }

                dialog.getButton(AlertDialog.BUTTON_POSITIVE).isEnabled = false
                val body = JSONObject().apply {
                    put("action", "assign")
                    put("assigned_consumable_id", selectedConsumableId)
                    put("assigned_quantity", quantity)
                    val note = noteInput.text?.toString()?.trim().orEmpty()
                    if (note.isNotBlank()) {
                        put("extra_note", note)
                    }
                }

                val actCtx = context
                viewLifecycleOwner.lifecycleScope.launch {
                    val result = withContext(Dispatchers.IO) {
                        SnipeItApi.reviewConsumableRequestForm(baseUrl, token, formId, body.toString())
                    }
                    if (!isAdded) {
                        return@launch
                    }
                    if (result.httpCode == 401) {
                        dialog.dismiss()
                        if (actCtx != null) {
                            Toast.makeText(actCtx, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                        }
                        activity?.finish()
                        return@launch
                    }

                    if (result.httpCode in 200..299) {
                        dialog.dismiss()
                        if (actCtx != null) {
                            Toast.makeText(actCtx, "操作完成", Toast.LENGTH_SHORT).show()
                        }
                        load()
                    } else {
                        dialog.getButton(AlertDialog.BUTTON_POSITIVE).isEnabled = true
                        errorText.text = messageOf(result.body) ?: "操作失败（${result.httpCode}）"
                        errorText.visibility = View.VISIBLE
                    }
                }
            }
        }

        dialog.show()
    }

    private fun wrapInput(hintText: String, input: View): TextInputLayout =
        TextInputLayout(requireContext()).apply {
            hint = hintText
            addView(
                input,
                LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.MATCH_PARENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                ),
            )
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT,
            ).apply { bottomMargin = 8.dp() }
        }

    private fun showNoteDialog(title: String, onConfirm: (String) -> Unit) {
        val ctx = context ?: return
        val input = TextInputEditText(ctx).apply { hint = "请填写$title" }
        val wrapper = LinearLayout(ctx).apply {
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

        MaterialAlertDialogBuilder(ctx)
            .setTitle(title)
            .setView(wrapper)
            .setNegativeButton("取消", null)
            .setPositiveButton("确定") { _, _ -> onConfirm(input.text?.toString()?.trim().orEmpty()) }
            .show()
    }

    private fun submit(id: Int, body: JSONObject) {
        val ctx = context ?: return
        viewLifecycleOwner.lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.reviewConsumableRequestForm(baseUrl, token, id, body.toString())
            }
            if (!isAdded) {
                return@launch
            }

            when (result.httpCode) {
                401 -> {
                    Toast.makeText(ctx, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
                    activity?.finish()
                    return@launch
                }
                403 -> {
                    Toast.makeText(ctx, "当前账号无权审批", Toast.LENGTH_LONG).show()
                    activity?.finish()
                    return@launch
                }
            }

            if (result.httpCode in 200..299) {
                Toast.makeText(ctx, "操作完成", Toast.LENGTH_SHORT).show()
                load()
            } else {
                Toast.makeText(ctx, messageOf(result.body) ?: "操作失败（${result.httpCode}）", Toast.LENGTH_LONG).show()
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

    private fun payloadOf(body: String?): JSONObject? {
        if (body.isNullOrBlank()) return null
        return runCatching { JSONObject(body).optJSONObject("payload") }.getOrNull()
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

    private fun card(): LinearLayout = LinearLayout(requireContext()).apply {
        orientation = LinearLayout.VERTICAL
        setPadding(24, 20, 24, 20)
        setBackgroundColor(0xFFFFFFFF.toInt())
        layoutParams = LinearLayout.LayoutParams(
            LinearLayout.LayoutParams.MATCH_PARENT,
            LinearLayout.LayoutParams.WRAP_CONTENT,
        ).apply { bottomMargin = 12 }
    }

    private fun title(left: String, statusLabel: String): TextView = TextView(requireContext()).apply {
        text = if (statusLabel.isBlank()) left else "$left · $statusLabel"
        textSize = 15f
        setTextColor(0xFF212121.toInt())
    }

    private fun sub(text: String, color: Int = 0xFF616161.toInt()): TextView = TextView(requireContext()).apply {
        this.text = text
        textSize = 13f
        setTextColor(color)
        setPadding(0, 6, 0, 0)
    }

    private fun hint(text: String): TextView = TextView(requireContext()).apply {
        this.text = text
        textSize = 13f
        gravity = android.view.Gravity.CENTER
        setTextColor(0xFF9E9E9E.toInt())
        setPadding(0, 24, 0, 24)
    }

    private fun actionRow(): LinearLayout = LinearLayout(requireContext()).apply {
        orientation = LinearLayout.HORIZONTAL
        setPadding(0, 12, 0, 0)
    }

    private fun actionButton(text: String, onClick: () -> Unit): MaterialButton =
        MaterialButton(requireContext(), null, com.google.android.material.R.attr.materialButtonOutlinedStyle).apply {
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

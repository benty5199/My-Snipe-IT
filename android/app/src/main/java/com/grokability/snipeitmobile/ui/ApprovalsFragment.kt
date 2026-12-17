package com.grokability.snipeitmobile.ui

import android.app.Application
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.fragment.app.Fragment
import androidx.fragment.app.viewModels
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.lifecycleScope
import androidx.lifecycle.repeatOnLifecycle
import androidx.lifecycle.viewModelScope
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.android.material.textfield.TextInputEditText
import com.grokability.snipeitmobile.R
import com.grokability.snipeitmobile.api.SnipeItApi
import com.grokability.snipeitmobile.auth.AuthStateStorage
import com.grokability.snipeitmobile.auth.BaseUrlValidator
import com.grokability.snipeitmobile.auth.ServerProfileStorage
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject

data class PendingRequest(
    val id: Int,
    val type: String,
    val resourceName: String,
    val requestedBy: String,
    val requestedAt: String,
)

sealed interface ApprovalsUiState {
    data object Loading : ApprovalsUiState
    data class Content(val items: List<PendingRequest>) : ApprovalsUiState
    data class Empty(val message: String) : ApprovalsUiState
    data class Error(val message: String) : ApprovalsUiState
}

data class SubmitOutcome(val success: Boolean, val message: String)

/**
 * 审批页的数据与网络逻辑：拉取待处理申请并执行发放或拒绝。
 */
class ApprovalsViewModel(app: Application) : AndroidViewModel(app) {
    private val authStateStorage = AuthStateStorage(app)
    private val serverProfileStorage = ServerProfileStorage(app)

    private val _state = MutableStateFlow<ApprovalsUiState>(ApprovalsUiState.Loading)
    val state: StateFlow<ApprovalsUiState> = _state.asStateFlow()

    fun load() {
        _state.value = ApprovalsUiState.Loading
        viewModelScope.launch {
            val token = accessToken()
            if (token.isNullOrBlank()) {
                _state.value = ApprovalsUiState.Error("登录已失效，请重新登录")
                return@launch
            }
            val baseUrl = baseUrl()
            if (!BaseUrlValidator.isValid(baseUrl)) {
                _state.value = ApprovalsUiState.Error("服务器地址无效")
                return@launch
            }

            val result = withContext(Dispatchers.IO) {
                runCatching { SnipeItApi.listRequests(baseUrl, token, offset = 0, limit = 50) }.getOrNull()
            }

            _state.value = when {
                result == null -> ApprovalsUiState.Error("网络或证书错误")
                result.httpCode == 401 -> ApprovalsUiState.Error("登录已失效，请重新登录")
                result.httpCode == 403 -> ApprovalsUiState.Error("当前账号无审批权限")
                result.httpCode !in 200..299 -> ApprovalsUiState.Error("加载失败（HTTP ${result.httpCode}）")
                else -> {
                    val items = parsePending(result.body)
                    if (items.isEmpty()) {
                        ApprovalsUiState.Empty("暂无待处理的申请")
                    } else {
                        ApprovalsUiState.Content(items)
                    }
                }
            }
        }
    }

    suspend fun decide(request: PendingRequest, approve: Boolean, note: String): SubmitOutcome {
        val token = accessToken()
        val baseUrl = baseUrl()
        if (token.isNullOrBlank()) {
            return SubmitOutcome(false, "登录已失效，请重新登录")
        }

        val result = withContext(Dispatchers.IO) {
            runCatching {
                if (approve) {
                    SnipeItApi.fulfillCheckoutRequest(baseUrl, token, request.id, note.ifBlank { null })
                } else {
                    SnipeItApi.rejectCheckoutRequest(baseUrl, token, request.id, note)
                }
            }.getOrNull()
        } ?: return SubmitOutcome(false, "网络或证书错误")

        return if (result.httpCode in 200..299) {
            SubmitOutcome(true, if (approve) "已发放" else "已拒绝")
        } else {
            val fallback = if (approve) "发放失败（HTTP ${result.httpCode}）" else "拒绝失败（HTTP ${result.httpCode}）"
            SubmitOutcome(false, extractMessage(result.body) ?: fallback)
        }
    }

    private fun parsePending(body: String?): List<PendingRequest> {
        if (body.isNullOrBlank()) {
            return emptyList()
        }
        val rows = runCatching { JSONObject(body).optJSONArray("rows") }.getOrNull() ?: return emptyList()
        val items = mutableListOf<PendingRequest>()
        for (index in 0 until rows.length()) {
            val row = rows.optJSONObject(index) ?: continue
            val id = row.optInt("id", -1)
            if (id <= 0) {
                continue
            }
            val state = row.optJSONObject("state")?.optString("value").orEmpty()
            if (state != "pending") {
                continue
            }
            val requestable = row.optJSONObject("requestable")
            val type = requestable?.optString("type").orEmpty()
            val name = requestable?.optString("name").orEmpty()
            val requestedBy = row.optJSONObject("requested_by")?.optString("name").orEmpty()
            val requestedAt = row.optJSONObject("created_at")?.optString("datetime").orEmpty()
            items.add(
                PendingRequest(
                    id = id,
                    type = typeLabel(type),
                    resourceName = clean(name).ifBlank { "资源申请" },
                    requestedBy = clean(requestedBy),
                    requestedAt = clean(requestedAt),
                ),
            )
        }
        return items
    }

    private fun typeLabel(raw: String): String = when (raw.substringAfterLast('\\').lowercase()) {
        "asset" -> "资产"
        "accessory" -> "配件"
        "consumable" -> "耗材"
        "component" -> "组件"
        "license" -> "授权"
        else -> "申请"
    }

    private fun clean(raw: String?): String = if (raw.isNullOrBlank() || raw == "null") "" else raw

    private fun extractMessage(body: String?): String? {
        if (body.isNullOrBlank()) {
            return null
        }
        return runCatching {
            val messages = JSONObject(body).opt("messages")
            when (messages) {
                is String -> messages
                is JSONObject -> messages.optString("message").ifBlank { null }
                else -> null
            }
        }.getOrNull()?.takeIf { it.isNotBlank() }
    }

    private fun accessToken(): String? {
        return authStateStorage.load(serverProfileStorage.getActiveProfile())?.accessToken
    }

    private fun baseUrl(): String {
        return serverProfileStorage.getBaseUrl(serverProfileStorage.getActiveProfile())
    }
}

class PendingRequestAdapter(
    private val onFulfill: (PendingRequest) -> Unit,
    private val onReject: (PendingRequest) -> Unit,
) : RecyclerView.Adapter<PendingRequestAdapter.Holder>() {
    private val items = mutableListOf<PendingRequest>()

    fun submit(list: List<PendingRequest>) {
        items.clear()
        items.addAll(list)
        notifyDataSetChanged()
    }

    override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder {
        val view = LayoutInflater.from(parent.context).inflate(R.layout.item_pending_request, parent, false)
        return Holder(view, onFulfill, onReject)
    }

    override fun onBindViewHolder(holder: Holder, position: Int) {
        holder.bind(items[position])
    }

    override fun getItemCount(): Int = items.size

    class Holder(
        view: View,
        private val onFulfill: (PendingRequest) -> Unit,
        private val onReject: (PendingRequest) -> Unit,
    ) : RecyclerView.ViewHolder(view) {
        private val title: TextView = view.findViewById(R.id.titleText)
        private val subtitle: TextView = view.findViewById(R.id.subtitleText)
        private var current: PendingRequest? = null

        init {
            view.findViewById<View>(R.id.fulfillButton).setOnClickListener { current?.let(onFulfill) }
            view.findViewById<View>(R.id.rejectButton).setOnClickListener { current?.let(onReject) }
        }

        fun bind(item: PendingRequest) {
            current = item
            title.text = "申请 #${item.id} · ${item.type}"
            subtitle.text = buildString {
                append(item.resourceName)
                if (item.requestedBy.isNotBlank()) {
                    append(" · 申请人 ").append(item.requestedBy)
                }
                if (item.requestedAt.isNotBlank()) {
                    append(" · ").append(item.requestedAt)
                }
            }
        }
    }
}

/**
 * 审批页：展示待处理申请并支持发放或拒绝，操作前二次确认。
 */
class ApprovalsFragment : Fragment() {
    private val viewModel: ApprovalsViewModel by viewModels()

    private lateinit var swipeRefresh: SwipeRefreshLayout
    private lateinit var list: RecyclerView
    private lateinit var loading: ProgressBar
    private lateinit var emptyText: TextView
    private lateinit var adapter: PendingRequestAdapter

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?,
    ): View = inflater.inflate(R.layout.fragment_approvals, container, false)

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        swipeRefresh = view.findViewById(R.id.swipeRefresh)
        list = view.findViewById(R.id.approvalsList)
        loading = view.findViewById(R.id.loading)
        emptyText = view.findViewById(R.id.emptyText)

        adapter = PendingRequestAdapter(
            onFulfill = { request -> showDecisionDialog(request, approve = true) },
            onReject = { request -> showDecisionDialog(request, approve = false) },
        )
        list.layoutManager = LinearLayoutManager(requireContext())
        list.adapter = adapter

        swipeRefresh.setOnRefreshListener { viewModel.load() }

        // 审批分类入口：资产 / 配件 / 耗材 / 组件
        view.findViewById<View>(R.id.btnApprovalAssets).setOnClickListener {
            startActivity(android.content.Intent(requireContext(), AssetApprovalActivity::class.java))
        }
        view.findViewById<View>(R.id.btnApprovalAccessories).setOnClickListener {
            startActivity(PlaceholderApprovalActivity.intent(requireContext(), "配件"))
        }
        view.findViewById<View>(R.id.btnApprovalConsumables).setOnClickListener {
            startActivity(android.content.Intent(requireContext(), ConsumableApprovalActivity::class.java))
        }
        view.findViewById<View>(R.id.btnApprovalComponents).setOnClickListener {
            startActivity(PlaceholderApprovalActivity.intent(requireContext(), "组件"))
        }

        viewLifecycleOwner.lifecycleScope.launch {
            viewLifecycleOwner.repeatOnLifecycle(Lifecycle.State.STARTED) {
                viewModel.state.collect { render(it) }
            }
        }

        viewModel.load()
    }

    private fun render(state: ApprovalsUiState) {
        swipeRefresh.isRefreshing = false
        when (state) {
            is ApprovalsUiState.Loading -> {
                loading.visibility = View.VISIBLE
                emptyText.visibility = View.GONE
                list.visibility = View.GONE
            }

            is ApprovalsUiState.Content -> {
                loading.visibility = View.GONE
                emptyText.visibility = View.GONE
                list.visibility = View.VISIBLE
                adapter.submit(state.items)
            }

            is ApprovalsUiState.Empty -> {
                loading.visibility = View.GONE
                list.visibility = View.GONE
                emptyText.visibility = View.VISIBLE
                emptyText.text = state.message
            }

            is ApprovalsUiState.Error -> {
                loading.visibility = View.GONE
                list.visibility = View.GONE
                emptyText.visibility = View.VISIBLE
                emptyText.text = state.message
            }
        }
    }

    private fun showDecisionDialog(request: PendingRequest, approve: Boolean) {
        val content = layoutInflater.inflate(R.layout.dialog_decision, null)
        val noteEdit = content.findViewById<TextInputEditText>(R.id.noteEdit)
        val errorText = content.findViewById<TextView>(R.id.errorText)
        val title = if (approve) "发放申请 #${request.id}" else "拒绝申请 #${request.id}"

        val dialog = MaterialAlertDialogBuilder(requireContext())
            .setTitle(title)
            .setMessage("${request.resourceName}${if (request.requestedBy.isNotBlank()) " · 申请人 ${request.requestedBy}" else ""}")
            .setView(content)
            .setNegativeButton("取消", null)
            .setPositiveButton(if (approve) "确认发放" else "确认拒绝", null)
            .create()

        dialog.setOnShowListener {
            dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                val note = noteEdit.text?.toString()?.trim().orEmpty()
                if (!approve && note.isBlank()) {
                    errorText.text = "拒绝时必须填写理由"
                    errorText.visibility = View.VISIBLE
                    return@setOnClickListener
                }

                dialog.getButton(AlertDialog.BUTTON_POSITIVE).isEnabled = false
                viewLifecycleOwner.lifecycleScope.launch {
                    val outcome = viewModel.decide(request, approve, note)
                    if (!isAdded) {
                        return@launch
                    }
                    if (outcome.success) {
                        dialog.dismiss()
                        Toast.makeText(requireContext(), outcome.message, Toast.LENGTH_SHORT).show()
                        viewModel.load()
                    } else {
                        dialog.getButton(AlertDialog.BUTTON_POSITIVE).isEnabled = true
                        errorText.text = outcome.message
                        errorText.visibility = View.VISIBLE
                    }
                }
            }
        }

        dialog.show()
    }
}

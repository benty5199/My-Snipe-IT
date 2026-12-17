package com.grokability.snipeitmobile.ui

import android.Manifest
import android.app.Activity
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.ArrayAdapter
import android.widget.Spinner
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.core.content.ContextCompat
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
import com.google.android.material.button.MaterialButton
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.android.material.textfield.TextInputEditText
import com.google.zxing.integration.android.IntentIntegrator
import com.grokability.snipeitmobile.MainActivity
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

// ---- 数据模型 ----

data class Option(val id: Int, val name: String)

data class AssetHit(
    val id: Int,
    val name: String,
    val assetTag: String?,
    val serial: String?,
    val statusLabel: String?,
    val location: String?,
    val assignedTo: String?,
    val lastAuditDate: String?,
)

data class PendingSubmission(
    val id: Int,
    val scanKind: String,
    val scanValue: String,
    val assetTag: String?,
    val serial: String?,
    val proposedName: String?,
    val proposedNotes: String?,
    val submittedBy: String?,
    val modelName: String?,
    val statusName: String?,
    val createdAt: String?,
)

data class InventoryUiState(
    val canAudit: Boolean = false,
    val canReview: Boolean = false,
    val loadingCapabilities: Boolean = false,
    val capabilitiesError: String? = null,
    val submissions: List<PendingSubmission> = emptyList(),
    val submissionsLoading: Boolean = false,
    val submissionsError: String? = null,
)

sealed interface LookupResult {
    data class Found(val asset: AssetHit) : LookupResult
    data class NotFound(val value: String) : LookupResult
    data class Error(val message: String) : LookupResult
}

data class Outcome(val success: Boolean, val message: String)

// ---- JSON 解析（统一兜底多种响应形态） ----

private fun clean(raw: String?): String? {
    if (raw == null) return null
    return if (raw == "null" || raw.isBlank()) null else raw
}

private fun objName(obj: JSONObject?, key: String): String? {
    if (obj == null || !obj.has(key) || obj.isNull(key)) return null
    val child = obj.optJSONObject(key)
    if (child != null) return clean(child.optString("name", null))
    return clean(obj.optString(key, null))
}

private fun formattedDate(obj: JSONObject, key: String): String? {
    if (!obj.has(key) || obj.isNull(key)) return null
    val child = obj.optJSONObject(key)
    if (child != null) {
        return clean(child.optString("formatted", null))
            ?: clean(child.optString("datetime", null))
    }
    return clean(obj.optString(key, null))
}

/** bytag 单条 / payload 包裹 / {rows} 三种形态统一取首个含 id 的资产；未命中返回 null */
private fun extractFirstAsset(body: String?): AssetHit? {
    if (body.isNullOrBlank()) return null
    val json = try {
        JSONObject(body)
    } catch (e: Exception) {
        return null
    }
    if (json.optString("status") == "error" && !json.has("payload")) return null
    val candidates = mutableListOf<JSONObject>()
    json.optJSONArray("rows")?.let { rows ->
        for (i in 0 until rows.length()) rows.optJSONObject(i)?.let { candidates.add(it) }
    }
    json.optJSONObject("payload")?.let { candidates.add(it) }
    if (json.has("id")) candidates.add(json)
    val asset = candidates.firstOrNull { it.has("id") && !it.isNull("id") } ?: return null
    return AssetHit(
        id = asset.getInt("id"),
        name = clean(asset.optString("name", null)) ?: "未命名资产",
        assetTag = clean(asset.optString("asset_tag", null)),
        serial = clean(asset.optString("serial", null)),
        statusLabel = objName(asset, "status_label") ?: clean(asset.optString("status", null)),
        location = objName(asset, "location"),
        assignedTo = objName(asset, "assigned_to"),
        lastAuditDate = formattedDate(asset, "last_audit_date"),
    )
}

private fun parseCapabilities(body: String?): Pair<Boolean, Boolean> {
    if (body.isNullOrBlank()) return false to false
    val json = try {
        JSONObject(body)
    } catch (e: Exception) {
        return false to false
    }
    // formatStandardApiResponse 把数据包在 payload 下，兜底读顶层
    val data = json.optJSONObject("payload") ?: json
    return data.optBoolean("audit", false) to data.optBoolean("asset_creation_review", false)
}

private fun parseSubmissions(body: String?): List<PendingSubmission> {
    if (body.isNullOrBlank()) return emptyList()
    val json = try {
        JSONObject(body)
    } catch (e: Exception) {
        return emptyList()
    }
    val data = json.optJSONObject("payload") ?: json
    val rows = data.optJSONArray("rows") ?: return emptyList()
    val out = mutableListOf<PendingSubmission>()
    for (i in 0 until rows.length()) {
        val r = rows.optJSONObject(i) ?: continue
        val scan = r.optJSONObject("scan")
        val proposed = r.optJSONObject("proposed_fields")
        out.add(
            PendingSubmission(
                id = r.optInt("id", -1),
                scanKind = clean(scan?.optString("kind", null)) ?: "asset_tag",
                scanValue = clean(scan?.optString("value", null)) ?: "",
                assetTag = clean(r.optString("asset_tag", null)),
                serial = clean(r.optString("serial", null)),
                proposedName = proposed?.let { clean(it.optString("name", null)) },
                proposedNotes = proposed?.let { clean(it.optString("notes", null)) },
                submittedBy = objName(r, "submitter"),
                modelName = objName(r, "model"),
                statusName = objName(r, "statuslabel"),
                createdAt = formattedDate(r, "created_at"),
            ),
        )
    }
    return out
}

private fun parseOptions(body: String?): List<Option> {
    if (body.isNullOrBlank()) return emptyList()
    val json = try {
        JSONObject(body)
    } catch (e: Exception) {
        return emptyList()
    }
    val data = json.optJSONObject("payload") ?: json
    val rows = data.optJSONArray("rows") ?: return emptyList()
    val out = mutableListOf<Option>()
    for (i in 0 until rows.length()) {
        val r = rows.optJSONObject(i) ?: continue
        val id = r.optInt("id", -1)
        if (id <= 0) continue
        out.add(Option(id, clean(r.optString("name", null)) ?: "#$id"))
    }
    return out
}

private fun mapError(code: Int): String = when (code) {
    401 -> "登录已失效，请重新登录"
    403 -> "当前账号无权执行该操作"
    0 -> "网络连接失败或证书不受信任"
    else -> "请求失败（HTTP $code）"
}

// ---- ViewModel ----

class InventoryViewModel(app: android.app.Application) : AndroidViewModel(app) {
    private val _state = MutableStateFlow(InventoryUiState())
    val state: StateFlow<InventoryUiState> = _state.asStateFlow()

    fun loadCapabilities(baseUrl: String, token: String) {
        viewModelScope.launch {
            _state.value = _state.value.copy(loadingCapabilities = true, capabilitiesError = null)
            val result = withContext(Dispatchers.IO) {
                runCatching {
                    val r = SnipeItApi.getCapabilities(baseUrl, token)
                    val caps = if (r.httpCode == 200) parseCapabilities(r.body) else (false to false)
                    val err = when (r.httpCode) {
                        200 -> null
                        401 -> "登录已失效，请重新登录"
                        403 -> "当前账号无权盘点"
                        else -> mapError(r.httpCode)
                    }
                    Triple(caps.first, caps.second, err)
                }.getOrElse { Triple(false, false, mapError(0)) }
            }
            _state.value = _state.value.copy(
                loadingCapabilities = false,
                canAudit = result.first,
                canReview = result.second,
                capabilitiesError = result.third,
            )
            if (result.second) loadSubmissions(baseUrl, token)
        }
    }

    fun loadSubmissions(baseUrl: String, token: String) {
        viewModelScope.launch {
            _state.value = _state.value.copy(submissionsLoading = true, submissionsError = null)
            val result = withContext(Dispatchers.IO) {
                runCatching {
                    val r = SnipeItApi.listSubmissions(baseUrl, token, "pending")
                    when (r.httpCode) {
                        200 -> parseSubmissions(r.body) to null
                        401 -> emptyList<PendingSubmission>() to "登录已失效，请重新登录"
                        403 -> emptyList<PendingSubmission>() to "当前账号无权审核草稿"
                        else -> emptyList<PendingSubmission>() to mapError(r.httpCode)
                    }
                }.getOrElse { emptyList<PendingSubmission>() to mapError(0) }
            }
            _state.value = _state.value.copy(
                submissionsLoading = false,
                submissions = result.first,
                submissionsError = result.second,
            )
        }
    }

    suspend fun lookup(baseUrl: String, token: String, value: String): LookupResult = withContext(Dispatchers.IO) {
        runCatching {
            var found: AssetHit? = null
            val r1 = SnipeItApi.getAssetByTag(baseUrl, token, value)
            if (r1.httpCode == 200) found = extractFirstAsset(r1.body)
            var lastCode = r1.httpCode
            if (found == null) {
                val r2 = SnipeItApi.getAssetBySerial(baseUrl, token, value)
                lastCode = r2.httpCode
                if (r2.httpCode == 200) found = extractFirstAsset(r2.body)
            }
            when {
                found != null -> LookupResult.Found(found)
                r1.httpCode == 401 || lastCode == 401 -> LookupResult.Error("登录已失效，请重新登录")
                r1.httpCode == 403 || lastCode == 403 -> LookupResult.Error("当前账号无权查看资产")
                else -> LookupResult.NotFound(value)
            }
        }.getOrElse { LookupResult.Error(mapError(0)) }
    }

    suspend fun audit(baseUrl: String, token: String, assetId: Int, note: String?): Outcome = withContext(Dispatchers.IO) {
        runCatching {
            val r = SnipeItApi.auditAsset(baseUrl, token, assetId, note)
            when (r.httpCode) {
                200 -> Outcome(true, "盘点成功")
                401 -> Outcome(false, "登录已失效，请重新登录")
                403 -> Outcome(false, "当前账号无权盘点")
                422 -> Outcome(false, "参数校验失败")
                else -> Outcome(false, mapError(r.httpCode))
            }
        }.getOrElse { Outcome(false, mapError(0)) }
    }

    suspend fun submitDraft(
        baseUrl: String,
        token: String,
        scanKind: String,
        scanValue: String,
        assetTag: String,
        modelId: Int,
        statusId: Int,
        proposedName: String?,
    ): Outcome = withContext(Dispatchers.IO) {
        runCatching {
            val r = SnipeItApi.createSubmission(
                baseUrl = baseUrl,
                accessToken = token,
                scanKind = scanKind,
                scanValue = scanValue,
                assetTag = assetTag,
                modelId = modelId,
                statusId = statusId,
                proposedName = proposedName,
            )
            when (r.httpCode) {
                201 -> Outcome(true, "草稿已提交，等待审核")
                401 -> Outcome(false, "登录已失效，请重新登录")
                403 -> Outcome(false, "当前账号无权提交草稿")
                409 -> Outcome(false, extractConflictMessage(r.body, "该资产已存在或草稿重复"))
                422 -> Outcome(false, "信息不完整，请检查型号/状态/资产号")
                else -> Outcome(false, mapError(r.httpCode))
            }
        }.getOrElse { Outcome(false, mapError(0)) }
    }

    suspend fun approve(baseUrl: String, token: String, id: Int): Outcome = withContext(Dispatchers.IO) {
        runCatching {
            val r = SnipeItApi.reviewSubmission(baseUrl, token, id, "approve")
            when (r.httpCode) {
                200 -> Outcome(true, "已通过，资产已创建")
                401 -> Outcome(false, "登录已失效，请重新登录")
                403 -> Outcome(false, "当前账号无权审核")
                409 -> Outcome(false, extractConflictMessage(r.body, "审核冲突或资产号重复"))
                422 -> Outcome(false, "审核参数校验失败")
                else -> Outcome(false, mapError(r.httpCode))
            }
        }.getOrElse { Outcome(false, mapError(0)) }
    }

    suspend fun reject(baseUrl: String, token: String, id: Int, note: String): Outcome = withContext(Dispatchers.IO) {
        runCatching {
            val r = SnipeItApi.reviewSubmission(baseUrl, token, id, "reject", note)
            when (r.httpCode) {
                200 -> Outcome(true, "已拒绝")
                401 -> Outcome(false, "登录已失效，请重新登录")
                403 -> Outcome(false, "当前账号无权审核")
                409 -> Outcome(false, "该草稿已被处理")
                422 -> Outcome(false, "请填写拒绝理由")
                else -> Outcome(false, mapError(r.httpCode))
            }
        }.getOrElse { Outcome(false, mapError(0)) }
    }

    suspend fun loadModels(baseUrl: String, token: String): List<Option> = withContext(Dispatchers.IO) {
        runCatching {
            val r = SnipeItApi.listModels(baseUrl, token)
            if (r.httpCode == 200) parseOptions(r.body) else emptyList()
        }.getOrDefault(emptyList())
    }

    suspend fun loadStatuslabels(baseUrl: String, token: String): List<Option> = withContext(Dispatchers.IO) {
        runCatching {
            val r = SnipeItApi.listStatuslabels(baseUrl, token)
            if (r.httpCode == 200) parseOptions(r.body) else emptyList()
        }.getOrDefault(emptyList())
    }

    private fun extractConflictMessage(body: String?, fallback: String): String {
        if (body.isNullOrBlank()) return fallback
        return runCatching {
            val json = JSONObject(body)
            val msg = json.optString("messages", null)
            if (msg != null && msg != "null" && msg.isNotBlank()) msg else fallback
        }.getOrDefault(fallback)
    }
}

// ---- Adapter ----

class SubmissionAdapter(
    private val onClick: (PendingSubmission) -> Unit,
) : RecyclerView.Adapter<SubmissionAdapter.VH>() {
    private val items = mutableListOf<PendingSubmission>()

    fun submit(list: List<PendingSubmission>) {
        items.clear()
        items.addAll(list)
        notifyDataSetChanged()
    }

    override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): VH {
        val v = LayoutInflater.from(parent.context).inflate(R.layout.item_pending_submission, parent, false)
        return VH(v)
    }

    override fun onBindViewHolder(holder: VH, position: Int) = holder.bind(items[position])

    override fun getItemCount(): Int = items.size

    inner class VH(view: View) : RecyclerView.ViewHolder(view) {
        fun bind(item: PendingSubmission) {
            itemView.findViewById<TextView>(R.id.tvSubScan).text =
                "${if (item.scanKind == "serial") "SN" else "标签"}：${item.scanValue}"
            itemView.findViewById<TextView>(R.id.tvSubTag).text =
                "资产号：${item.assetTag ?: "—"}${if (item.serial != null) "  ·  SN：${item.serial}" else ""}"
            itemView.findViewById<TextView>(R.id.tvSubProposed).text =
                "建议名称：${item.proposedName ?: "—"}"
            itemView.findViewById<TextView>(R.id.tvSubMeta).text = buildString {
                append("型号：${item.modelName ?: "—"}")
                append("  ·  状态：${item.statusName ?: "—"}")
                append("  ·  提交人：${item.submittedBy ?: "—"}")
                if (item.createdAt != null) append("  ·  ${item.createdAt}")
            }
            itemView.findViewById<MaterialButton>(R.id.btnSubReview).setOnClickListener { onClick(item) }
        }
    }
}

// ---- Fragment ----

class InventoryFragment : Fragment() {
    private val viewModel: InventoryViewModel by viewModels()
    private lateinit var session: com.grokability.snipeitmobile.auth.ActiveSession

    /** 非空令牌；会话失效时为空串，调用后由 401 分支统一登出。 */
    private val token: String get() = session.accessToken() ?: ""

    private var hasLoggedOut = false

    private val cameraPermissionLauncher =
        registerForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
            if (granted) startScan() else Toast.makeText(
                requireContext(),
                "未授予相机权限，可使用下方手输搜索",
                Toast.LENGTH_LONG,
            ).show()
        }

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?,
    ): View = inflater.inflate(R.layout.fragment_inventory, container, false)

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)
        session = (requireActivity() as MainActivity).activeSession()

        view.findViewById<MaterialButton>(R.id.btnScan).setOnClickListener { requestCameraThenScan() }
        view.findViewById<MaterialButton>(R.id.btnManualSearch).setOnClickListener {
            val v = view.findViewById<TextInputEditText>(R.id.etManualSearch).text?.toString()?.trim().orEmpty()
            if (v.isNotEmpty()) onLookedUp(v) else Toast.makeText(requireContext(), "请输入资产号或序列号", Toast.LENGTH_SHORT).show()
        }

        val rv = view.findViewById<RecyclerView>(R.id.rvSubmissions)
        rv.layoutManager = LinearLayoutManager(requireContext())
        val adapter = SubmissionAdapter { item -> showReviewDialog(item) }
        rv.adapter = adapter
        view.findViewById<SwipeRefreshLayout>(R.id.swipeSubmissions).setOnRefreshListener {
            viewModel.loadSubmissions(session.baseUrl, token)
        }

        viewLifecycleOwner.lifecycleScope.launch {
            viewLifecycleOwner.repeatOnLifecycle(Lifecycle.State.STARTED) {
                viewModel.state.collect { render(it, view, adapter) }
            }
        }
        viewModel.loadCapabilities(session.baseUrl, token)
    }

    private fun render(state: InventoryUiState, view: View, adapter: SubmissionAdapter) {
        val auditCard = view.findViewById<View>(R.id.cardAudit)
        val reviewCard = view.findViewById<View>(R.id.cardSubmissions)
        // 卡片始终可见：加载中 / 可用 / 无权限 / 出错都要给出反馈，避免空白页
        auditCard.visibility = View.VISIBLE
        val hint = when {
            state.loadingCapabilities -> "正在加载盘点权限…"
            state.capabilitiesError != null -> state.capabilitiesError
            !state.canAudit -> "当前账号无盘点权限"
            else -> "扫描资产号或序列号，确认后完成盘点。"
        }
        view.findViewById<TextView>(R.id.tvAuditHint).text = hint
        val scanEnabled = state.canAudit
        view.findViewById<View>(R.id.btnScan).isEnabled = scanEnabled
        view.findViewById<View>(R.id.btnManualSearch).isEnabled = scanEnabled
        view.findViewById<View>(R.id.etManualSearch).isEnabled = scanEnabled
        reviewCard.visibility = if (state.canReview) View.VISIBLE else View.GONE
        if (state.capabilitiesError?.contains("登录已失效") == true) handleLoggedOut()

        adapter.submit(state.submissions)
        val empty = view.findViewById<TextView>(R.id.tvSubmissionsEmpty)
        val err = view.findViewById<TextView>(R.id.tvSubmissionsError)
        when {
            state.submissionsError != null -> {
                err.visibility = View.VISIBLE
                err.text = state.submissionsError
                empty.visibility = View.GONE
            }
            state.submissions.isEmpty() && !state.submissionsLoading -> {
                empty.visibility = View.VISIBLE
                err.visibility = View.GONE
            }
            else -> {
                empty.visibility = View.GONE
                err.visibility = View.GONE
            }
        }
        view.findViewById<SwipeRefreshLayout>(R.id.swipeSubmissions).isRefreshing = state.submissionsLoading
    }

    private fun requestCameraThenScan() {
        if (ContextCompat.checkSelfPermission(requireContext(), Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            startScan()
        } else {
            cameraPermissionLauncher.launch(Manifest.permission.CAMERA)
        }
    }

    private fun startScan() {
        IntentIntegrator.forSupportFragment(this).apply {
            setOrientationLocked(true)
            setPrompt("将条码或二维码置于取景框内")
            setBeepEnabled(true)
            initiateScan()
        }
    }

    @Deprecated("Deprecated in Java")
    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        val result = IntentIntegrator.parseActivityResult(requestCode, resultCode, data)
        if (result != null && result.contents != null) {
            onLookedUp(result.contents)
        } else if (resultCode == Activity.RESULT_CANCELED) {
            Toast.makeText(requireContext(), "已取消扫码", Toast.LENGTH_SHORT).show()
        }
    }

    private fun onLookedUp(value: String) {
        val msg = view?.findViewById<TextView>(R.id.tvLookupMessage)
        msg?.text = "正在查找 $value ..."
        viewLifecycleOwner.lifecycleScope.launch {
            when (val res = viewModel.lookup(session.baseUrl, token, value)) {
                is LookupResult.Found -> {
                    msg?.text = ""
                    showAssetAuditDialog(res.asset)
                }
                is LookupResult.NotFound -> {
                    msg?.text = "未找到匹配资产：$value"
                    promptDraftSubmit(value)
                }
                is LookupResult.Error -> {
                    msg?.text = res.message
                    if (res.message.contains("登录已失效")) logout()
                }
            }
        }
    }

    private fun showAssetAuditDialog(asset: AssetHit) {
        val ctx = requireContext()
        val body = LayoutInflater.from(ctx).inflate(R.layout.dialog_asset_audit, null, false)
        body.findViewById<TextView>(R.id.tvAssetName).text = asset.name
        body.findViewById<TextView>(R.id.tvAssetTag).text = "资产号：${asset.assetTag ?: "—"}"
        body.findViewById<TextView>(R.id.tvAssetSerial).text = "序列号：${asset.serial ?: "—"}"
        body.findViewById<TextView>(R.id.tvAssetStatus).text = "状态：${asset.statusLabel ?: "—"}"
        body.findViewById<TextView>(R.id.tvAssetLocation).text = "位置：${asset.location ?: "—"}"
        body.findViewById<TextView>(R.id.tvAssetAssigned).text = "使用人：${asset.assignedTo ?: "—"}"
        body.findViewById<TextView>(R.id.tvAssetLastAudit).text = "上次盘点：${asset.lastAuditDate ?: "—"}"
        val etNote = body.findViewById<TextInputEditText>(R.id.etAuditNote)

        val dialog = MaterialAlertDialogBuilder(ctx)
            .setView(body)
            .setCancelable(true)
            .create()
        body.findViewById<MaterialButton>(R.id.btnConfirmAudit).setOnClickListener {
            dialog.dismiss()
            viewLifecycleOwner.lifecycleScope.launch {
                val out = viewModel.audit(session.baseUrl, token, asset.id, etNote.text?.toString())
                Toast.makeText(ctx, out.message, Toast.LENGTH_SHORT).show()
                if (!out.success && out.message.contains("登录已失效")) logout()
            }
        }
        body.findViewById<MaterialButton>(R.id.btnCancelAudit).setOnClickListener { dialog.dismiss() }
        dialog.show()
    }

    private fun promptDraftSubmit(value: String) {
        if (!viewModel.state.value.canAudit) {
            Toast.makeText(requireContext(), "未找到资产，且当前账号无权提交草稿", Toast.LENGTH_LONG).show()
            return
        }
        MaterialAlertDialogBuilder(requireContext())
            .setTitle("未找到匹配资产")
            .setMessage("扫码内容「$value」未匹配到任何资产。是否提交建档草稿，等待管理员审核后创建？")
            .setPositiveButton("提交草稿") { _, _ -> showDraftSubmitDialog(value) }
            .setNegativeButton("取消", null)
            .show()
    }

    private fun showDraftSubmitDialog(scanValue: String) {
        val ctx = requireContext()
        val body = LayoutInflater.from(ctx).inflate(R.layout.dialog_draft_submit, null, false)
        val etScan = body.findViewById<TextInputEditText>(R.id.etDraftScanValue).apply { setText(scanValue) }
        val etTag = body.findViewById<TextInputEditText>(R.id.etDraftAssetTag).apply { setText(scanValue) }
        val etName = body.findViewById<TextInputEditText>(R.id.etDraftName)
        val spModel = body.findViewById<Spinner>(R.id.spDraftModel)
        val spStatus = body.findViewById<Spinner>(R.id.spDraftStatus)

        var models = emptyList<Option>()
        var statuses = emptyList<Option>()
        viewLifecycleOwner.lifecycleScope.launch {
            models = viewModel.loadModels(session.baseUrl, token)
            statuses = viewModel.loadStatuslabels(session.baseUrl, token)
            spModel.adapter = ArrayAdapter(ctx, android.R.layout.simple_spinner_item, models.map { it.name })
                .also { it.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item) }
            spStatus.adapter = ArrayAdapter(ctx, android.R.layout.simple_spinner_item, statuses.map { it.name })
                .also { it.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item) }
        }

        val dialog = MaterialAlertDialogBuilder(ctx).setView(body).setCancelable(true).create()
        body.findViewById<MaterialButton>(R.id.btnDraftSubmit).setOnClickListener {
            val tag = etTag.text?.toString()?.trim().orEmpty()
            val scan = etScan.text?.toString()?.trim().orEmpty()
            if (tag.isEmpty() || scan.isEmpty()) {
                Toast.makeText(ctx, "请填写资产号", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }
            val modelIdx = spModel.selectedItemPosition
            val statusIdx = spStatus.selectedItemPosition
            if (modelIdx < 0 || modelIdx >= models.size || statusIdx < 0 || statusIdx >= statuses.size) {
                Toast.makeText(ctx, "请选择型号与状态", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }
            dialog.dismiss()
            viewLifecycleOwner.lifecycleScope.launch {
                val out = viewModel.submitDraft(
                    baseUrl = session.baseUrl,
                    token = token,
                    scanKind = "asset_tag",
                    scanValue = scan,
                    assetTag = tag,
                    modelId = models[modelIdx].id,
                    statusId = statuses[statusIdx].id,
                    proposedName = etName.text?.toString()?.trim()?.ifEmpty { null },
                )
                Toast.makeText(ctx, out.message, Toast.LENGTH_SHORT).show()
                if (out.success) {
                    viewModel.loadSubmissions(session.baseUrl, token)
                }
                if (!out.success && out.message.contains("登录已失效")) logout()
            }
        }
        body.findViewById<MaterialButton>(R.id.btnDraftCancel).setOnClickListener { dialog.dismiss() }
        dialog.show()
    }

    private fun showReviewDialog(item: PendingSubmission) {
        val ctx = requireContext()
        MaterialAlertDialogBuilder(ctx)
            .setTitle("审核建档草稿 #${item.id}")
            .setMessage(
                "标签：${item.scanValue}\n资产号：${item.assetTag ?: "—"}\n" +
                    "建议名称：${item.proposedName ?: "—"}\n型号：${item.modelName ?: "—"}\n提交人：${item.submittedBy ?: "—"}",
            )
            .setPositiveButton("通过建档") { _, _ ->
                viewLifecycleOwner.lifecycleScope.launch {
                    val out = viewModel.approve(session.baseUrl, token, item.id)
                    Toast.makeText(ctx, out.message, Toast.LENGTH_SHORT).show()
                    if (out.success || out.message.contains("已被处理")) {
                        viewModel.loadSubmissions(session.baseUrl, token)
                    }
                    if (!out.success && out.message.contains("登录已失效")) logout()
                }
            }
            .setNegativeButton("拒绝") { _, _ ->
                val input = TextInputEditText(ctx).apply { hint = "拒绝理由（必填）" }
                MaterialAlertDialogBuilder(ctx)
                    .setTitle("拒绝草稿 #${item.id}")
                    .setView(input)
                    .setPositiveButton("确认拒绝") { _, _ ->
                        val note = input.text?.toString()?.trim().orEmpty()
                        if (note.isEmpty()) {
                            Toast.makeText(ctx, "请填写拒绝理由", Toast.LENGTH_SHORT).show()
                            return@setPositiveButton
                        }
                        viewLifecycleOwner.lifecycleScope.launch {
                            val out = viewModel.reject(session.baseUrl, token, item.id, note)
                            Toast.makeText(ctx, out.message, Toast.LENGTH_SHORT).show()
                            if (out.success || out.message.contains("已被处理")) {
                                viewModel.loadSubmissions(session.baseUrl, token)
                            }
                            if (!out.success && out.message.contains("登录已失效")) logout()
                        }
                    }
                    .setNegativeButton("取消", null)
                    .show()
            }
            .setNeutralButton("取消", null)
            .show()
    }

    private fun handleLoggedOut() {
        if (hasLoggedOut) return
        hasLoggedOut = true
        logout()
    }

    private fun logout() {
        val ctx = requireContext()
        val activity = requireActivity()
        val baseUrl = session.baseUrl
        val accessToken = token
        // 本地登出优先：同步清除登录态，立即生效，不依赖网络。
        AuthStateStorage(ctx).clear(session.profile)
        // 服务端撤销 token 尽力而为：后台异步，失败/超时不影响本地已登出。
        if (accessToken.isNotBlank() && BaseUrlValidator.isValid(baseUrl)) {
            Thread {
                runCatching { SnipeItApi.logout(baseUrl, accessToken) }
            }.start()
        }
        startActivity(Intent(ctx, LoginActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK))
        activity.finishAffinity()
    }
}

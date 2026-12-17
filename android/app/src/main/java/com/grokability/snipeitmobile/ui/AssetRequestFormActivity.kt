package com.grokability.snipeitmobile.ui

import android.content.Intent
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.os.Bundle
import android.util.Base64
import android.view.View
import android.widget.ArrayAdapter
import android.widget.AutoCompleteTextView
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.button.MaterialButton
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.android.material.textfield.TextInputEditText
import com.google.android.material.textfield.TextInputLayout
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
 * 资产领用申请（ARF MOB-3 + MOB-5）。
 *
 * 上方：新建申请表单（部门/姓名/员工号/手机/办公地点/设备类型/补充说明）。
 * 下方：我的申请记录（含状态；assigned 状态显示「签字」按钮，弹出手写签名对话框）。
 *
 * 首次提交不含签名（状态机要求分配后才签字），签名在历史项上完成。
 */
class AssetRequestFormActivity : AppCompatActivity() {

    private lateinit var session: ActiveSession
    private val token: String get() = session.accessToken() ?: ""
    private val baseUrl: String get() = session.baseUrl

    private lateinit var departmentEdit: TextInputEditText
    private lateinit var nameEdit: TextInputEditText
    private lateinit var employeeEdit: TextInputEditText
    private lateinit var phoneEdit: TextInputEditText
    private lateinit var locationEdit: TextInputEditText
    private lateinit var nameLayout: TextInputLayout
    private lateinit var employeeLayout: TextInputLayout
    private lateinit var modelDropdown: AutoCompleteTextView
    private lateinit var noteEdit: TextInputEditText
    private lateinit var errorText: TextView
    private lateinit var submitButton: MaterialButton
    private lateinit var historyList: LinearLayout
    private lateinit var historyEmpty: TextView

    private val categories = mutableListOf<Pair<Int, String>>()
    private var selectedCategoryId = -1
    /** 正在修改的申请单 id；-1 表示新建。 */
    private var editingFormId = -1

    // 分配信息（管理员填写）
    private lateinit var formTitle: TextView
    private lateinit var assignModelDropdown: AutoCompleteTextView
    private lateinit var assignAssetDropdown: AutoCompleteTextView
    private lateinit var assignSerialEdit: TextInputEditText
    private lateinit var approvalActions: View
    private lateinit var historyDivider: View
    private lateinit var historyTitle: TextView
    private lateinit var btnSaveAssignment: MaterialButton
    private lateinit var btnApproveForm: MaterialButton
    private lateinit var btnReturnForm: MaterialButton
    private lateinit var btnRejectForm: MaterialButton

    private val assignModels = mutableListOf<Triple<Int, String, Int>>()
    private val assignAssets = mutableListOf<Pair<Int, String>>()
    private var selectedAssignModelId = -1
    private var selectedAssignAssetId = -1
    private var currentCategoryId = -1
    private var approvalNote: String? = null
    /** 是否已尝试自动标记「已查看」，避免失败时反复重试。 */
    private var viewMarkAttempted = false

    // 电子签名区
    private lateinit var signatureTrigger: View
    private lateinit var signaturePreview: ImageView
    private lateinit var signaturePlaceholder: TextView
    private lateinit var signatureStatusText: TextView
    private lateinit var signatureActions: View
    private lateinit var btnSaveSignature: MaterialButton
    /** 横屏签名页返回的 base64，待提交。 */
    private var pendingSignature: String? = null

    /** 启动横屏全屏签名页，保存后回传 base64。 */
    private val signLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult(),
    ) { result ->
        if (result.resultCode == RESULT_OK) {
            val data = result.data?.getStringExtra(SignatureActivity.EXTRA_SIGNATURE)
            if (!data.isNullOrBlank()) {
                pendingSignature = data
                showSignaturePreview(data)
                signatureActions.visibility = View.VISIBLE
                signatureStatusText.text = "已签名，点击「提交签字」完成"
            }
        }
    }

    /** 审批模式：加载指定申请单，申请人内容只读，分配信息可填。 */
    private var approvalMode = false
    private var approvalFormId = -1

    /** 签字模式：加载指定申请单，仅签名区可操作。 */
    private var signMode = false
    private var signFormId = -1
    private var canApprove = false

    /** 当前详情对应的申请单 id（审批或签字模式）。 */
    private val detailFormId: Int
        get() = if (signMode) signFormId else approvalFormId

    companion object {
        const val EXTRA_FORM_ID = "extra_form_id"
        const val EXTRA_SIGN_FORM_ID = "extra_sign_form_id"
        private const val STATE_PENDING_SIGNATURE = "state_pending_signature"
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_asset_request_form)
        session = buildSession()

        // 防御：重建（横竖屏过渡/内存回收）时恢复待提交签名，避免首次保存丢失
        pendingSignature = savedInstanceState?.getString(STATE_PENDING_SIGNATURE)

        approvalFormId = intent.getIntExtra(EXTRA_FORM_ID, -1)
        approvalMode = approvalFormId > 0
        signFormId = intent.getIntExtra(EXTRA_SIGN_FORM_ID, -1)
        signMode = signFormId > 0

        bindViews()
        findViewById<MaterialToolbar>(R.id.toolbar).setNavigationOnClickListener { finish() }
        submitButton.setOnClickListener { submitForm() }
        nameLayout.setEndIconOnClickListener { lookupUser(nameEdit.text?.toString()) }
        employeeLayout.setEndIconOnClickListener { lookupUser(employeeEdit.text?.toString()) }
        configureApprovalMode()
        configureSignMode()

        loadMyProfile()

        when {
            approvalMode -> loadApprovalForm()
            signMode -> loadApprovalForm()
            else -> {
                loadCategories()
                loadHistory()
            }
        }
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        pendingSignature?.let { outState.putString(STATE_PENDING_SIGNATURE, it) }
    }

    /** 签字模式：仅签名区可操作。 */
    private fun configureSignMode() {
        if (!signMode) {
            return
        }

        formTitle.text = "签字确认"
        findViewById<MaterialToolbar>(R.id.toolbar).title = "申请单签字"
        submitButton.visibility = View.GONE
        approvalActions.visibility = View.GONE
        historyDivider.visibility = View.GONE
        historyTitle.visibility = View.GONE
        historyList.visibility = View.GONE
        historyEmpty.visibility = View.GONE
        setApplicantEditable(false)
        assignModelDropdown.isEnabled = false
        assignAssetDropdown.isEnabled = false
    }

    /** 审批模式下的界面与按钮绑定。 */
    private fun configureApprovalMode() {
        if (!approvalMode) {
            return
        }

        formTitle.text = "申请单审批"
        findViewById<MaterialToolbar>(R.id.toolbar).title = "资产申请审批"
        submitButton.visibility = View.GONE
        approvalActions.visibility = View.VISIBLE
        historyDivider.visibility = View.GONE
        historyTitle.visibility = View.GONE
        historyList.visibility = View.GONE
        historyEmpty.visibility = View.GONE

        assignModelDropdown.isEnabled = true
        assignAssetDropdown.isEnabled = true
        setApplicantEditable(false)

        btnSaveAssignment.setOnClickListener { saveAssignment() }
        btnApproveForm.setOnClickListener { review("approve", null) }
        btnReturnForm.setOnClickListener {
            askNote("退回意见") { note -> review("return", note) }
        }
        btnRejectForm.setOnClickListener {
            askNote("拒绝原因") { note -> review("reject", note) }
        }
    }

    /** 拉取当前登录用户信息并预填表单（可再次编辑）。 */
    private fun loadMyProfile() {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) { SnipeItApi.getMyProfile(baseUrl, token) }
            if (handleUnauthorized(result.httpCode)) return@launch
            val payload = payloadOf(result.body) ?: return@launch
            // 审批/签字模式不预填当前登录用户信息，避免覆盖申请人填写内容
            if (!approvalMode && !signMode) {
                departmentEdit.setText(jsonText(payload, "department").orEmpty())
                nameEdit.setText(jsonText(payload, "applicant_name").orEmpty())
                employeeEdit.setText(jsonText(payload, "employee_number").orEmpty())
                phoneEdit.setText(jsonText(payload, "phone").orEmpty())
                locationEdit.setText(jsonText(payload, "office_location").orEmpty())
            }

            canApprove = payload.optBoolean("can_approve", false)
        }
    }

    /** 申请人与申请信息是否可编辑（审批模式下默认锁定）。 */
    private fun setApplicantEditable(editable: Boolean) {
        departmentEdit.isEnabled = editable
        nameEdit.isEnabled = editable
        employeeEdit.isEnabled = editable
        phoneEdit.isEnabled = editable
        locationEdit.isEnabled = editable
        modelDropdown.isEnabled = editable
        noteEdit.isEnabled = editable
        // 放大镜只在可编辑（新建/修改）时提供查询回填
        nameLayout.isEndIconVisible = editable
        employeeLayout.isEndIconVisible = editable
    }

    /** 放大镜：按姓名或员工号查询现有用户并回填表单。 */
    private fun lookupUser(keyword: String?) {
        val query = keyword?.trim().orEmpty()

        if (query.isEmpty()) {
            showError("请先输入姓名或员工号，再点放大镜查询")
            return
        }

        if (approvalMode || signMode) {
            return
        }

        errorText.visibility = View.GONE

        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) { SnipeItApi.lookupUser(baseUrl, token, query) }
            if (handleUnauthorized(result.httpCode)) return@launch

            if (result.httpCode !in 200..299) {
                showError(messageOf(result.body) ?: "查询失败（${result.httpCode}）")
                return@launch
            }

            val rows = payloadOf(result.body)?.optJSONArray("rows") ?: JSONArray()

            when {
                rows.length() == 0 -> showError("未找到匹配的用户：$query")
                rows.length() == 1 -> rows.optJSONObject(0)?.let { applyLookupRow(it) }
                else -> pickLookupRow(rows)
            }
        }
    }

    /** 多个用户命中时弹出选择列表。 */
    private fun pickLookupRow(rows: JSONArray) {
        val labels = (0 until rows.length()).map { index ->
            val row = rows.optJSONObject(index) ?: JSONObject()
            listOf(jsonText(row, "name").orEmpty(), jsonText(row, "employee_number").orEmpty())
                .filter { it.isNotBlank() }
                .joinToString(" · ")
        }.toTypedArray()

        MaterialAlertDialogBuilder(this)
            .setTitle("选择用户（共 ${rows.length()} 条）")
            .setItems(labels) { _, which ->
                rows.optJSONObject(which)?.let { applyLookupRow(it) }
            }
            .setNegativeButton("取消", null)
            .show()
    }

    /** 把查询到的用户信息填入表单；服务端未返回的字段保持原值。 */
    private fun applyLookupRow(row: JSONObject) {
        jsonText(row, "department")?.let { departmentEdit.setText(it) }
        jsonText(row, "name")?.let { nameEdit.setText(it) }
        jsonText(row, "employee_number")?.let { employeeEdit.setText(it) }
        jsonText(row, "phone")?.let { phoneEdit.setText(it) }
        jsonText(row, "office_location")?.let { locationEdit.setText(it) }

        Toast.makeText(this, "已填入 ${jsonText(row, "name").orEmpty()} 的信息", Toast.LENGTH_SHORT).show()
    }

    /** 审批/签字模式：载入申请单详情，并按状态控制按钮与签名区。 */
    private fun loadApprovalForm() {
        val formId = detailFormId
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.getAssetRequestForm(baseUrl, token, formId)
            }
            if (handleUnauthorized(result.httpCode)) return@launch
            val detail = payloadOf(result.body) ?: return@launch

            val applicant = detail.optJSONObject("applicant")
            departmentEdit.setText(jsonText(applicant, "department").orEmpty())
            nameEdit.setText(jsonText(applicant, "name").orEmpty())
            employeeEdit.setText(jsonText(applicant, "employee_number").orEmpty())
            phoneEdit.setText(jsonText(applicant, "phone").orEmpty())
            locationEdit.setText(jsonText(applicant, "office_location").orEmpty())
            noteEdit.setText(jsonText(detail, "extra_note").orEmpty())

            val category = detail.optJSONObject("requested_category")
            currentCategoryId = category?.optInt("id", -1) ?: -1
            modelDropdown.setText(jsonText(category, "name").orEmpty(), false)

            approvalNote = jsonText(detail, "review_note")
            val formNo = jsonText(detail, "form_no") ?: "#$formId"
            formTitle.text = if (signMode) "签字确认 · $formNo" else "申请单审批 · $formNo"

            val assigned = detail.optJSONObject("assigned")
            if (assigned != null) {
                selectedAssignAssetId = assigned.optInt("asset_id", -1)
                assignAssetDropdown.setText(jsonText(assigned, "asset_tag").orEmpty(), false)
                assignSerialEdit.setText(jsonText(assigned, "serial").orEmpty())

                val model = detail.optJSONObject("requested_model")
                selectedAssignModelId = model?.optInt("id", -1) ?: -1
                assignModelDropdown.setText(jsonText(model, "name").orEmpty(), false)
            }

            val status = jsonText(detail, "status").orEmpty()

            // 打开即视为管理员已查看，无需再手动点「查看」（仅审批模式）
            if (approvalMode && status == "submitted" && !viewMarkAttempted) {
                viewMarkAttempted = true
                markViewedSilently()
                return@launch
            }

            renderSignature(detail)

            if (signMode) {
                enableSignature(status == "assigned")
                return@launch
            }

            btnSaveAssignment.isEnabled = status == "viewed"
            btnApproveForm.isEnabled = status == "signed"
            val canReturn = status in listOf("submitted", "viewed", "assigned", "signed")
            val canReject = canReturn || status == "returned"
            btnReturnForm.isEnabled = canReturn
            btnRejectForm.isEnabled = canReject

            loadAssignModels()
        }
    }

    /** 展示签名状态：已签名显示图片，未签名显示占位。 */
    private fun renderSignature(detail: JSONObject) {
        val signedAt = jsonText(detail, "signed_at")
        val bitmap = decodeSignature(jsonText(detail, "signature_data"))

        if (bitmap != null) {
            signaturePlaceholder.visibility = View.GONE
            signaturePreview.visibility = View.VISIBLE
            signaturePreview.setImageBitmap(bitmap)
            signatureTrigger.isClickable = false
            signatureStatusText.text = if (signedAt != null) "已签字（$signedAt）" else "已签字"
            return
        }

        signaturePreview.visibility = View.GONE
        signaturePlaceholder.visibility = View.VISIBLE
        signatureTrigger.isClickable = false
        signatureStatusText.text = if (jsonText(detail, "status") == "assigned") {
            "待签字：请点击签名区横屏手写签名"
        } else {
            "尚未签字"
        }
    }

    /** 在触发框中显示签名预览图。 */
    private fun showSignaturePreview(base64: String) {
        val bitmap = decodeSignature(base64)
        if (bitmap != null) {
            signaturePlaceholder.visibility = View.GONE
            signaturePreview.visibility = View.VISIBLE
            signaturePreview.setImageBitmap(bitmap)
        }
    }

    private fun decodeSignature(data: String?): Bitmap? {
        if (data.isNullOrBlank()) {
            return null
        }

        return try {
            val pure = data.substringAfter("base64,", data)
            val bytes = android.util.Base64.decode(pure, android.util.Base64.DEFAULT)
            android.graphics.BitmapFactory.decodeByteArray(bytes, 0, bytes.size)
        } catch (e: Exception) {
            null
        }
    }

    /** 流程到达签字环节时启用签名区。 */
    private fun enableSignature(editable: Boolean) {
        if (!editable) {
            signatureTrigger.isClickable = false
            return
        }

        // 防御：本地已捕获待提交签名时（如 Activity 被重建后异步重载返回），
        // 保持预览与提交按钮，不被服务端「未签字」状态覆盖。
        val local = pendingSignature
        if (!local.isNullOrBlank()) {
            showSignaturePreview(local)
            signatureActions.visibility = View.VISIBLE
            signatureStatusText.text = "已签名，点击「提交签字」完成"
            signatureTrigger.isClickable = true
            signatureTrigger.setOnClickListener {
                signLauncher.launch(Intent(this, SignatureActivity::class.java))
            }
            btnSaveSignature.setOnClickListener { saveSignature() }
            return
        }

        // 尚未签名时显示占位提示，点击触发框启动横屏全屏签名页
        signaturePreview.visibility = View.GONE
        signaturePlaceholder.visibility = View.VISIBLE
        signatureActions.visibility = View.GONE
        signatureStatusText.text = "待签字：点击签名区横屏手写签名"
        signatureTrigger.isClickable = true
        signatureTrigger.setOnClickListener {
            signLauncher.launch(Intent(this, SignatureActivity::class.java))
        }
        btnSaveSignature.setOnClickListener { saveSignature() }
    }

    private fun saveSignature() {
        val data = pendingSignature
        if (data.isNullOrBlank()) {
            Toast.makeText(this, "请先点击签名区手写签名", Toast.LENGTH_SHORT).show()
            return
        }

        val body = JSONObject().apply {
            put("signature_data", data)
            val note = noteEdit.text?.toString()?.trim()
            if (!note.isNullOrBlank()) {
                put("extra_note", note)
            }
        }

        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.signAssetRequestForm(baseUrl, token, detailFormId, body.toString())
            }
            if (handleUnauthorized(result.httpCode)) return@launch

            if (result.httpCode in 200..299) {
                Toast.makeText(this@AssetRequestFormActivity, "签字已提交", Toast.LENGTH_SHORT).show()
                setResult(RESULT_OK)
                finish()
            } else {
                showError(messageOf(result.body) ?: "签字失败（${result.httpCode}）")
            }
        }
    }

    /** 打开审批表单即自动把状态改为「已查看（待分配）」。 */
    private fun markViewedSilently() {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.reviewAssetRequestForm(
                    baseUrl,
                    token,
                    approvalFormId,
                    JSONObject().put("action", "view").toString(),
                )
            }
            if (handleUnauthorized(result.httpCode)) return@launch

            if (result.httpCode in 200..299) {
                Toast.makeText(this@AssetRequestFormActivity, "已标记为已查看", Toast.LENGTH_SHORT).show()
            }
            loadApprovalForm()
        }
    }

    /** 分配用「设备型号」下拉：该分类下存在可领用资产的型号（含可用数量）。 */
    private fun loadAssignModels() {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.getAssignableModels(baseUrl, token, currentCategoryId)
            }
            if (handleUnauthorized(result.httpCode)) return@launch
            val payload = payloadOf(result.body) ?: return@launch
            val rows = payload.optJSONArray("rows") ?: JSONArray()
            val hasAvailable = payload.optBoolean("has_available", true)

            assignModels.clear()
            for (i in 0 until rows.length()) {
                val m = rows.optJSONObject(i) ?: continue
                assignModels.add(
                    Triple(m.optInt("id"), m.optString("name"), m.optInt("available", 0)),
                )
            }

            if (!hasAvailable) {
                Toast.makeText(
                    this@AssetRequestFormActivity,
                    "该分类下暂无可领用资产（需未分配且状态可领用）",
                    Toast.LENGTH_LONG,
                ).show()
            }

            val labels = assignModels.map { (_, name, available) ->
                if (available > 0) "$name（$available 台可用）" else name
            }
            val adapter = ArrayAdapter(
                this@AssetRequestFormActivity,
                android.R.layout.simple_list_item_1,
                labels,
            )
            assignModelDropdown.setAdapter(adapter)
            assignModelDropdown.setOnClickListener { assignModelDropdown.showDropDown() }
            assignModelDropdown.setOnItemClickListener { _, _, position, _ ->
                val model = assignModels.getOrNull(position) ?: return@setOnItemClickListener
                selectedAssignModelId = model.first
                selectedAssignAssetId = -1
                assignAssetDropdown.setText("", false)
                assignSerialEdit.setText("")
                loadAssignAssets(model.first)
            }
        }
    }

    /** 选型后按型号拉取未签出的可选资产。 */
    private fun loadAssignAssets(modelId: Int) {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.getAssignableAssetsByModel(baseUrl, token, modelId)
            }
            if (handleUnauthorized(result.httpCode)) return@launch
            val payload = payloadOf(result.body)
            val rows = payload?.optJSONArray("rows") ?: JSONArray()

            assignAssets.clear()
            for (i in 0 until rows.length()) {
                val r = rows.optJSONObject(i) ?: continue
                // 资产号下拉只显示资产号，序列号单独回填到序列号输入框
                assignAssets.add(r.optInt("id") to jsonText(r, "asset_tag").orEmpty())
            }

            if (assignAssets.isEmpty()) {
                Toast.makeText(this@AssetRequestFormActivity, "该型号下暂无可用资产", Toast.LENGTH_SHORT).show()
            }

            val adapter = ArrayAdapter(
                this@AssetRequestFormActivity,
                android.R.layout.simple_list_item_1,
                assignAssets.map { it.second },
            )
            assignAssetDropdown.setAdapter(adapter)
            assignAssetDropdown.setOnClickListener { assignAssetDropdown.showDropDown() }
            assignAssetDropdown.setOnItemClickListener { _, _, position, _ ->
                val item = assignAssets.getOrNull(position) ?: return@setOnItemClickListener
                selectedAssignAssetId = item.first
                val row = rows.optJSONObject(position)
                assignSerialEdit.setText(jsonText(row, "serial").orEmpty())
            }
        }
    }

    private fun saveAssignment() {
        if (selectedAssignAssetId <= 0) {
            showError("请先选择设备型号与资产号")
            return
        }
        review("assign", null, selectedAssignAssetId)
    }

    /** 审批动作：assign / approve / return / reject。 */
    private fun review(action: String, note: String?, assetId: Int? = null) {
        errorText.visibility = View.GONE
        btnSaveAssignment.isEnabled = false

        val body = JSONObject().apply {
            put("action", action)
            if (!note.isNullOrBlank()) {
                put("review_note", note)
            }
            if (assetId != null) {
                put("asset_id", assetId)
            }
        }

        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.reviewAssetRequestForm(baseUrl, token, approvalFormId, body.toString())
            }
            if (handleUnauthorized(result.httpCode)) return@launch

            if (result.httpCode in 200..299) {
                Toast.makeText(this@AssetRequestFormActivity, "操作完成", Toast.LENGTH_SHORT).show()
                setResult(RESULT_OK)
                finish()
            } else {
                showError(messageOf(result.body) ?: "操作失败（${result.httpCode}）")
                btnSaveAssignment.isEnabled = true
            }
        }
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

    private fun bindViews() {
        departmentEdit = findViewById(R.id.departmentEdit)
        nameEdit = findViewById(R.id.nameEdit)
        employeeEdit = findViewById(R.id.employeeEdit)
        phoneEdit = findViewById(R.id.phoneEdit)
        locationEdit = findViewById(R.id.locationEdit)
        nameLayout = findViewById(R.id.nameLayout)
        employeeLayout = findViewById(R.id.employeeLayout)
        modelDropdown = findViewById(R.id.modelDropdown)
        noteEdit = findViewById(R.id.noteEdit)
        errorText = findViewById(R.id.formErrorText)
        submitButton = findViewById(R.id.submitButton)
        historyList = findViewById(R.id.historyList)
        historyEmpty = findViewById(R.id.historyEmpty)
        formTitle = findViewById(R.id.formTitle)
        assignModelDropdown = findViewById(R.id.assignModelDropdown)
        assignAssetDropdown = findViewById(R.id.assignAssetDropdown)
        assignSerialEdit = findViewById(R.id.assignSerialEdit)
        approvalActions = findViewById(R.id.approvalActions)
        historyDivider = findViewById(R.id.historyDivider)
        historyTitle = findViewById(R.id.historyTitle)
        btnSaveAssignment = findViewById(R.id.btnSaveAssignment)
        btnApproveForm = findViewById(R.id.btnApproveForm)
        btnReturnForm = findViewById(R.id.btnReturnForm)
        btnRejectForm = findViewById(R.id.btnRejectForm)
        signatureTrigger = findViewById(R.id.signatureTrigger)
        signaturePreview = findViewById(R.id.signaturePreview)
        signaturePlaceholder = findViewById(R.id.signaturePlaceholder)
        signatureStatusText = findViewById(R.id.signatureStatusText)
        signatureActions = findViewById(R.id.signatureActions)
        btnSaveSignature = findViewById(R.id.btnSaveSignature)
    }

    /** 加载「设备类型」下拉数据（资产分类）。 */
    private fun loadCategories() {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) { SnipeItApi.getAssetRequestFormOptions(baseUrl, token) }
            if (handleUnauthorized(result.httpCode)) return@launch
            val payload = payloadOf(result.body) ?: return@launch
            val arr = payload.optJSONArray("categories") ?: JSONArray()
            categories.clear()
            for (i in 0 until arr.length()) {
                val c = arr.optJSONObject(i) ?: continue
                categories.add(c.optInt("id") to c.optString("name"))
            }
            val adapter = ArrayAdapter(
                this@AssetRequestFormActivity,
                android.R.layout.simple_list_item_1,
                categories.map { it.second },
            )
            modelDropdown.setAdapter(adapter)
            modelDropdown.setOnClickListener { modelDropdown.showDropDown() }
            modelDropdown.setOnItemClickListener { _, _, position, _ ->
                selectedCategoryId = categories.getOrNull(position)?.first ?: -1
            }
        }
    }

    private fun submitForm() {
        val department = departmentEdit.text?.toString()?.trim().orEmpty()
        val name = nameEdit.text?.toString()?.trim().orEmpty()
        val employee = employeeEdit.text?.toString()?.trim().orEmpty()
        val phone = phoneEdit.text?.toString()?.trim().orEmpty()
        val location = locationEdit.text?.toString()?.trim().orEmpty()
        val note = noteEdit.text?.toString()?.trim().orEmpty()

        if (department.isEmpty()) {
            showError("请填写部门名称")
            return
        }
        if (name.isEmpty()) {
            showError("请填写姓名")
            return
        }
        if (employee.isEmpty()) {
            showError("请填写员工号")
            return
        }
        if (phone.isEmpty()) {
            showError("请填写手机号码")
            return
        }
        if (!phone.matches(Regex("^\\d{11}$"))) {
            showError("手机号码必须为 11 位数字")
            return
        }
        if (location.isEmpty()) {
            showError("请填写办公地点")
            return
        }
        if (selectedCategoryId <= 0) {
            showError("请选择申请设备类型")
            return
        }

        errorText.visibility = View.GONE
        submitButton.isEnabled = false

        val body = JSONObject().apply {
            put("department", department)
            put("applicant_name", name)
            put("employee_number", employee)
            put("phone", phone)
            put("office_location", location)
            put("requested_category_id", selectedCategoryId)
            put("requested_category_name", modelDropdown.text?.toString().orEmpty())
            put("extra_note", note)
        }.toString()

        lifecycleScope.launch {
            val id: Int
            if (editingFormId > 0) {
                val updateResult = withContext(Dispatchers.IO) {
                    SnipeItApi.updateAssetRequestForm(baseUrl, token, editingFormId, body)
                }
                submitButton.isEnabled = true
                if (handleUnauthorized(updateResult.httpCode)) return@launch
                if (updateResult.httpCode !in 200..299) {
                    showError(messageOf(updateResult.body) ?: "保存失败（${updateResult.httpCode}）")
                    return@launch
                }
                id = editingFormId
            } else {
                val createResult = withContext(Dispatchers.IO) {
                    SnipeItApi.createAssetRequestForm(baseUrl, token, body)
                }
                submitButton.isEnabled = true
                if (handleUnauthorized(createResult.httpCode)) return@launch

                id = payloadOf(createResult.body)?.optInt("id") ?: 0
                if (createResult.httpCode !in 200..299 || id <= 0) {
                    showError(messageOf(createResult.body) ?: "提交失败（${createResult.httpCode}）")
                    return@launch
                }
            }

            val submitResult = withContext(Dispatchers.IO) {
                SnipeItApi.submitAssetRequestForm(baseUrl, token, id)
            }
            if (handleUnauthorized(submitResult.httpCode)) return@launch
            if (submitResult.httpCode !in 200..299) {
                showError(messageOf(submitResult.body) ?: "提交失败（${submitResult.httpCode}）")
                return@launch
            }

            val doneMessage = if (editingFormId > 0) "申请已更新" else "申请已提交"
            Toast.makeText(this@AssetRequestFormActivity, doneMessage, Toast.LENGTH_SHORT).show()
            clearForm()
            loadHistory()
        }
    }

    private fun loadHistory() {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.listAssetRequestForms(baseUrl, token)
            }
            if (handleUnauthorized(result.httpCode)) return@launch
            renderHistory(result.body)
        }
    }

    private fun renderHistory(body: String?) {
        historyList.removeAllViews()
        val rows = payloadOf(body)?.optJSONArray("rows") ?: JSONArray()

        if (rows.length() == 0) {
            historyEmpty.visibility = View.VISIBLE
            return
        }
        historyEmpty.visibility = View.GONE

        for (i in 0 until rows.length()) {
            val item = rows.optJSONObject(i) ?: continue
            historyList.addView(buildHistoryRow(item))
        }
    }

    private fun buildHistoryRow(item: JSONObject): View {
        val id = item.optInt("id")
        val status = item.optString("status")
        val formNo = jsonText(item, "form_no") ?: "#$id"
        val statusLabel = jsonText(item, "status_label").orEmpty()
        val categoryName = jsonText(item.optJSONObject("requested_category"), "name").orEmpty()
            .ifBlank { jsonText(item.optJSONObject("requested_model"), "name").orEmpty() }
        val createdAt = jsonText(item, "created_at").orEmpty()
        val reviewNote = jsonText(item, "review_note").orEmpty()

        val card = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(24, 24, 24, 24)
            setBackgroundColor(0xFFFFFFFF.toInt())
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT,
            ).apply { bottomMargin = 16 }
        }

        val title = TextView(this).apply {
            text = "$formNo · $categoryName"
            setTextColor(0xFF212121.toInt())
            textSize = 15f
        }
        val statusView = TextView(this).apply {
            text = "状态：$statusLabel"
            setTextColor(0xFF616161.toInt())
            textSize = 13f
            setPadding(0, 8, 0, 0)
        }
        val timeView = TextView(this).apply {
            text = "提交时间：$createdAt"
            setTextColor(0xFF9E9E9E.toInt())
            textSize = 12f
            setPadding(0, 4, 0, 0)
        }

        card.addView(title)
        card.addView(statusView)
        card.addView(timeView)

        card.setOnClickListener { showDetail(id) }

        if (reviewNote.isNotBlank()) {
            card.addView(TextView(this).apply {
                text = "管理员意见：$reviewNote"
                setTextColor(0xFFD32F2F.toInt())
                textSize = 12f
                setPadding(0, 6, 0, 0)
            })
        }

        if (status == "assigned") {
            card.addView(MaterialButton(this).apply {
                text = "签字确认"
                setOnClickListener {
                    startActivity(
                        android.content.Intent(this@AssetRequestFormActivity, AssetRequestFormActivity::class.java)
                            .putExtra(EXTRA_SIGN_FORM_ID, id),
                    )
                }
            })
        }

        return card
    }

    /** 拉取申请单详情并弹窗展示完整信息（历史记录点击进入）。 */
    private fun showDetail(formId: Int) {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.getAssetRequestForm(baseUrl, token, formId)
            }
            if (handleUnauthorized(result.httpCode)) return@launch
            val payload = payloadOf(result.body) ?: return@launch
            showDetailDialog(formId, payload)
        }
    }

    private fun showDetailDialog(formId: Int, detail: JSONObject) {
        val container = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(48, 24, 48, 8)
        }
        val applicant = detail.optJSONObject("applicant")
        val assigned = detail.optJSONObject("assigned")
        val category = detail.optJSONObject("requested_category")

        fun addLine(label: String, value: String?) {
            if (value.isNullOrBlank()) return
            container.addView(TextView(this).apply {
                text = "$label：$value"
                textSize = 14f
                setTextColor(0xFF212121.toInt())
                setPadding(0, 10, 0, 0)
            })
        }

        addLine("状态", jsonText(detail, "status_label"))
        addLine("申请设备类型", jsonText(category, "name"))
        addLine("部门名称", jsonText(applicant, "department"))
        addLine("姓名", jsonText(applicant, "name"))
        addLine("员工号", jsonText(applicant, "employee_number"))
        addLine("手机号码", jsonText(applicant, "phone"))
        addLine("办公地点", jsonText(applicant, "office_location"))
        addLine("补充说明", jsonText(detail, "extra_note"))
        addLine("提交时间", jsonText(detail, "created_at"))
        addLine("管理员意见", jsonText(detail, "review_note"))
        addLine("签字时间", jsonText(detail, "signed_at"))

        if (assigned != null && !assigned.isNull("asset_id")) {
            addLine("分配资产号", jsonText(assigned, "asset_tag"))
            addLine("分配序列号", jsonText(assigned, "serial"))
        }

        val signature = jsonText(detail, "signature_data")
        if (signature != null) {
            val bytes = runCatching { Base64.decode(signature, Base64.DEFAULT) }.getOrNull()
            val bitmap = bytes?.let { BitmapFactory.decodeByteArray(it, 0, it.size) }
            if (bitmap != null) {
                container.addView(TextView(this).apply {
                    text = "申请人签名："
                    textSize = 14f
                    setTextColor(0xFF212121.toInt())
                    setPadding(0, 12, 0, 4)
                })
                container.addView(ImageView(this).apply {
                    setImageBitmap(bitmap)
                    adjustViewBounds = true
                    layoutParams = LinearLayout.LayoutParams(
                        LinearLayout.LayoutParams.MATCH_PARENT,
                        LinearLayout.LayoutParams.WRAP_CONTENT,
                    )
                })
            }
        }

        val scroll = ScrollView(this).apply { addView(container) }

        val editable = jsonText(detail, "status") in listOf("draft", "submitted", "returned")
        val builder = MaterialAlertDialogBuilder(this)
            .setTitle(jsonText(detail, "form_no") ?: "申请单 #$formId")
            .setView(scroll)

        if (editable) {
            builder.setNegativeButton("关闭", null)
            builder.setPositiveButton("修改申请") { _, _ -> startEdit(formId, detail) }
        } else {
            builder.setPositiveButton("关闭", null)
        }

        builder.show()
    }

    /** 把申请单内容载入上方表单，进入修改模式（仅 draft/submitted/returned）。 */
    private fun startEdit(formId: Int, detail: JSONObject) {
        val applicant = detail.optJSONObject("applicant")
        val category = detail.optJSONObject("requested_category")

        departmentEdit.setText(jsonText(applicant, "department").orEmpty())
        nameEdit.setText(jsonText(applicant, "name").orEmpty())
        employeeEdit.setText(jsonText(applicant, "employee_number").orEmpty())
        phoneEdit.setText(jsonText(applicant, "phone").orEmpty())
        locationEdit.setText(jsonText(applicant, "office_location").orEmpty())
        noteEdit.setText(jsonText(detail, "extra_note").orEmpty())

        val categoryId = category?.optInt("id", -1) ?: -1
        val categoryName = jsonText(category, "name").orEmpty()
        selectedCategoryId = if (categoryId > 0) categoryId else -1
        modelDropdown.setText(categoryName, false)

        editingFormId = formId
        submitButton.text = "保存并重新提交"
        errorText.visibility = View.GONE

        findViewById<androidx.core.widget.NestedScrollView>(R.id.formScroll).fullScroll(View.FOCUS_UP)
        Toast.makeText(this, "正在修改 ${jsonText(detail, "form_no") ?: "申请单 #$formId"}", Toast.LENGTH_SHORT).show()
    }

    private fun showSignatureDialog(formId: Int) {
        val content = layoutInflater.inflate(R.layout.dialog_signature, null)
        val signatureView = content.findViewById<SignatureView>(R.id.signatureView)
        content.findViewById<MaterialButton>(R.id.clearButton).setOnClickListener {
            signatureView.clear()
        }

        MaterialAlertDialogBuilder(this)
            .setTitle("签字确认（申请 #$formId）")
            .setView(content)
            .setNegativeButton("取消", null)
            .setPositiveButton("提交") { _, _ ->
                val base64 = signatureView.exportBase64()
                if (base64 == null) {
                    Toast.makeText(this, "请先手写签名（或签名过大，请减小范围）", Toast.LENGTH_LONG).show()
                    return@setPositiveButton
                }
                submitSignature(formId, base64)
            }
            .show()
    }

    private fun submitSignature(formId: Int, base64: String) {
        val body = JSONObject().apply { put("signature_data", base64) }.toString()
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.signAssetRequestForm(baseUrl, token, formId, body)
            }
            if (handleUnauthorized(result.httpCode)) return@launch
            if (result.httpCode in 200..299) {
                Toast.makeText(this@AssetRequestFormActivity, "签字已提交", Toast.LENGTH_SHORT).show()
                loadHistory()
            } else {
                Toast.makeText(
                    this@AssetRequestFormActivity,
                    messageOf(result.body) ?: "签字失败（${result.httpCode}）",
                    Toast.LENGTH_LONG,
                ).show()
            }
        }
    }

    private fun clearForm() {
        departmentEdit.setText("")
        nameEdit.setText("")
        employeeEdit.setText("")
        phoneEdit.setText("")
        locationEdit.setText("")
        noteEdit.setText("")
        modelDropdown.setText("")
        selectedCategoryId = -1
        editingFormId = -1
        submitButton.text = "提交申请"
    }

    private fun showError(message: String) {
        errorText.text = message
        errorText.visibility = View.VISIBLE
    }

    /** 读取 JSON 文本字段，null/空白统一返回 null，避免界面出现 "null"。 */
    private fun jsonText(obj: JSONObject?, key: String): String? {
        if (obj == null || !obj.has(key) || obj.isNull(key)) return null
        return obj.optString(key).takeIf { it.isNotBlank() && it != "null" }
    }

    private fun payloadOf(body: String?): JSONObject? {
        if (body.isNullOrBlank()) return null
        return try {
            JSONObject(body).optJSONObject("payload")
        } catch (e: Exception) {
            null
        }
    }

    private fun messageOf(body: String?): String? {
        if (body.isNullOrBlank()) return null
        return try {
            val obj = JSONObject(body)
            // 服务端 Helper::formatStandardApiResponse 把中文原因放在 messages（字符串），
            // 也兼容 message / messages 对象 / messages 数组三种历史形态。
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

    /** 401 时清本地登录态并回登录页。 */
    private fun handleUnauthorized(httpCode: Int): Boolean {
        if (httpCode != 401) return false
        AuthStateStorage(this).clear(session.profile)
        Toast.makeText(this, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
        startActivity(Intent(this, LoginActivity::class.java))
        finish()
        return true
    }
}

package com.grokability.snipeitmobile.ui

import android.content.Intent
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.os.Bundle
import android.os.Handler
import android.os.Looper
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
import androidx.core.widget.doAfterTextChanged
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
 * 资产退还（ARF MOB-4）。
 *
 * 上：个人信息 + 选择本人已领用资产（自动带出型号/资产号/序列号）+ 手写签名。
 * 下：我的退还记录与状态。
 */
class AssetReturnFormActivity : AppCompatActivity() {

    private data class Returnable(val id: Int, val tag: String, val serial: String, val model: String)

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
    private lateinit var assetTagEdit: TextInputEditText
    private lateinit var serialEdit: TextInputEditText
    private lateinit var noteEdit: TextInputEditText
    private lateinit var signatureTrigger: View
    private lateinit var signaturePreview: ImageView
    private lateinit var signaturePlaceholder: TextView
    private lateinit var errorText: TextView
    private lateinit var submitButton: MaterialButton
    private lateinit var historyList: LinearLayout
    private lateinit var historyEmpty: TextView

    private val returnable = mutableListOf<Returnable>()
    private var selectedAsset: Returnable? = null
    /** 正在修改的退还单 id；-1 表示新建。 */
    private var editingFormId = -1
    /** 被退还员工 id（放大镜查询或工号自动查询得到）；-1 表示未指定，按当前登录账号处理。 */
    private var targetUserId = -1
    /** 工号输入的防抖查询。 */
    private val employeeLookupHandler = Handler(Looper.getMainLooper())
    private var pendingEmployeeLookup: Runnable? = null
    /** 程序化回填字段时暂停自动查询，避免无谓请求与设备列表被重置。 */
    private var suppressAutoLookup = false
    /** 修改模式下原有签名（用户未重新手写时沿用）。 */
    private var editingSignature: String? = null
    /** 横屏签名页返回的 base64（新签）；提交时优先于 editingSignature。 */
    private var newSignature: String? = null

    /** 启动横屏全屏签名页，保存后回传 base64 并展示预览。 */
    private val signLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult(),
    ) { result ->
        if (result.resultCode == RESULT_OK) {
            val data = result.data?.getStringExtra(SignatureActivity.EXTRA_SIGNATURE)
            if (!data.isNullOrBlank()) {
                newSignature = data
                showSignaturePreview(data)
            }
        }
    }

    companion object {
        private const val STATE_NEW_SIGNATURE = "state_new_signature"
        private const val STATE_EDITING_SIGNATURE = "state_editing_signature"
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_asset_return_form)
        session = buildSession()

        // 防御：重建（横竖屏过渡/内存回收）时恢复签名，避免首次保存丢失
        newSignature = savedInstanceState?.getString(STATE_NEW_SIGNATURE)
        editingSignature = savedInstanceState?.getString(STATE_EDITING_SIGNATURE)

        bindViews()

        // 重建后立即恢复签名预览
        (newSignature ?: editingSignature)?.let { showSignaturePreview(it) }
        findViewById<MaterialToolbar>(R.id.toolbar).setNavigationOnClickListener { finish() }
        submitButton.setOnClickListener { submitForm() }
        signatureTrigger.setOnClickListener {
            signLauncher.launch(Intent(this, SignatureActivity::class.java))
        }
        findViewById<MaterialButton>(R.id.clearSignatureButton).setOnClickListener {
            newSignature = null
            editingSignature = null
            signaturePreview.visibility = View.GONE
            signaturePlaceholder.visibility = View.VISIBLE
        }

        nameLayout.setEndIconOnClickListener { lookupUser(nameEdit.text?.toString(), manual = true) }
        employeeLayout.setEndIconOnClickListener { lookupUser(employeeEdit.text?.toString(), manual = true) }
        // 工号输入后自动查询（防抖 700ms），命中唯一用户即回填并带出其已领用设备
        employeeEdit.doAfterTextChanged { text ->
            pendingEmployeeLookup?.let { employeeLookupHandler.removeCallbacks(it) }
            val keyword = text?.toString()?.trim().orEmpty()

            // 程序化回填（预填/进入修改）与修改模式不触发自动查询，避免覆盖已选设备
            if (suppressAutoLookup || editingFormId > 0 || keyword.length < 2) {
                return@doAfterTextChanged
            }

            val runnable = Runnable { lookupUser(keyword, manual = false) }
            pendingEmployeeLookup = runnable
            employeeLookupHandler.postDelayed(runnable, 700)
        }

        loadReturnableAssets()
        loadMyProfile()
        loadHistory()
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        newSignature?.let { outState.putString(STATE_NEW_SIGNATURE, it) }
        editingSignature?.let { outState.putString(STATE_EDITING_SIGNATURE, it) }
    }

    override fun onDestroy() {
        pendingEmployeeLookup?.let { employeeLookupHandler.removeCallbacks(it) }
        super.onDestroy()
    }

    /** 拉取当前登录用户信息并预填表单（可再次编辑）。 */
    private fun loadMyProfile() {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) { SnipeItApi.getMyProfile(baseUrl, token) }
            if (handleUnauthorized(result.httpCode)) return@launch
            val payload = payloadOf(result.body) ?: return@launch
            suppressAutoLookup = true
            departmentEdit.setText(jsonText(payload, "department").orEmpty())
            nameEdit.setText(jsonText(payload, "applicant_name").orEmpty())
            employeeEdit.setText(jsonText(payload, "employee_number").orEmpty())
            phoneEdit.setText(jsonText(payload, "phone").orEmpty())
            locationEdit.setText(jsonText(payload, "office_location").orEmpty())
            suppressAutoLookup = false
        }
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
        assetTagEdit = findViewById(R.id.assetTagEdit)
        serialEdit = findViewById(R.id.serialEdit)
        noteEdit = findViewById(R.id.noteEdit)
        signatureTrigger = findViewById(R.id.signatureTrigger)
        signaturePreview = findViewById(R.id.signaturePreview)
        signaturePlaceholder = findViewById(R.id.signaturePlaceholder)
        errorText = findViewById(R.id.formErrorText)
        submitButton = findViewById(R.id.submitButton)
        historyList = findViewById(R.id.historyList)
        historyEmpty = findViewById(R.id.historyEmpty)
    }

    private fun loadReturnableAssets() {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) { SnipeItApi.getReturnableAssets(baseUrl, token) }
            if (handleUnauthorized(result.httpCode)) return@launch
            applyAssetRows(payloadOf(result.body)?.optJSONArray("rows") ?: JSONArray())
        }
    }

    /** 指定员工的已领用资产（代填退还单时按工号/姓名查询后使用）。 */
    private fun loadUserAssets(userId: Int) {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) { SnipeItApi.getUserAssets(baseUrl, token, userId) }
            if (handleUnauthorized(result.httpCode)) return@launch

            if (result.httpCode !in 200..299) {
                showError(messageOf(result.body) ?: "加载该员工资产失败（${result.httpCode}）")
                return@launch
            }

            applyAssetRows(payloadOf(result.body)?.optJSONArray("rows") ?: JSONArray())
        }
    }

    /** 把资产行渲染进「选择要退还的资产」下拉，并清空已选设备信息。 */
    private fun applyAssetRows(rows: JSONArray) {
        returnable.clear()
        selectedAsset = null
        modelDropdown.setText("")
        assetTagEdit.setText("")
        serialEdit.setText("")

        for (i in 0 until rows.length()) {
            val row = rows.optJSONObject(i) ?: continue
            returnable.add(
                Returnable(
                    id = row.optInt("asset_id"),
                    tag = row.optString("asset_tag"),
                    serial = row.optString("serial"),
                    model = row.optString("device_model"),
                ),
            )
        }

        if (returnable.isEmpty()) {
            modelDropdown.setAdapter(null)
            showError("该员工当前没有可退还的资产（需先有领用记录）")
            return
        }

        val adapter = ArrayAdapter(
            this,
            android.R.layout.simple_list_item_1,
            returnable.map { "${it.model} · ${it.tag}" },
        )
        modelDropdown.setAdapter(adapter)
        modelDropdown.setOnClickListener { modelDropdown.showDropDown() }
        modelDropdown.setOnItemClickListener { _, _, position, _ ->
            val item = returnable.getOrNull(position) ?: return@setOnItemClickListener
            selectedAsset = item
            modelDropdown.setText("${item.model} · ${item.tag}", false)
            assetTagEdit.setText(item.tag)
            serialEdit.setText(item.serial)
        }
    }

    /**
     * 放大镜/工号自动查询：按姓名或员工号查现有用户，
     * 命中后回填个人信息，并载入该员工已领用资产。
     */
    private fun lookupUser(keyword: String?, manual: Boolean) {
        val query = keyword?.trim().orEmpty()

        if (query.isEmpty()) {
            if (manual) {
                showError("请先输入姓名或员工号，再点放大镜查询")
            }
            return
        }

        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) { SnipeItApi.lookupUser(baseUrl, token, query) }
            if (handleUnauthorized(result.httpCode)) return@launch

            if (result.httpCode !in 200..299) {
                if (manual) {
                    showError(messageOf(result.body) ?: "查询失败（${result.httpCode}）")
                }
                return@launch
            }

            val rows = payloadOf(result.body)?.optJSONArray("rows") ?: JSONArray()

            when {
                rows.length() == 0 -> if (manual) {
                    showError("未找到匹配的用户：$query")
                }

                rows.length() == 1 -> rows.optJSONObject(0)?.let { applyLookupRow(it) }
                // 自动查询命中多人时不弹窗打断输入，交由用户点放大镜选择
                else -> if (manual) {
                    pickLookupRow(rows)
                }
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
            .setTitle("选择员工（共 ${rows.length()} 条）")
            .setItems(labels) { _, which ->
                rows.optJSONObject(which)?.let { applyLookupRow(it) }
            }
            .setNegativeButton("取消", null)
            .show()
    }

    /** 回填员工信息，并按其名下已领用资产刷新设备下拉。 */
    private fun applyLookupRow(row: JSONObject) {
        val userId = row.optInt("id")
        if (userId > 0) {
            targetUserId = userId
        }

        jsonText(row, "department")?.let { departmentEdit.setText(it) }
        jsonText(row, "name")?.let { nameEdit.setText(it) }
        jsonText(row, "employee_number")?.let { employeeEdit.setText(it) }
        jsonText(row, "phone")?.let { phoneEdit.setText(it) }
        jsonText(row, "office_location")?.let { locationEdit.setText(it) }

        if (userId > 0) {
            loadUserAssets(userId)
        }

        Toast.makeText(this, "已填入 ${jsonText(row, "name").orEmpty()} 的信息", Toast.LENGTH_SHORT).show()
    }

    private fun submitForm() {
        val department = departmentEdit.text?.toString()?.trim().orEmpty()
        val name = nameEdit.text?.toString()?.trim().orEmpty()
        val employee = employeeEdit.text?.toString()?.trim().orEmpty()
        val phone = phoneEdit.text?.toString()?.trim().orEmpty()
        val location = locationEdit.text?.toString()?.trim().orEmpty()
        val asset = selectedAsset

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
        if (!phone.matches(Regex("\\d{11}"))) {
            showError("手机号码必须为 11 位数字")
            return
        }
        if (location.isEmpty()) {
            showError("请填写办公地点")
            return
        }
        if (asset == null) {
            showError("请选择要退还的资产")
            return
        }

        // 新签优先；修改模式下未重签则沿用原签名
        val signature = newSignature ?: editingSignature
        if (signature == null) {
            showError("请先手写签名（或签名过大请减小范围）")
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
            put("asset_id", asset.id)
            put("device_model", asset.model)
            put("asset_tag", asset.tag)
            put("serial", asset.serial)
            if (targetUserId > 0) {
                put("target_user_id", targetUserId)
            }
            put("extra_note", noteEdit.text?.toString()?.trim().orEmpty())
        }.toString()

        lifecycleScope.launch {
            val id: Int
            if (editingFormId > 0) {
                val updateResult = withContext(Dispatchers.IO) {
                    SnipeItApi.updateAssetReturnForm(baseUrl, token, editingFormId, body)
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
                    SnipeItApi.createAssetReturnForm(baseUrl, token, body)
                }
                submitButton.isEnabled = true
                if (handleUnauthorized(createResult.httpCode)) return@launch

                id = payloadOf(createResult.body)?.optInt("id") ?: 0
                if (createResult.httpCode !in 200..299 || id <= 0) {
                    showError(messageOf(createResult.body) ?: "提交失败（${createResult.httpCode}）")
                    return@launch
                }
            }

            val submitBody = JSONObject().apply {
                put("signature_data", signature)
                put("extra_note", noteEdit.text?.toString()?.trim().orEmpty())
            }.toString()

            val submitResult = withContext(Dispatchers.IO) {
                SnipeItApi.submitAssetReturnForm(baseUrl, token, id, submitBody)
            }
            if (handleUnauthorized(submitResult.httpCode)) return@launch
            if (submitResult.httpCode !in 200..299) {
                showError(messageOf(submitResult.body) ?: "提交失败（${submitResult.httpCode}）")
                return@launch
            }

            val doneMessage = if (editingFormId > 0) "退还单已更新" else "退还申请已提交"
            Toast.makeText(this@AssetReturnFormActivity, doneMessage, Toast.LENGTH_SHORT).show()
            clearForm()
            loadHistory()
        }
    }

    private fun loadHistory() {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.listAssetReturnForms(baseUrl, token)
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
        val formNo = jsonText(item, "form_no") ?: "#$id"
        val statusLabel = jsonText(item, "status_label").orEmpty()
        val assetObj = item.optJSONObject("asset")
        val tag = jsonText(assetObj, "asset_tag").orEmpty()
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

        card.addView(TextView(this).apply {
            text = "$formNo · $tag"
            setTextColor(0xFF212121.toInt())
            textSize = 15f
        })
        card.addView(TextView(this).apply {
            text = "状态：$statusLabel"
            setTextColor(0xFF616161.toInt())
            textSize = 13f
            setPadding(0, 8, 0, 0)
        })
        card.addView(TextView(this).apply {
            text = "提交时间：$createdAt"
            setTextColor(0xFF9E9E9E.toInt())
            textSize = 12f
            setPadding(0, 4, 0, 0)
        })
        if (reviewNote.isNotBlank()) {
            card.addView(TextView(this).apply {
                text = "管理员意见：$reviewNote"
                setTextColor(0xFFD32F2F.toInt())
                textSize = 12f
                setPadding(0, 6, 0, 0)
            })
        }

        card.setOnClickListener { showDetail(id) }

        return card
    }

    /** 拉取退还单详情并弹窗展示完整信息（历史记录点击进入）。 */
    private fun showDetail(formId: Int) {
        lifecycleScope.launch {
            val result = withContext(Dispatchers.IO) {
                SnipeItApi.getAssetReturnForm(baseUrl, token, formId)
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
        val asset = detail.optJSONObject("asset")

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
        addLine("部门名称", jsonText(applicant, "department"))
        addLine("姓名", jsonText(applicant, "name"))
        addLine("员工号", jsonText(applicant, "employee_number"))
        addLine("手机号码", jsonText(applicant, "phone"))
        addLine("办公地点", jsonText(applicant, "office_location"))
        addLine("设备型号", jsonText(asset, "device_model"))
        addLine("资产号", jsonText(asset, "asset_tag"))
        addLine("序列号", jsonText(asset, "serial"))
        addLine("补充说明", jsonText(detail, "extra_note"))
        addLine("提交时间", jsonText(detail, "created_at"))
        addLine("管理员意见", jsonText(detail, "review_note"))
        addLine("签字时间", jsonText(detail, "signed_at"))
        addLine("回收时间", jsonText(detail, "returned_at"))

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
            .setTitle(jsonText(detail, "form_no") ?: "退还单 #$formId")
            .setView(scroll)

        if (editable) {
            builder.setNegativeButton("关闭", null)
            builder.setPositiveButton("修改退还单") { _, _ -> startEdit(formId, detail) }
        } else {
            builder.setPositiveButton("关闭", null)
        }

        builder.show()
    }

    /** 把退还单内容载入上方表单，进入修改模式（仅 draft/submitted/returned）。 */
    private fun startEdit(formId: Int, detail: JSONObject) {
        val applicant = detail.optJSONObject("applicant")
        val asset = detail.optJSONObject("asset")

        departmentEdit.setText(jsonText(applicant, "department").orEmpty())
        nameEdit.setText(jsonText(applicant, "name").orEmpty())
        employeeEdit.setText(jsonText(applicant, "employee_number").orEmpty())
        phoneEdit.setText(jsonText(applicant, "phone").orEmpty())
        locationEdit.setText(jsonText(applicant, "office_location").orEmpty())
        noteEdit.setText(jsonText(detail, "extra_note").orEmpty())

        val assetId = asset?.optInt("asset_id", -1) ?: -1
        if (assetId > 0) {
            val item = Returnable(
                id = assetId,
                tag = jsonText(asset, "asset_tag").orEmpty(),
                serial = jsonText(asset, "serial").orEmpty(),
                model = jsonText(asset, "device_model").orEmpty(),
            )
            selectedAsset = item
            modelDropdown.setText("${item.model} · ${item.tag}", false)
            assetTagEdit.setText(item.tag)
            serialEdit.setText(item.serial)
        }

        editingFormId = formId
        // 防御：本地已新签（newSignature 非空）时，不被异步重载清空
        if (newSignature == null) {
            editingSignature = jsonText(detail, "signature_data")
        }
        submitButton.text = "保存并重新提交"
        errorText.visibility = View.GONE
        // 展示签名预览：新签优先，未重签则沿用原签名
        val previewSig = newSignature ?: editingSignature
        if (previewSig != null) {
            showSignaturePreview(previewSig)
        } else {
            signaturePreview.visibility = View.GONE
            signaturePlaceholder.visibility = View.VISIBLE
        }

        findViewById<androidx.core.widget.NestedScrollView>(R.id.formScroll).fullScroll(View.FOCUS_UP)
        Toast.makeText(this, "正在修改 ${jsonText(detail, "form_no") ?: "退还单 #$formId"}", Toast.LENGTH_SHORT).show()
    }

    private fun decodeSignature(data: String?): Bitmap? {
        if (data.isNullOrBlank()) {
            return null
        }
        return try {
            val pure = data.substringAfter("base64,", data)
            val bytes = Base64.decode(pure, Base64.DEFAULT)
            BitmapFactory.decodeByteArray(bytes, 0, bytes.size)
        } catch (e: Exception) {
            null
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

    /** 读取 JSON 文本字段，null/空白统一返回 null，避免界面出现 "null"。 */
    private fun jsonText(obj: JSONObject?, key: String): String? {
        if (obj == null || !obj.has(key) || obj.isNull(key)) return null
        return obj.optString(key).takeIf { it.isNotBlank() && it != "null" }
    }

    private fun clearForm() {
        departmentEdit.setText("")
        nameEdit.setText("")
        employeeEdit.setText("")
        phoneEdit.setText("")
        locationEdit.setText("")
        modelDropdown.setText("")
        assetTagEdit.setText("")
        serialEdit.setText("")
        noteEdit.setText("")
        newSignature = null
        editingSignature = null
        signaturePreview.visibility = View.GONE
        signaturePlaceholder.visibility = View.VISIBLE
        selectedAsset = null
        editingFormId = -1
        editingSignature = null
        targetUserId = -1
        submitButton.text = "提交退还申请"
        // 回到「本人」视角，重新载入当前登录账号的可退还资产
        loadReturnableAssets()
    }

    private fun showError(message: String) {
        errorText.text = message
        errorText.visibility = View.VISIBLE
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

    private fun handleUnauthorized(httpCode: Int): Boolean {
        if (httpCode != 401) return false
        AuthStateStorage(this).clear(session.profile)
        Toast.makeText(this, "登录已失效，请重新登录", Toast.LENGTH_LONG).show()
        startActivity(Intent(this, LoginActivity::class.java))
        finish()
        return true
    }
}

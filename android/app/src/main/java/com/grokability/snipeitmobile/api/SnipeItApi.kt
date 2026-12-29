package com.grokability.snipeitmobile.api

import java.io.BufferedReader
import java.io.OutputStreamWriter
import java.net.HttpURLConnection
import java.net.URL

object SnipeItApi {
    data class ApiResult(
        val httpCode: Int,
        val body: String?
    )

    private fun readBody(reader: BufferedReader, maxChars: Int): String {
        val buffer = CharArray(1024)
        val out = StringBuilder()

        while (out.length < maxChars) {
            val read = reader.read(buffer, 0, minOf(buffer.size, maxChars - out.length))
            if (read <= 0) {
                break
            }
            out.append(buffer, 0, read)
        }

        return out.toString()
    }

    fun requestJson(
        method: String,
        baseUrl: String,
        path: String,
        accessToken: String? = null,
        jsonBody: String? = null
    ): ApiResult {
        val url = URL("${baseUrl.trimEnd('/')}/${path.trimStart('/')}")
        val connection = url.openConnection() as HttpURLConnection
        connection.requestMethod = method
        connection.connectTimeout = 15000
        connection.readTimeout = 30000
        connection.setRequestProperty("Accept", "application/json")

        if (!accessToken.isNullOrBlank()) {
            connection.setRequestProperty("Authorization", "Bearer $accessToken")
        }

        if (!jsonBody.isNullOrBlank()) {
            connection.setRequestProperty("Content-Type", "application/json")
            connection.doOutput = true
            OutputStreamWriter(connection.outputStream).use { writer ->
                writer.write(jsonBody)
            }
        }

        val code = connection.responseCode
        val stream = if (code >= 400) connection.errorStream else connection.inputStream
        val body = stream?.bufferedReader()?.use { readBody(it, 512 * 1024) }

        connection.disconnect()
        return ApiResult(code, body)
    }

    fun getJson(
        baseUrl: String,
        path: String,
        accessToken: String? = null
    ): ApiResult {
        return requestJson("GET", baseUrl, path, accessToken)
    }

    fun postJson(
        baseUrl: String,
        path: String,
        accessToken: String? = null,
        jsonBody: String = "{}"
    ): ApiResult {
        return requestJson("POST", baseUrl, path, accessToken, jsonBody)
    }

    fun logout(baseUrl: String, accessToken: String): Int {
        return postJson(baseUrl, "/api/v1/logout", accessToken, "{}").httpCode
    }

    fun pingAccountRequests(baseUrl: String, accessToken: String): ApiResult {
        return getJson(baseUrl, "/api/v1/account/requests", accessToken)
    }

    fun pingRequestablesAccessories(baseUrl: String, accessToken: String): ApiResult {
        return getJson(baseUrl, "/api/v1/account/requestable/accessories", accessToken)
    }

    fun pingRequestablesConsumables(baseUrl: String, accessToken: String): ApiResult {
        return getJson(baseUrl, "/api/v1/account/requestable/consumables", accessToken)
    }

    fun pingRequestablesComponents(baseUrl: String, accessToken: String): ApiResult {
        return getJson(baseUrl, "/api/v1/account/requestable/components", accessToken)
    }

    fun pingRequestablesHardware(baseUrl: String, accessToken: String): ApiResult {
        return getJson(baseUrl, "/api/v1/account/requestable/hardware", accessToken)
    }

    fun pingRequestablesModels(baseUrl: String, accessToken: String): ApiResult {
        return getJson(baseUrl, "/api/v1/account/requestable/models", accessToken)
    }

    fun requestAccessory(baseUrl: String, accessToken: String, accessoryId: Int, quantity: Int?, notes: String?): ApiResult {
        val json = buildString {
            append("{")
            var wrote = false

            if (quantity != null) {
                append("\"quantity\":")
                append(quantity)
                wrote = true
            }

            if (!notes.isNullOrBlank()) {
                if (wrote) {
                    append(",")
                }
                val escaped = notes.replace("\\", "\\\\").replace("\"", "\\\"")
                append("\"notes\":\"")
                append(escaped)
                append("\"")
            }

            append("}")
        }

        return postJson(baseUrl, "/api/v1/account/request/accessory/$accessoryId", accessToken, json)
    }

    fun requestComponent(
        baseUrl: String,
        accessToken: String,
        componentId: Int,
        targetAssetId: Int?,
        quantity: Int?,
        notes: String?
    ): ApiResult {
        val json = buildString {
            append("{")
            var wrote = false

            if (targetAssetId != null) {
                append("\"target_asset_id\":")
                append(targetAssetId)
                wrote = true
            }

            if (quantity != null) {
                if (wrote) {
                    append(",")
                }
                append("\"quantity\":")
                append(quantity)
                wrote = true
            }

            if (!notes.isNullOrBlank()) {
                if (wrote) {
                    append(",")
                }
                val escaped = notes.replace("\\", "\\\\").replace("\"", "\\\"")
                append("\"notes\":\"")
                append(escaped)
                append("\"")
            }

            append("}")
        }

        return postJson(baseUrl, "/api/v1/account/request/component/$componentId", accessToken, json)
    }

    fun requestConsumable(baseUrl: String, accessToken: String, consumableId: Int): ApiResult {
        return postJson(baseUrl, "/api/v1/account/request/consumable/$consumableId", accessToken, "{}")
    }

    fun requestAsset(baseUrl: String, accessToken: String, assetId: Int): ApiResult {
        return postJson(baseUrl, "/api/v1/account/request/$assetId", accessToken, "{}")
    }

    fun fulfillCheckoutRequest(baseUrl: String, accessToken: String, requestId: Int, note: String?): ApiResult {
        val json = if (note.isNullOrBlank()) {
            "{}"
        } else {
            val escaped = note.replace("\\", "\\\\").replace("\"", "\\\"")
            "{\"note\":\"$escaped\"}"
        }

        return postJson(baseUrl, "/api/v1/requests/$requestId/fulfill", accessToken, json)
    }

    fun rejectCheckoutRequest(baseUrl: String, accessToken: String, requestId: Int, reason: String): ApiResult {
        val escaped = reason.replace("\\", "\\\\").replace("\"", "\\\"")
        val json = "{\"reason\":\"$escaped\"}"
        return postJson(baseUrl, "/api/v1/requests/$requestId/reject", accessToken, json)
    }

    fun listRequests(baseUrl: String, accessToken: String, offset: Int = 0, limit: Int = 20): ApiResult {
        val url = "/api/v1/requests?offset=$offset&limit=$limit"
        return getJson(baseUrl, url, accessToken)
    }

    // ---- MOB-2b：盘点与建档草稿（全部复用已交付端点，后端零改动） ----

    fun getCapabilities(baseUrl: String, accessToken: String): ApiResult {
        return getJson(baseUrl, "/api/v1/mobile/capabilities", accessToken)
    }

    fun getAssetByTag(baseUrl: String, accessToken: String, tag: String): ApiResult {
        return getJson(baseUrl, "/api/v1/hardware/bytag/${encodePath(tag)}", accessToken)
    }

    fun getAssetBySerial(baseUrl: String, accessToken: String, serial: String): ApiResult {
        return getJson(baseUrl, "/api/v1/hardware/byserial/${encodePath(serial)}", accessToken)
    }

    fun auditAsset(baseUrl: String, accessToken: String, assetId: Int, note: String?): ApiResult {
        val json = if (note.isNullOrBlank()) {
            "{}"
        } else {
            "{\"note\":\"${escape(note)}\"}"
        }
        return postJson(baseUrl, "/api/v1/hardware/$assetId/audit", accessToken, json)
    }

    fun createSubmission(
        baseUrl: String,
        accessToken: String,
        scanKind: String,
        scanValue: String,
        assetTag: String,
        modelId: Int,
        statusId: Int,
        serial: String? = null,
        locationId: Int? = null,
        proposedName: String? = null,
        proposedNotes: String? = null,
    ): ApiResult {
        val body = buildString {
            append("{\"scan_kind\":\"").append(escape(scanKind)).append('"')
            append(",\"scan_value\":\"").append(escape(scanValue)).append('"')
            append(",\"asset_tag\":\"").append(escape(assetTag)).append('"')
            append(",\"model_id\":").append(modelId)
            append(",\"status_id\":").append(statusId)
            if (!serial.isNullOrBlank()) {
                append(",\"serial\":\"").append(escape(serial)).append('"')
            }
            if (locationId != null) {
                append(",\"location_id\":").append(locationId)
            }
            if (!proposedName.isNullOrBlank() || !proposedNotes.isNullOrBlank()) {
                append(",\"proposed_fields\":{")
                var wrote = false
                if (!proposedName.isNullOrBlank()) {
                    append("\"name\":\"").append(escape(proposedName)).append('"')
                    wrote = true
                }
                if (!proposedNotes.isNullOrBlank()) {
                    if (wrote) append(',')
                    append("\"notes\":\"").append(escape(proposedNotes)).append('"')
                }
                append('}')
            }
            append('}')
        }
        return postJson(baseUrl, "/api/v1/asset-creation-submissions", accessToken, body)
    }

    fun listSubmissions(
        baseUrl: String,
        accessToken: String,
        status: String = "pending",
        offset: Int = 0,
        limit: Int = 50,
    ): ApiResult {
        val url = "/api/v1/asset-creation-submissions?status=$status&offset=$offset&limit=$limit"
        return getJson(baseUrl, url, accessToken)
    }

    fun reviewSubmission(
        baseUrl: String,
        accessToken: String,
        submissionId: Int,
        decision: String,
        reviewNote: String? = null,
    ): ApiResult {
        val body = buildString {
            append("{\"decision\":\"").append(escape(decision)).append('"')
            if (!reviewNote.isNullOrBlank()) {
                append(",\"review_note\":\"").append(escape(reviewNote)).append('"')
            }
            append('}')
        }
        return postJson(baseUrl, "/api/v1/asset-creation-submissions/$submissionId/review", accessToken, body)
    }

    fun listModels(baseUrl: String, accessToken: String, limit: Int = 50): ApiResult {
        return getJson(baseUrl, "/api/v1/models?limit=$limit", accessToken)
    }

    fun listStatuslabels(baseUrl: String, accessToken: String, limit: Int = 50): ApiResult {
        return getJson(baseUrl, "/api/v1/statuslabels?limit=$limit", accessToken)
    }

    // ---- ARF: 资产领用申请单（表单式） ----

    fun listAssetRequestForms(baseUrl: String, accessToken: String, status: String? = null): ApiResult {
        val query = if (status.isNullOrBlank()) "" else "?status=${encodePath(status)}"
        return requestJson("GET", baseUrl, "/api/v1/asset-request-forms$query", accessToken)
    }

    fun getMyProfile(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-request-forms/my-profile", accessToken)

    /** 按姓名/员工号查询现有用户，用于申请表单放大镜填充。 */
    fun lookupUser(baseUrl: String, accessToken: String, keyword: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-request-forms/lookup-user?keyword=${encodePath(keyword)}", accessToken)

    fun getAssetRequestFormOptions(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-request-forms/form-options", accessToken)

    fun getAssetFormPendingCount(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-request-forms/pending-count", accessToken)

    fun createAssetRequestForm(baseUrl: String, accessToken: String, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/asset-request-forms", accessToken, jsonBody)

    fun updateAssetRequestForm(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("PATCH", baseUrl, "/api/v1/asset-request-forms/$id", accessToken, jsonBody)

    fun getAssetRequestForm(baseUrl: String, accessToken: String, id: Int): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-request-forms/$id", accessToken)

    fun submitAssetRequestForm(baseUrl: String, accessToken: String, id: Int): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/asset-request-forms/$id/submit", accessToken, "{}")

    fun signAssetRequestForm(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/asset-request-forms/$id/sign", accessToken, jsonBody)

    fun reviewAssetRequestForm(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/asset-request-forms/$id/review", accessToken, jsonBody)

    fun getPendingAssetRequestForms(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-request-forms/pending", accessToken)

    fun getAssignableAssets(baseUrl: String, accessToken: String, formId: Int): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-request-forms/$formId/assignable-assets", accessToken)

    fun getAssignableAssetsByModel(baseUrl: String, accessToken: String, modelId: Int): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-request-forms/assignable-assets?model_id=$modelId", accessToken)

    fun getAssignableModels(baseUrl: String, accessToken: String, categoryId: Int): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-request-forms/assignable-models?category_id=$categoryId", accessToken)

    fun getPendingAssetReturnForms(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-return-forms/pending", accessToken)

    // ---- CRF: 耗材申请单（表单式） ----

    fun getConsumableRequestFormOptions(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/consumable-request-forms/form-options", accessToken)

    fun getConsumableMyProfile(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/consumable-request-forms/my-profile", accessToken)

    /** 按姓名/员工号查询现有用户，用于耗材申请表单放大镜填充。 */
    fun lookupConsumableUser(baseUrl: String, accessToken: String, keyword: String): ApiResult =
        requestJson(
            "GET",
            baseUrl,
            "/api/v1/consumable-request-forms/lookup-user?keyword=${encodePath(keyword)}",
            accessToken,
        )

    fun listConsumableRequestForms(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/consumable-request-forms", accessToken)

    /** 管理员待办：待查看/待分配/待签字/待终审的耗材申请单。 */
    fun listConsumablePending(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/consumable-request-forms/pending", accessToken)

    fun createConsumableRequestForm(baseUrl: String, accessToken: String, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/consumable-request-forms", accessToken, jsonBody)

    fun updateConsumableRequestForm(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("PATCH", baseUrl, "/api/v1/consumable-request-forms/$id", accessToken, jsonBody)

    fun getConsumableRequestForm(baseUrl: String, accessToken: String, id: Int): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/consumable-request-forms/$id", accessToken)

    fun submitConsumableRequestForm(baseUrl: String, accessToken: String, id: Int): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/consumable-request-forms/$id/submit", accessToken, "{}")

    fun signConsumableRequestForm(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/consumable-request-forms/$id/sign", accessToken, jsonBody)

    fun reviewConsumableRequestForm(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/consumable-request-forms/$id/review", accessToken, jsonBody)

    // ---- CPO: 耗材采购单与入库审批 ----

    /** 审批侧待办数量（耗材申请单）。 */
    fun getConsumableRequestPendingCount(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/consumable-request-forms/pending-count", accessToken)

    /** 审批侧待办数量（耗材采购单）。 */
    fun getConsumablePurchasePendingCount(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/consumable-purchases/pending-count", accessToken)

    /** scope=pending 为待我审批，scope=stockin 为待我确认入库。 */
    fun listConsumablePurchases(baseUrl: String, accessToken: String, scope: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/consumable-purchases?scope=$scope", accessToken)

    fun getConsumablePurchase(baseUrl: String, accessToken: String, id: Int): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/consumable-purchases/$id", accessToken)

    fun approveConsumablePurchase(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/consumable-purchases/$id/leader-approve", accessToken, jsonBody)

    fun returnConsumablePurchase(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/consumable-purchases/$id/leader-return", accessToken, jsonBody)

    fun rejectConsumablePurchase(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/consumable-purchases/$id/leader-reject", accessToken, jsonBody)

    fun approveConsumableStockIn(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/consumable-purchases/$id/approve-stockin", accessToken, jsonBody)

    fun returnConsumableStockIn(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/consumable-purchases/$id/return-stockin", accessToken, jsonBody)

    fun submitConsumableStockIn(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/consumable-purchases/$id/stockin", accessToken, jsonBody)

    // ---- ARF: 资产退还单（表单式） ----

    fun listAssetReturnForms(baseUrl: String, accessToken: String, status: String? = null): ApiResult {
        val query = if (status.isNullOrBlank()) "" else "?status=${encodePath(status)}"
        return requestJson("GET", baseUrl, "/api/v1/asset-return-forms$query", accessToken)
    }

    fun getReturnableAssets(baseUrl: String, accessToken: String): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-return-forms/returnable-assets", accessToken)

    /** 指定员工的已领用资产（代填退还单时使用）。 */
    fun getUserAssets(baseUrl: String, accessToken: String, userId: Int): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-return-forms/user-assets?user_id=$userId", accessToken)

    fun createAssetReturnForm(baseUrl: String, accessToken: String, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/asset-return-forms", accessToken, jsonBody)

    fun getAssetReturnForm(baseUrl: String, accessToken: String, id: Int): ApiResult =
        requestJson("GET", baseUrl, "/api/v1/asset-return-forms/$id", accessToken)

    fun updateAssetReturnForm(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("PATCH", baseUrl, "/api/v1/asset-return-forms/$id", accessToken, jsonBody)

    fun submitAssetReturnForm(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/asset-return-forms/$id/submit", accessToken, jsonBody)

    fun reviewAssetReturnForm(baseUrl: String, accessToken: String, id: Int, jsonBody: String): ApiResult =
        requestJson("POST", baseUrl, "/api/v1/asset-return-forms/$id/review", accessToken, jsonBody)

    private fun escape(raw: String): String = raw.replace("\\", "\\\\").replace("\"", "\\\"")

    private fun encodePath(value: String): String =
        java.net.URLEncoder.encode(value, "UTF-8").replace("+", "%20")
}

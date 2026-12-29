package com.grokability.snipeitmobile.ui

import android.content.Context
import android.view.View
import android.widget.LinearLayout
import android.widget.TextView
import com.google.android.material.button.MaterialButton
import org.json.JSONObject

/**
 * 耗材采购入库（HCCG）App 端共享工具：响应解析 + 卡片视图构建。
 *
 * 集中处理本项目 API 的一个关键约定：`$request->validate()` 失败由异常处理器渲染为
 * **HTTP 200 + body.status=error**（而非 422），因此写操作是否成功必须看 body.status，
 * 不能只看 HTTP 状态码。手动 `return ... 422/409/500` 的错误同样带 status=error。
 */
object HccgUi {

    /** 取列表响应的 payload.rows。 */
    fun rowsOf(body: String?): List<JSONObject> {
        if (body.isNullOrBlank()) {
            return emptyList()
        }
        val json = runCatching { JSONObject(body) }.getOrNull() ?: return emptyList()
        val payload = json.optJSONObject("payload") ?: json
        val rows = payload.optJSONArray("rows") ?: return emptyList()
        return (0 until rows.length()).mapNotNull { rows.optJSONObject(it) }
    }

    /** 取详情响应的 payload（单对象）。 */
    fun payloadOf(body: String?): JSONObject? {
        if (body.isNullOrBlank()) {
            return null
        }
        return runCatching { JSONObject(body).optJSONObject("payload") }.getOrNull()
    }

    /** 响应顶层 status（success / error）。注意：签字状态接口的 status 是订单状态，勿用此判定。 */
    fun statusOf(body: String?): String {
        if (body.isNullOrBlank()) {
            return ""
        }
        return runCatching { JSONObject(body).optString("status", "") }.getOrDefault("")
    }

    /** 写操作是否成功（看 body.status == "success"）。 */
    fun isSuccess(body: String?): Boolean = statusOf(body) == "success"

    /**
     * 从错误响应提取可读消息。messages 可能是字符串（手动 4xx/5xx）或对象（校验失败，字段→数组）。
     */
    fun errorMessageOf(body: String?): String? {
        if (body.isNullOrBlank()) {
            return null
        }
        val json = runCatching { JSONObject(body) }.getOrNull() ?: return null
        val fromMessages = when (val messages = json.opt("messages")) {
            is String -> messages.takeIf { it.isNotBlank() && it != "null" }
            is JSONObject -> {
                val parts = mutableListOf<String>()
                val keys = messages.keys()
                while (keys.hasNext()) {
                    val key = keys.next()
                    val arr = messages.optJSONArray(key)
                    if (arr != null) {
                        for (i in 0 until arr.length()) {
                            arr.optString(i).takeIf { it.isNotBlank() }?.let { parts += it }
                        }
                    } else {
                        messages.optString(key).takeIf { it.isNotBlank() && it != "null" }?.let { parts += it }
                    }
                }
                parts.joinToString("；").ifBlank { null }
            }
            else -> null
        }
        if (!fromMessages.isNullOrBlank()) {
            return fromMessages
        }
        val top = json.optString("message", "")
        return top.takeIf { it.isNotBlank() && it != "null" }
    }

    /** 安全取字符串，过滤 null / 空串 / 字面量 "null"。 */
    fun jsonText(obj: JSONObject?, key: String): String? {
        if (obj == null || !obj.has(key) || obj.isNull(key)) {
            return null
        }
        return obj.optString(key).takeIf { it.isNotBlank() && it != "null" }
    }

    // ---- 视图构建（风格与 AssetApprovalActivity 一致） ----

    fun card(ctx: Context): LinearLayout = LinearLayout(ctx).apply {
        orientation = LinearLayout.VERTICAL
        setPadding(dp(ctx, 24), dp(ctx, 20), dp(ctx, 24), dp(ctx, 20))
        setBackgroundColor(0xFFFFFFFF.toInt())
        layoutParams = LinearLayout.LayoutParams(
            LinearLayout.LayoutParams.MATCH_PARENT,
            LinearLayout.LayoutParams.WRAP_CONTENT,
        ).apply { bottomMargin = dp(ctx, 12) }
    }

    fun title(ctx: Context, left: String, statusLabel: String): TextView = TextView(ctx).apply {
        text = if (statusLabel.isBlank()) left else "$left · $statusLabel"
        textSize = 15f
        setTextColor(0xFF212121.toInt())
    }

    fun sub(ctx: Context, text: String, color: Int = 0xFF616161.toInt()): TextView = TextView(ctx).apply {
        this.text = text
        textSize = 13f
        setTextColor(color)
        setPadding(0, dp(ctx, 6), 0, 0)
    }

    fun hint(ctx: Context, text: String): TextView = TextView(ctx).apply {
        this.text = text
        textSize = 13f
        gravity = android.view.Gravity.CENTER
        setTextColor(0xFF9E9E9E.toInt())
        setPadding(0, dp(ctx, 24), 0, dp(ctx, 24))
    }

    fun actionRow(ctx: Context): LinearLayout = LinearLayout(ctx).apply {
        orientation = LinearLayout.HORIZONTAL
        setPadding(0, dp(ctx, 12), 0, 0)
    }

    fun actionButton(ctx: Context, text: String, onClick: () -> Unit): MaterialButton =
        MaterialButton(ctx, null, com.google.android.material.R.attr.materialButtonOutlinedStyle).apply {
            this.text = text
            textSize = 12f
            minWidth = 0
            minimumWidth = 0
            setPadding(dp(ctx, 24), 0, dp(ctx, 24), 0)
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.WRAP_CONTENT,
                dp(ctx, 40),
            ).apply { marginEnd = dp(ctx, 8) }
            setOnClickListener { onClick() }
        }

    fun dp(ctx: Context, value: Int): Int = (value * ctx.resources.displayMetrics.density).toInt()
}

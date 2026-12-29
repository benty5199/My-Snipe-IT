package com.grokability.snipeitmobile.ui

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.util.Base64
import android.view.View
import android.widget.ImageView
import android.widget.TextView

/**
 * 管理员审批签字区的视图集合（资产申请 / 资产退还审批详情共用）。
 *
 * 与布局中的 5 个 id 一一对应：reviewerSignatureBlock / reviewerSignTrigger /
 * reviewerSignPreview / reviewerSignPlaceholder / reviewerSignStatusText。
 */
data class ReviewerSignatureViews(
    val block: View,
    val trigger: View,
    val preview: ImageView,
    val placeholder: TextView,
    val statusText: TextView,
)

/**
 * 管理员审批签字区渲染工具。
 *
 * 逻辑与耗材申请单（ConsumableRequestFormActivity 的 renderReviewerSignature）一致：
 * 未签字显示可点击占位（点击唤起横屏签字板），已签字显示签名图 + 签字人/时间；
 * 签字板回调后由 Activity 调 [showPreview] 即时刷新预览。
 */
object ReviewerSignatureUi {

    /** 未签字时的提示文案（审批通过前必须先签字）。 */
    private const val HINT_UNSIGNED = "通过前请先完成管理员电子签字"

    /**
     * 渲染签字区。
     *
     * @param visible 是否展示（申请单 = approvalMode && status == "signed"；退还单 = status == "viewed"）
     * @param hasSignature 服务端是否已有管理员签字（reviewer_has_signature）
     * @param signatureData 服务端已存签名（base64 或 data URI），可为空
     * @param signedAt 签字时间
     * @param signerName 签字人姓名
     * @return 服务端是否已有签字，供「通过」按钮判断是否直接提交
     */
    fun render(
        views: ReviewerSignatureViews,
        visible: Boolean,
        hasSignature: Boolean,
        signatureData: String?,
        signedAt: String?,
        signerName: String?,
    ): Boolean {
        views.block.visibility = if (visible) View.VISIBLE else View.GONE
        if (!visible) {
            return false
        }

        val bitmap = decode(signatureData)

        if (hasSignature && bitmap != null) {
            views.placeholder.visibility = View.GONE
            views.preview.visibility = View.VISIBLE
            views.preview.setImageBitmap(bitmap)
            views.trigger.isClickable = false
            views.statusText.text = buildString {
                append("已签字")
                if (signedAt != null) append("（$signedAt）")
                if (!signerName.isNullOrBlank()) append(" · 签字人：$signerName")
            }
        } else {
            views.preview.visibility = View.GONE
            views.placeholder.visibility = View.VISIBLE
            views.trigger.isClickable = true
            views.statusText.text = HINT_UNSIGNED
        }

        return hasSignature
    }

    /**
     * 签字板返回后即时显示签名预览，并把提示改为「已签字」。
     *
     * @return 是否成功解码出签名图；解码失败时隐藏预览、把占位文案改为
     *         「签名已记录（预览不可用）」，避免出现「签名框内空白」的假象。
     */
    fun showPreview(views: ReviewerSignatureViews, signatureData: String, signedHint: String): Boolean {
        val bitmap = decode(signatureData)

        if (bitmap != null) {
            views.placeholder.visibility = View.GONE
            views.preview.visibility = View.VISIBLE
            views.preview.setImageBitmap(bitmap)
        } else {
            // 兜底：签名数据存在但无法渲染时，明确给出文案而不是留空。
            views.preview.visibility = View.GONE
            views.placeholder.visibility = View.VISIBLE
            views.placeholder.text = "签名已记录（预览不可用）"
        }

        views.statusText.text = signedHint

        return bitmap != null
    }

    /** 解码签名：兼容纯 base64 与 data URI（"data:image/png;base64,..."）两种形态。 */
    fun decode(signatureData: String?): Bitmap? {
        if (signatureData.isNullOrBlank()) {
            return null
        }

        return try {
            val pure = signatureData.substringAfter("base64,", signatureData)
            val bytes = Base64.decode(pure, Base64.DEFAULT)
            BitmapFactory.decodeByteArray(bytes, 0, bytes.size)
        } catch (e: Exception) {
            null
        }
    }
}

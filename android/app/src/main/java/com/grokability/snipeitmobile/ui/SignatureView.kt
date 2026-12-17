package com.grokability.snipeitmobile.ui

import android.content.Context
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Paint
import android.graphics.Path
import android.os.Build
import android.util.AttributeSet
import android.util.Base64
import android.view.MotionEvent
import android.view.View
import java.io.ByteArrayOutputStream

/**
 * 触屏手写签名控件（ARF MOB-2）。
 *
 * 用 Canvas + Path + MotionEvent 实现，不依赖第三方库。
 * 导出时：
 *  - 最长边缩放到 <= 600px
 *  - 优先 PNG（透明签名线条通常很小）
 *  - 若 PNG > 60KB，改 WebP 80（兼容 API 24）
 *  - 最终 > 200KB 返回 null，由调用方提示重签
 */
class SignatureView @JvmOverloads constructor(
    context: Context,
    attrs: AttributeSet? = null,
) : View(context, attrs) {

    private val path = Path()
    private val paint = Paint().apply {
        isAntiAlias = true
        color = Color.BLACK
        style = Paint.Style.STROKE
        strokeWidth = 4f
        strokeCap = Paint.Cap.ROUND
        strokeJoin = Paint.Join.ROUND
    }

    private var lastX = 0f
    private var lastY = 0f
    private var hasContent = false

    override fun onDraw(canvas: Canvas) {
        super.onDraw(canvas)
        canvas.drawPath(path, paint)
    }

    override fun onTouchEvent(event: MotionEvent): Boolean {
        when (event.action) {
            MotionEvent.ACTION_DOWN -> {
                path.moveTo(event.x, event.y)
                lastX = event.x
                lastY = event.y
                hasContent = true
            }
            MotionEvent.ACTION_MOVE -> {
                val midX = (lastX + event.x) / 2f
                val midY = (lastY + event.y) / 2f
                path.quadTo(lastX, lastY, midX, midY)
                lastX = event.x
                lastY = event.y
                invalidate()
            }
            MotionEvent.ACTION_UP -> {
                hasContent = true
                invalidate()
            }
        }
        return true
    }

    /** 清空重签。 */
    fun clear() {
        path.reset()
        hasContent = false
        invalidate()
    }

    fun isEmpty(): Boolean = !hasContent

    /**
     * 导出压缩后的签名 PNG/WebP，base64 编码。
     * 无内容或超过 200KB 返回 null。
     */
    fun exportBase64(): String? {
        if (!hasContent) {
            return null
        }

        // 导出时尺寸可能因沉浸 inset 异步变更暂未就绪：
        // 优先用自身宽高，为 0 时用父容器尺寸兜底，避免首次保存静默返回空。
        var w = width
        var h = height
        if (w == 0 || h == 0) {
            val parent = parent as? View
            w = parent?.width ?: 0
            h = parent?.height ?: 0
        }
        if (w == 0 || h == 0) {
            return null
        }

        val raw = Bitmap.createBitmap(w, h, Bitmap.Config.ARGB_8888)
        val canvas = Canvas(raw)
        canvas.drawColor(Color.WHITE)
        canvas.drawPath(path, paint)

        val maxSide = maxOf(raw.width, raw.height)
        val scaled = if (maxSide > 600) {
            val ratio = 600f / maxSide
            Bitmap.createScaledBitmap(
                raw,
                (raw.width * ratio).toInt().coerceAtLeast(1),
                (raw.height * ratio).toInt().coerceAtLeast(1),
                true,
            )
        } else {
            raw
        }

        val pngOut = ByteArrayOutputStream()
        scaled.compress(Bitmap.CompressFormat.PNG, 100, pngOut)
        var bytes = pngOut.toByteArray()

        if (bytes.size > 60 * 1024) {
            val webpOut = ByteArrayOutputStream()
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                scaled.compress(Bitmap.CompressFormat.WEBP_LOSSY, 80, webpOut)
            } else {
                @Suppress("DEPRECATION")
                scaled.compress(Bitmap.CompressFormat.WEBP, 80, webpOut)
            }
            if (webpOut.size() > 0) {
                bytes = webpOut.toByteArray()
            }
        }

        if (bytes.size > 200 * 1024) {
            return null
        }

        return Base64.encodeToString(bytes, Base64.NO_WRAP)
    }
}

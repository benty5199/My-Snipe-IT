package com.grokability.snipeitmobile.ui

import android.content.Context
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.Typeface
import android.text.Spannable
import android.text.SpannableStringBuilder
import android.text.style.ReplacementSpan
import android.view.View
import android.widget.TextView
import androidx.core.content.ContextCompat
import com.google.android.material.tabs.TabLayout
import com.grokability.snipeitmobile.R
import java.util.WeakHashMap
import kotlin.math.max

/**
 * 统一的角标渲染工具（内联角标）。
 *
 * 角标以 [ReplacementSpan] 直接绘制在控件文案末尾（紧随文字），因此：
 *   - 位置随文字长度自动适配，永远贴在文字后面，不会跑到边框或离文字过远；
 *   - 只追加一个 span，**不改变控件原有文案与字号**，不会出现字号不一致/换行/重叠；
 *   - 全部在控件自身绘制范围内完成，不存在浮标被父容器裁剪的问题。
 *
 * 约定：
 *   - count > 0 显示角标；count <= 0 还原为纯文案。
 *   - 必须在主线程调用（涉及 View 文本更新）。
 */
object BadgeDot {

    /** 记录控件/标签的原始文案，避免角标文案被反复叠加。 */
    private val baseLabels = WeakHashMap<View, String>()

    /** 给按钮等 [TextView] 设置数量角标（紧随文案）。 */
    fun apply(anchor: View, count: Int) {
        if (anchor !is TextView) {
            return
        }
        val base = baseLabels.getOrPut(anchor) { anchor.text?.toString()?.trimEnd().orEmpty() }
        anchor.text = decorate(base, count, anchor.context)
    }

    /** 给 TabLayout 的 Tab 设置数量角标（紧随标签文字）。 */
    fun applyToTab(tab: TabLayout.Tab?, count: Int) {
        val view = tab?.view ?: return
        val base = baseLabels.getOrPut(view) { tab.text?.toString()?.trimEnd().orEmpty() }
        tab.text = decorate(base, count, view.context)
    }

    private fun decorate(base: String, count: Int, context: Context): CharSequence {
        if (count <= 0) {
            return base
        }
        val label = if (count > 999) "999+" else count.toString()
        // 追加一个空格承载角标 span，视觉上紧随文字。
        val builder = SpannableStringBuilder(base).append(" ")
        val span = CountBadgeSpan(
            label = label,
            background = ContextCompat.getColor(context, R.color.snipe_error),
            foreground = ContextCompat.getColor(context, R.color.snipe_on_primary),
        )
        builder.setSpan(span, base.length, builder.length, Spannable.SPAN_EXCLUSIVE_EXCLUSIVE)
        return builder
    }

    /**
     * 内联数量角标：绘制一个圆/胶囊形色块 + 数字，尺寸按所在文字字号等比推导，
     * 因此按钮 17sp 与标签 18sp 下的比例一致。
     */
    private class CountBadgeSpan(
        private val label: String,
        private val background: Int,
        private val foreground: Int,
    ) : ReplacementSpan() {

        /** 角标文字尺寸（相对所在文字字号的比例）。 */
        private fun badgeTextSize(paint: Paint): Float = paint.textSize * 0.58f

        /** 返回角标宽度；1~2 位数字时为圆形。 */
        private fun badgeWidth(paint: Paint): Float {
            val size = badgeTextSize(paint)
            val old = paint.textSize
            paint.textSize = size
            val textWidth = paint.measureText(label)
            paint.textSize = old
            return max(size * 1.55f, textWidth + size * 0.5f)
        }

        private fun gap(paint: Paint): Float = badgeTextSize(paint) * 0.35f

        override fun getSize(
            paint: Paint,
            text: CharSequence?,
            start: Int,
            end: Int,
            fm: Paint.FontMetricsInt?,
        ): Int = (badgeWidth(paint) + gap(paint)).toInt()

        override fun draw(
            canvas: Canvas,
            text: CharSequence?,
            start: Int,
            end: Int,
            x: Float,
            top: Int,
            baseline: Int,
            bottom: Int,
            paint: Paint,
        ) {
            val size = badgeTextSize(paint)
            val width = badgeWidth(paint)
            val height = size * 1.55f
            val left = x + gap(paint)
            val right = left + width
            // 略微上浮，形成上标效果，紧贴文字且不越出标签行高。
            val bottomY = baseline - size * 0.22f
            val topY = bottomY - height

            val bgPaint = Paint(paint).apply {
                color = background
                isAntiAlias = true
                style = Paint.Style.FILL
            }
            canvas.drawRoundRect(left, topY, right, bottomY, height / 2f, height / 2f, bgPaint)

            val fgPaint = Paint(paint).apply {
                color = foreground
                isAntiAlias = true
                textAlign = Paint.Align.CENTER
                textSize = size
                typeface = Typeface.DEFAULT_BOLD
            }
            val textBaseline = (topY + bottomY) / 2f - (fgPaint.descent() + fgPaint.ascent()) / 2f
            canvas.drawText(label, (left + right) / 2f, textBaseline, fgPaint)
        }
    }
}

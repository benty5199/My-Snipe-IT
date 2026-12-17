package com.grokability.snipeitmobile.ui

import android.content.Context
import android.content.Intent
import android.os.Bundle
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity
import com.google.android.material.appbar.MaterialToolbar
import com.grokability.snipeitmobile.R

/**
 * 配件 / 耗材 / 组件审批占位页：对应表单尚未定义。
 */
class PlaceholderApprovalActivity : AppCompatActivity() {

    companion object {
        private const val EXTRA_TITLE = "extra_title"

        fun intent(context: Context, title: String): Intent =
            Intent(context, PlaceholderApprovalActivity::class.java).putExtra(EXTRA_TITLE, title)
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_approval_placeholder)

        val category = intent.getStringExtra(EXTRA_TITLE).orEmpty().ifBlank { "审批" }

        findViewById<MaterialToolbar>(R.id.toolbar).apply {
            title = "${category}审批"
            setNavigationOnClickListener { finish() }
        }

        findViewById<TextView>(R.id.placeholderText).text =
            "${category}申请表单尚未定义，暂无可处理待办。"
    }
}

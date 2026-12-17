package com.grokability.snipeitmobile.ui

import android.content.Intent
import android.os.Bundle
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat
import com.google.android.material.button.MaterialButton
import com.grokability.snipeitmobile.R

/**
 * 全屏横屏手写签名页。
 *
 * 进入即锁定横屏（Manifest 声明 sensorLandscape），并隐藏系统栏以最大化画板空间。
 * 调用方通过 registerForActivityResult 启动：
 *  - RESULT_OK     -> data.getStringExtra(EXTRA_SIGNATURE) 为 base64 签名
 *  - RESULT_CANCELED -> 用户取消，无数据
 *
 * 画板与导出压缩复用 [SignatureView]（最长边 ≤600px，PNG/WebP，≤200KB）。
 */
class SignatureActivity : AppCompatActivity() {

    private lateinit var signatureView: SignatureView

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_signature)

        // 沉浸式全屏：隐藏状态栏与导航栏，最大化签名画板区域
        WindowCompat.setDecorFitsSystemWindows(window, false)
        WindowInsetsControllerCompat(window, window.decorView).apply {
            hide(WindowInsetsCompat.Type.systemBars())
            systemBarsBehavior = WindowInsetsControllerCompat.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE
        }

        signatureView = findViewById(R.id.signatureView)

        findViewById<MaterialButton>(R.id.btnClear).setOnClickListener { signatureView.clear() }
        findViewById<MaterialButton>(R.id.btnCancel).setOnClickListener {
            setResult(RESULT_CANCELED)
            finish()
        }
        findViewById<MaterialButton>(R.id.btnSave).setOnClickListener { saveAndFinish() }
    }

    private fun saveAndFinish() {
        val data = signatureView.exportBase64()
        if (data.isNullOrBlank()) {
            Toast.makeText(this, "请先手写签名", Toast.LENGTH_SHORT).show()
            return
        }
        setResult(RESULT_OK, Intent().putExtra(EXTRA_SIGNATURE, data))
        finish()
    }

    override fun onBackPressed() {
        // 系统返回键视为取消，避免误触丢失未保存签名无提示
        setResult(RESULT_CANCELED)
        super.onBackPressed()
    }

    companion object {
        const val EXTRA_SIGNATURE = "extra_signature"
    }
}

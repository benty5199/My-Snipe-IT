package com.grokability.snipeitmobile.ui

import android.app.PendingIntent
import android.content.Intent
import android.os.Bundle
import android.view.View
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity
import com.google.android.material.button.MaterialButton
import com.google.android.material.button.MaterialButtonToggleGroup
import com.google.android.material.textfield.TextInputEditText
import com.grokability.snipeitmobile.MainActivity
import com.grokability.snipeitmobile.R
import com.grokability.snipeitmobile.auth.AuthStateStorage
import com.grokability.snipeitmobile.auth.BaseUrlValidator
import com.grokability.snipeitmobile.auth.LanHttpConnectionBuilder
import com.grokability.snipeitmobile.auth.OAuthClientStorage
import com.grokability.snipeitmobile.auth.ServerProfile
import com.grokability.snipeitmobile.auth.ServerProfileStorage
import com.grokability.snipeitmobile.auth.SnipeItOAuth
import net.openid.appauth.AppAuthConfiguration
import net.openid.appauth.AuthorizationException
import net.openid.appauth.AuthorizationResponse
import net.openid.appauth.AuthorizationService
import net.openid.appauth.AuthState

/**
 * 登录引导页：配置内外网服务器与 OAuth Client，通过系统浏览器完成 Authorization Code + PKCE。
 * App 不收集账号密码，仅保存授权结果。
 */
class LoginActivity : AppCompatActivity() {
    private lateinit var authService: AuthorizationService
    private lateinit var authStateStorage: AuthStateStorage
    private lateinit var serverProfileStorage: ServerProfileStorage
    private lateinit var oauthClientStorage: OAuthClientStorage

    private lateinit var profileToggle: MaterialButtonToggleGroup
    private lateinit var serverEdit: TextInputEditText
    private lateinit var clientIdEdit: TextInputEditText
    private lateinit var errorText: TextView
    private lateinit var loginButton: MaterialButton

    private var profile: ServerProfile = ServerProfile.Internal

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        authService = AuthorizationService(
            this,
            AppAuthConfiguration.Builder()
                .setConnectionBuilder(LanHttpConnectionBuilder)
                .build(),
        )
        authStateStorage = AuthStateStorage(this)
        serverProfileStorage = ServerProfileStorage(this)
        oauthClientStorage = OAuthClientStorage(this)

        if (isAuthorized()) {
            goHome()
            return
        }

        setContentView(R.layout.activity_login)
        profileToggle = findViewById(R.id.profileToggle)
        serverEdit = findViewById(R.id.serverEdit)
        clientIdEdit = findViewById(R.id.clientIdEdit)
        errorText = findViewById(R.id.errorText)
        loginButton = findViewById(R.id.loginButton)

        profile = serverProfileStorage.getActiveProfile()
        profileToggle.check(if (profile == ServerProfile.Internal) R.id.btnInternal else R.id.btnExternal)
        loadProfileFields(profile)

        profileToggle.addOnButtonCheckedListener { _, checkedId, isChecked ->
            if (!isChecked) {
                return@addOnButtonCheckedListener
            }
            persistInputs()
            profile = if (checkedId == R.id.btnInternal) ServerProfile.Internal else ServerProfile.External
            serverProfileStorage.setActiveProfile(profile)
            loadProfileFields(profile)
            hideError()
        }

        loginButton.setOnClickListener { startLogin() }

        handleAuthorizationResult(intent)
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        handleAuthorizationResult(intent)
    }

    override fun onDestroy() {
        authService.dispose()
        super.onDestroy()
    }

    private fun loadProfileFields(target: ServerProfile) {
        serverEdit.setText(serverProfileStorage.getBaseUrl(target))
        clientIdEdit.setText(oauthClientStorage.getClientId(target))
    }

    private fun persistInputs() {
        serverProfileStorage.setBaseUrl(profile, serverEdit.text?.toString()?.trim().orEmpty())
        oauthClientStorage.setClientId(profile, clientIdEdit.text?.toString()?.trim().orEmpty())
        serverProfileStorage.setActiveProfile(profile)
    }

    private fun startLogin() {
        val baseUrl = serverEdit.text?.toString()?.trim().orEmpty()
        val clientId = clientIdEdit.text?.toString()?.trim().orEmpty()

        if (!BaseUrlValidator.isValid(baseUrl)) {
            showError("服务器地址需为 https://；仅内网/本机地址（192.168/10/127/localhost 等私有段）允许使用 http://")
            return
        }
        if (clientId.isBlank()) {
            showError("请填写 OAuth Client ID")
            return
        }

        persistInputs()
        hideError()

        val config = SnipeItOAuth.serviceConfiguration(baseUrl)
        val request = SnipeItOAuth.authorizationRequest(config, clientId)
        val completionIntent = Intent(this, LoginActivity::class.java)
        val pendingIntent = PendingIntent.getActivity(
            this,
            0,
            completionIntent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_MUTABLE,
        )
        authService.performAuthorizationRequest(request, pendingIntent)
    }

    private fun handleAuthorizationResult(intent: Intent) {
        val response = AuthorizationResponse.fromIntent(intent)
        val exception = AuthorizationException.fromIntent(intent)

        if (response == null && exception == null) {
            return
        }

        val state = AuthState(response, exception)

        if (exception != null) {
            authStateStorage.save(profile, state)
            showError(exception.errorDescription ?: exception.error ?: "授权失败")
            return
        }

        val tokenRequest = response!!.createTokenExchangeRequest()
        authService.performTokenRequest(tokenRequest) { tokenResponse, tokenException ->
            val updated = state.apply { update(tokenResponse, tokenException) }
            authStateStorage.save(profile, updated)
            runOnUiThread {
                if (tokenException != null || tokenResponse?.accessToken.isNullOrBlank()) {
                    showError(tokenException?.errorDescription ?: "获取访问令牌失败")
                } else {
                    goHome()
                }
            }
        }
    }

    private fun isAuthorized(): Boolean {
        val active = serverProfileStorage.getActiveProfile()
        return !authStateStorage.load(active)?.accessToken.isNullOrBlank()
    }

    private fun goHome() {
        startActivity(Intent(this, MainActivity::class.java))
        finish()
    }

    private fun showError(message: String) {
        errorText.text = message
        errorText.visibility = View.VISIBLE
    }

    private fun hideError() {
        errorText.text = ""
        errorText.visibility = View.GONE
    }
}

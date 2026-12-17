package com.grokability.snipeitmobile.ui

import android.content.Intent
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.TextView
import android.widget.Toast
import androidx.fragment.app.Fragment
import androidx.lifecycle.lifecycleScope
import com.grokability.snipeitmobile.BuildConfig
import com.grokability.snipeitmobile.DiagnosticsActivity
import com.grokability.snipeitmobile.MainActivity
import com.grokability.snipeitmobile.R
import com.grokability.snipeitmobile.api.SnipeItApi
import com.grokability.snipeitmobile.auth.AuthStateStorage
import com.grokability.snipeitmobile.auth.BaseUrlValidator
import com.grokability.snipeitmobile.auth.ServerProfile
import com.grokability.snipeitmobile.auth.ServerProfileStorage
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch

/**
 * 我的页面：展示当前服务器与登录状态，提供内外网切换与退出登录。
 * 版本号长按可进入诊断页（仅 debug 构建提供入口）。
 */
class ProfileFragment : Fragment() {
    private lateinit var serverProfileStorage: ServerProfileStorage
    private lateinit var authStateStorage: AuthStateStorage

    private lateinit var profileTitle: TextView
    private lateinit var serverText: TextView
    private lateinit var authText: TextView

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?,
    ): View = inflater.inflate(R.layout.fragment_profile, container, false)

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        serverProfileStorage = ServerProfileStorage(requireContext())
        authStateStorage = AuthStateStorage(requireContext())

        profileTitle = view.findViewById(R.id.profileTitle)
        serverText = view.findViewById(R.id.serverText)
        authText = view.findViewById(R.id.authText)

        view.findViewById<View>(R.id.switchProfileButton).setOnClickListener { switchProfile() }
        view.findViewById<View>(R.id.logoutButton).setOnClickListener { logout() }

        if (BuildConfig.DEBUG) {
            view.findViewById<View>(R.id.versionText).setOnLongClickListener {
                startActivity(Intent(requireContext(), DiagnosticsActivity::class.java))
                true
            }
        }

        renderProfile()
    }

    private fun renderProfile() {
        val profile = serverProfileStorage.getActiveProfile()
        val token = authStateStorage.load(profile)?.accessToken

        profileTitle.text = if (profile == ServerProfile.Internal) "当前服务器 · 内网" else "当前服务器 · 外网"
        serverText.text = serverProfileStorage.getBaseUrl(profile).ifBlank { "未配置服务器地址" }
        authText.text = if (token.isNullOrBlank()) "未登录" else "已登录（令牌已安全缓存）"
    }

    private fun switchProfile() {
        val active = serverProfileStorage.getActiveProfile()
        val next = if (active == ServerProfile.Internal) ServerProfile.External else ServerProfile.Internal
        serverProfileStorage.setActiveProfile(next)
        val target = serverProfileStorage.getBaseUrl(next)
        if (target.isBlank()) {
            Toast.makeText(requireContext(), "该地址尚未配置，请先登录并填写", Toast.LENGTH_SHORT).show()
        }
        startActivity(Intent(requireContext(), MainActivity::class.java))
        requireActivity().finish()
    }

    private fun logout() {
        val profile = serverProfileStorage.getActiveProfile()
        val baseUrl = serverProfileStorage.getBaseUrl(profile)
        val token = authStateStorage.load(profile)?.accessToken

        // 本地登出优先：同步清除登录态，立即生效，不依赖网络。
        // 只清 auth_state，保留服务器地址 / Client ID 等配置（Clear storage 才会全清）。
        authStateStorage.clear(profile)

        // 服务端撤销 token 尽力而为：后台异步执行，失败/超时不影响本地已登出。
        if (!token.isNullOrBlank() && BaseUrlValidator.isValid(baseUrl)) {
            viewLifecycleOwner.lifecycleScope.launch(Dispatchers.IO) {
                runCatching { SnipeItApi.logout(baseUrl, token) }
            }
        }

        // 立即回到登录页（此时 isAuthorized()==false，不会自动登录）。
        startActivity(Intent(requireContext(), LoginActivity::class.java))
        requireActivity().finishAffinity()
    }
}

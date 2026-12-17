package com.grokability.snipeitmobile

import android.content.Intent
import android.os.Bundle
import androidx.appcompat.app.AppCompatActivity
import androidx.fragment.app.Fragment
import com.google.android.material.bottomnavigation.BottomNavigationView
import com.grokability.snipeitmobile.auth.ActiveSession
import com.grokability.snipeitmobile.auth.AuthStateStorage
import com.grokability.snipeitmobile.auth.OAuthClientStorage
import com.grokability.snipeitmobile.auth.ServerProfileStorage
import com.grokability.snipeitmobile.ui.ApprovalsFragment
import com.grokability.snipeitmobile.ui.InventoryFragment
import com.grokability.snipeitmobile.ui.LoginActivity
import com.grokability.snipeitmobile.ui.ProfileFragment
import com.grokability.snipeitmobile.ui.RequestsFragment

/**
 * 正式主界面：底部导航承载申请、审批、盘点与我的四个入口。
 */
class MainActivity : AppCompatActivity() {
    private lateinit var authStateStorage: AuthStateStorage
    private lateinit var serverProfileStorage: ServerProfileStorage
    private lateinit var oauthClientStorage: OAuthClientStorage

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        authStateStorage = AuthStateStorage(this)
        serverProfileStorage = ServerProfileStorage(this)
        oauthClientStorage = OAuthClientStorage(this)

        val bottomNav = findViewById<BottomNavigationView>(R.id.bottomNav)
        bottomNav.setOnItemSelectedListener { item ->
            val fragment: Fragment = when (item.itemId) {
                R.id.nav_requests -> RequestsFragment()
                R.id.nav_approvals -> ApprovalsFragment()
                R.id.nav_audit -> InventoryFragment()
                R.id.nav_profile -> ProfileFragment()
                else -> return@setOnItemSelectedListener false
            }
            showFragment(fragment)
            true
        }

        if (savedInstanceState == null) {
            bottomNav.selectedItemId = R.id.nav_requests
        }
    }

    override fun onStart() {
        super.onStart()
        if (!isAuthorized()) {
            goToLogin()
        }
    }

    /** 当前 profile 的会话，供各界面复用。 */
    fun activeSession(): ActiveSession {
        val profile = serverProfileStorage.getActiveProfile()
        return ActiveSession(
            profile = profile,
            baseUrl = serverProfileStorage.getBaseUrl(profile),
            clientId = oauthClientStorage.getClientId(profile),
            authState = authStateStorage.load(profile),
        )
    }

    private fun isAuthorized(): Boolean {
        return !activeSession().accessToken().isNullOrBlank()
    }

    private fun goToLogin() {
        startActivity(Intent(this, LoginActivity::class.java))
        finish()
    }

    private fun showFragment(fragment: Fragment) {
        supportFragmentManager
            .beginTransaction()
            .replace(R.id.fragmentContainer, fragment)
            .commit()
    }
}

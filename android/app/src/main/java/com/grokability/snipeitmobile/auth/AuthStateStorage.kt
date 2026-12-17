package com.grokability.snipeitmobile.auth

import android.content.Context
import net.openid.appauth.AuthState

class AuthStateStorage(private val context: Context) {
    private val prefs = SecurePreferences.open(context)

    fun load(profile: ServerProfile): AuthState? {
        val json = prefs.getString(keyAuthState(profile), null) ?: return null
        return runCatching { AuthState.jsonDeserialize(json) }.getOrNull()
    }

    fun save(profile: ServerProfile, state: AuthState): Unit {
        prefs.edit().putString(keyAuthState(profile), state.jsonSerializeString()).apply()
    }

    fun clear(profile: ServerProfile): Unit {
        // 登出必须同步落盘（commit），避免 apply 异步写入在进程退出时丢失，
        // 导致下次启动 token 仍在、自动登录。
        prefs.edit().remove(keyAuthState(profile)).commit()
    }

    private fun keyAuthState(profile: ServerProfile): String {
        return "auth_state_json_${profile.name.lowercase()}"
    }
}

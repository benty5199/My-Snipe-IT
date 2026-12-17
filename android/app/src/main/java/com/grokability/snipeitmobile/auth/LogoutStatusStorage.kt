package com.grokability.snipeitmobile.auth

import android.content.Context

class LogoutStatusStorage(private val context: Context) {
    private val prefs = SecurePreferences.open(context)

    fun setLastLogoutHttpCode(profile: ServerProfile, httpCode: Int): Unit {
        prefs.edit().putInt(keyHttpCode(profile), httpCode).apply()
    }

    fun getLastLogoutHttpCode(profile: ServerProfile): Int? {
        val key = keyHttpCode(profile)
        return if (prefs.contains(key)) prefs.getInt(key, 0) else null
    }

    private fun keyHttpCode(profile: ServerProfile): String {
        return "logout_http_code_${profile.name.lowercase()}"
    }
}

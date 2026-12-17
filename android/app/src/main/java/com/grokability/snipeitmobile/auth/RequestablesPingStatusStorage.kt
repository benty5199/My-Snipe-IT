package com.grokability.snipeitmobile.auth

import android.content.Context

class RequestablesPingStatusStorage(private val context: Context) {
    private val prefs = SecurePreferences.open(context)

    fun setLastResult(profile: ServerProfile, httpCode: Int, bodySnippet: String?): Unit {
        val editor = prefs.edit().putInt(keyHttpCode(profile), httpCode)
        if (bodySnippet.isNullOrBlank()) {
            editor.remove(keyBody(profile))
        } else {
            editor.putString(keyBody(profile), bodySnippet)
        }
        editor.apply()
    }

    fun getLastHttpCode(profile: ServerProfile): Int? {
        val key = keyHttpCode(profile)
        return if (prefs.contains(key)) prefs.getInt(key, 0) else null
    }

    fun getLastBodySnippet(profile: ServerProfile): String? {
        return prefs.getString(keyBody(profile), null)
    }

    private fun keyHttpCode(profile: ServerProfile): String {
        return "requestables_ping_http_code_${profile.name.lowercase()}"
    }

    private fun keyBody(profile: ServerProfile): String {
        return "requestables_ping_body_${profile.name.lowercase()}"
    }
}

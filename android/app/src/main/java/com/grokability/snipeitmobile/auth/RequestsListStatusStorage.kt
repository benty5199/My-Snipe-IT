package com.grokability.snipeitmobile.auth

import android.content.Context

class RequestsListStatusStorage(private val context: Context) {
    private val prefs = SecurePreferences.open(context)

    fun setLastResult(profile: ServerProfile, httpCode: Int, summary: String?, bodySnippet: String?): Unit {
        val editor = prefs.edit().putInt(keyHttpCode(profile), httpCode)

        if (summary.isNullOrBlank()) {
            editor.remove(keySummary(profile))
        } else {
            editor.putString(keySummary(profile), summary)
        }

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

    fun getLastSummary(profile: ServerProfile): String? {
        return prefs.getString(keySummary(profile), null)
    }

    fun getLastBodySnippet(profile: ServerProfile): String? {
        return prefs.getString(keyBody(profile), null)
    }

    private fun keyHttpCode(profile: ServerProfile): String {
        return "requests_list_http_code_${profile.name.lowercase()}"
    }

    private fun keySummary(profile: ServerProfile): String {
        return "requests_list_summary_${profile.name.lowercase()}"
    }

    private fun keyBody(profile: ServerProfile): String {
        return "requests_list_body_${profile.name.lowercase()}"
    }
}

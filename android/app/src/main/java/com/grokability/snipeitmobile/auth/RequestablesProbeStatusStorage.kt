package com.grokability.snipeitmobile.auth

import android.content.Context

class RequestablesProbeStatusStorage(private val context: Context) {
    private val prefs = SecurePreferences.open(context)

    fun setSummary(profile: ServerProfile, summary: String?): Unit {
        val editor = prefs.edit()
        if (summary.isNullOrBlank()) {
            editor.remove(keySummary(profile))
        } else {
            editor.putString(keySummary(profile), summary)
        }
        editor.apply()
    }

    fun getSummary(profile: ServerProfile): String? {
        return prefs.getString(keySummary(profile), null)
    }

    private fun keySummary(profile: ServerProfile): String {
        return "requestables_probe_summary_${profile.name.lowercase()}"
    }
}

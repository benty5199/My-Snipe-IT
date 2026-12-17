package com.grokability.snipeitmobile.auth

import android.content.Context

class ServerProfileStorage(private val context: Context) {
    private val prefs = SecurePreferences.open(context)

    fun getActiveProfile(): ServerProfile {
        val raw = prefs.getString(KEY_ACTIVE_PROFILE, null) ?: return ServerProfile.Internal
        return runCatching { ServerProfile.valueOf(raw) }.getOrDefault(ServerProfile.Internal)
    }

    fun setActiveProfile(profile: ServerProfile): Unit {
        prefs.edit().putString(KEY_ACTIVE_PROFILE, profile.name).apply()
    }

    fun getBaseUrl(profile: ServerProfile): String {
        return prefs.getString(keyBaseUrl(profile), DEFAULT_BASE_URL) ?: DEFAULT_BASE_URL
    }

    fun setBaseUrl(profile: ServerProfile, baseUrl: String): Unit {
        prefs.edit().putString(keyBaseUrl(profile), baseUrl.trim()).apply()
    }

    private fun keyBaseUrl(profile: ServerProfile): String {
        return "server_base_url_${profile.name.lowercase()}"
    }

    companion object {
        private const val KEY_ACTIVE_PROFILE = "server_active_profile"
        private const val DEFAULT_BASE_URL = ""
    }
}

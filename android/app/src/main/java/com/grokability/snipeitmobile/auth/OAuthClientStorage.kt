package com.grokability.snipeitmobile.auth

import android.content.Context

class OAuthClientStorage(private val context: Context) {
    private val prefs = SecurePreferences.open(context)

    fun getClientId(profile: ServerProfile): String {
        return prefs.getString(keyClientId(profile), DEFAULT_CLIENT_ID) ?: DEFAULT_CLIENT_ID
    }

    fun setClientId(profile: ServerProfile, clientId: String): Unit {
        prefs.edit().putString(keyClientId(profile), clientId.trim()).apply()
    }

    private fun keyClientId(profile: ServerProfile): String {
        return "oauth_client_id_${profile.name.lowercase()}"
    }

    companion object {
        private const val DEFAULT_CLIENT_ID = ""
    }
}

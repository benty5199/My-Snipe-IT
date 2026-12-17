package com.grokability.snipeitmobile.auth

import net.openid.appauth.AuthState

data class ActiveSession(
    val profile: ServerProfile,
    val baseUrl: String,
    val clientId: String,
    val authState: AuthState?
) {
    fun isBaseUrlValid(): Boolean {
        return BaseUrlValidator.isValid(baseUrl)
    }

    fun accessToken(): String? {
        return authState?.accessToken
    }
}

package com.grokability.snipeitmobile.auth

import android.net.Uri
import net.openid.appauth.AuthorizationRequest
import net.openid.appauth.AuthorizationServiceConfiguration
import net.openid.appauth.CodeVerifierUtil
import net.openid.appauth.ResponseTypeValues

object SnipeItOAuth {
    fun redirectUri(): Uri {
        return Uri.parse("com.grokability.snipeitmobile://home")
    }

    fun serviceConfiguration(baseUrl: String): AuthorizationServiceConfiguration {
        val normalizedBaseUrl = baseUrl.trimEnd('/')
        val authEndpoint = Uri.parse("$normalizedBaseUrl/oauth/authorize")
        val tokenEndpoint = Uri.parse("$normalizedBaseUrl/oauth/token")

        return AuthorizationServiceConfiguration(authEndpoint, tokenEndpoint)
    }

    fun authorizationRequest(
        config: AuthorizationServiceConfiguration,
        clientId: String
    ): AuthorizationRequest {
        val codeVerifier = CodeVerifierUtil.generateRandomCodeVerifier()
        return AuthorizationRequest.Builder(
            config,
            clientId,
            ResponseTypeValues.CODE,
            redirectUri()
        )
            .setCodeVerifier(codeVerifier)
            .build()
    }
}

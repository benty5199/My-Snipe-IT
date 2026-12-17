package com.grokability.snipeitmobile.auth

import android.net.Uri
import net.openid.appauth.connectivity.ConnectionBuilder
import java.net.HttpURLConnection
import java.net.URL

/**
 * AppAuth 默认的 [net.openid.appauth.connectivity.DefaultConnectionBuilder] 强制 token 端点必须为 HTTPS，
 * 内网自托管服务器（纯 HTTP）在兑换 token 时会抛异常崩溃。此实现保留同等超时与重定向策略，
 * 仅放行「https 任意地址」与「http 私网/本机地址」，公网仍禁止明文。
 */
object LanHttpConnectionBuilder : ConnectionBuilder {
    private const val CONNECTION_TIMEOUT_MS = 15000
    private const val READ_TIMEOUT_MS = 15000

    override fun openConnection(uri: Uri): HttpURLConnection {
        require(BaseUrlValidator.isValid(uri.toString())) {
            "仅允许 https 或内网 http 地址: $uri"
        }
        val connection = URL(uri.toString()).openConnection() as HttpURLConnection
        connection.connectTimeout = CONNECTION_TIMEOUT_MS
        connection.readTimeout = READ_TIMEOUT_MS
        connection.instanceFollowRedirects = false
        return connection
    }
}

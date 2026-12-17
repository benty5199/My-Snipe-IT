package com.grokability.snipeitmobile.auth

import android.net.Uri

/**
 * 服务器地址校验器（全局唯一入口）。
 *
 * 规则：公网地址强制 HTTPS；内网/本机私有地址允许 HTTP——自托管 Snipe-IT 服务器
 * 通常部署在内网且没有 TLS，因此 App 必须能对这些地址走明文 HTTP。
 * 公网域名/IP 仍只接受 https://，避免明文传输凭证。
 */
object BaseUrlValidator {
    fun isValid(baseUrl: String): Boolean {
        val uri = runCatching { Uri.parse(baseUrl) }.getOrNull() ?: return false
        return when (uri.scheme?.lowercase()) {
            "https" -> true
            "http" -> isPrivateOrLocalHost(uri.host)
            else -> false
        }
    }

    /** 判断 host 是否为 IPv4 私网/回环地址或 localhost（非 IPv4 的主机名一律视为公网）。 */
    private fun isPrivateOrLocalHost(host: String?): Boolean {
        if (host.isNullOrBlank()) return false
        if (host.equals("localhost", ignoreCase = true)) return true
        val parts = host.split('.')
        if (parts.size != 4) return false
        val octets = parts.mapNotNull { it.toIntOrNull() }
        if (octets.size != 4 || octets.any { it < 0 || it > 255 }) return false
        val (a, b) = octets[0] to octets[1]
        return when {
            a == 10 -> true // 10.0.0.0/8
            a == 127 -> true // 127.0.0.0/8
            a == 192 && b == 168 -> true // 192.168.0.0/16
            a == 172 && b in 16..31 -> true // 172.16.0.0/12
            else -> false
        }
    }
}

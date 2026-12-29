package com.grokability.snipeitmobile.ui

import android.content.Context
import com.grokability.snipeitmobile.auth.ActiveSession
import com.grokability.snipeitmobile.auth.AuthStateStorage
import com.grokability.snipeitmobile.auth.OAuthClientStorage
import com.grokability.snipeitmobile.auth.ServerProfileStorage

/**
 * 构造耗材采购入库（HCCG）各页面使用的登录会话。
 *
 * 这些页面均为独立 Activity / Fragment（可能从底部导航之外的入口进入），
 * 不能依赖 MainActivity 的会话，因此各自按 active profile 重建。
 */
fun buildHccgSession(context: Context): ActiveSession {
    val profiles = ServerProfileStorage(context)
    val auth = AuthStateStorage(context)
    val oauth = OAuthClientStorage(context)
    val profile = profiles.getActiveProfile()
    return ActiveSession(
        profile = profile,
        baseUrl = profiles.getBaseUrl(profile),
        clientId = oauth.getClientId(profile),
        authState = auth.load(profile),
    )
}

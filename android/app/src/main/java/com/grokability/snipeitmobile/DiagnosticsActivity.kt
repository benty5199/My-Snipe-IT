package com.grokability.snipeitmobile

import android.app.PendingIntent
import android.content.Intent
import android.os.Bundle
import android.widget.Button
import android.widget.EditText
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity
import com.grokability.snipeitmobile.api.SnipeItApi
import com.grokability.snipeitmobile.auth.ActiveSession
import com.grokability.snipeitmobile.auth.AuthStateStorage
import com.grokability.snipeitmobile.auth.DecisionStatusStorage
import com.grokability.snipeitmobile.auth.LanHttpConnectionBuilder
import com.grokability.snipeitmobile.auth.LogoutStatusStorage
import com.grokability.snipeitmobile.auth.OAuthClientStorage
import com.grokability.snipeitmobile.auth.PingStatusStorage
import com.grokability.snipeitmobile.auth.RequestActionStatusStorage
import com.grokability.snipeitmobile.auth.RequestablesPingStatusStorage
import com.grokability.snipeitmobile.auth.RequestablesProbeStatusStorage
import com.grokability.snipeitmobile.auth.RequestsListStatusStorage
import com.grokability.snipeitmobile.auth.ServerProfile
import com.grokability.snipeitmobile.auth.ServerProfileStorage
import com.grokability.snipeitmobile.auth.SnipeItOAuth
import net.openid.appauth.AppAuthConfiguration
import net.openid.appauth.AuthorizationException
import net.openid.appauth.AuthorizationResponse
import net.openid.appauth.AuthorizationService
import net.openid.appauth.AuthState
import org.json.JSONObject

class DiagnosticsActivity : AppCompatActivity() {
    private lateinit var authService: AuthorizationService

    private lateinit var statusText: TextView
    private lateinit var internalBaseUrlEdit: EditText
    private lateinit var internalClientIdEdit: EditText
    private lateinit var externalBaseUrlEdit: EditText
    private lateinit var externalClientIdEdit: EditText
    private lateinit var accessoryIdEdit: EditText
    private lateinit var requestQuantityEdit: EditText
    private lateinit var requestNotesEdit: EditText
    private lateinit var componentIdEdit: EditText
    private lateinit var targetAssetIdEdit: EditText
    private lateinit var consumableIdEdit: EditText
    private lateinit var assetIdEdit: EditText
    private lateinit var decisionRequestIdEdit: EditText
    private lateinit var decisionNoteEdit: EditText
    private lateinit var decisionReasonEdit: EditText
    private lateinit var listOffsetEdit: EditText
    private lateinit var listLimitEdit: EditText

    private lateinit var saveBaseUrlButton: Button
    private lateinit var switchProfileButton: Button
    private lateinit var loginButton: Button
    private lateinit var pingButton: Button
    private lateinit var pingRequestablesButton: Button
    private lateinit var pingRequestablesAllButton: Button
    private lateinit var requestAccessoryButton: Button
    private lateinit var requestComponentButton: Button
    private lateinit var requestConsumableButton: Button
    private lateinit var requestAssetButton: Button
    private lateinit var fulfillButton: Button
    private lateinit var rejectButton: Button
    private lateinit var listRequestsButton: Button
    private lateinit var useFirstRequestIdButton: Button
    private lateinit var logoutButton: Button

    private lateinit var authStateStorage: AuthStateStorage
    private lateinit var serverProfileStorage: ServerProfileStorage
    private lateinit var oauthClientStorage: OAuthClientStorage
    private lateinit var logoutStatusStorage: LogoutStatusStorage
    private lateinit var pingStatusStorage: PingStatusStorage
    private lateinit var requestablesPingStatusStorage: RequestablesPingStatusStorage
    private lateinit var requestablesProbeStatusStorage: RequestablesProbeStatusStorage
    private lateinit var requestActionStatusStorage: RequestActionStatusStorage
    private lateinit var decisionStatusStorage: DecisionStatusStorage
    private lateinit var requestsListStatusStorage: RequestsListStatusStorage
    private var lastListedFirstPendingRequestId: Int? = null
    private var suppressNextIntent: Boolean = false

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_diagnostics)

        authService = AuthorizationService(
            this,
            AppAuthConfiguration.Builder()
                .setConnectionBuilder(LanHttpConnectionBuilder)
                .build(),
        )
        authStateStorage = AuthStateStorage(this)
        serverProfileStorage = ServerProfileStorage(this)
        oauthClientStorage = OAuthClientStorage(this)
        logoutStatusStorage = LogoutStatusStorage(this)
        pingStatusStorage = PingStatusStorage(this)
        requestablesPingStatusStorage = RequestablesPingStatusStorage(this)
        requestablesProbeStatusStorage = RequestablesProbeStatusStorage(this)
        requestActionStatusStorage = RequestActionStatusStorage(this)
        decisionStatusStorage = DecisionStatusStorage(this)
        requestsListStatusStorage = RequestsListStatusStorage(this)

        statusText = findViewById(R.id.statusText)
        internalBaseUrlEdit = findViewById(R.id.internalBaseUrlEdit)
        internalClientIdEdit = findViewById(R.id.internalClientIdEdit)
        externalBaseUrlEdit = findViewById(R.id.externalBaseUrlEdit)
        externalClientIdEdit = findViewById(R.id.externalClientIdEdit)
        accessoryIdEdit = findViewById(R.id.accessoryIdEdit)
        requestQuantityEdit = findViewById(R.id.requestQuantityEdit)
        requestNotesEdit = findViewById(R.id.requestNotesEdit)
        componentIdEdit = findViewById(R.id.componentIdEdit)
        targetAssetIdEdit = findViewById(R.id.targetAssetIdEdit)
        consumableIdEdit = findViewById(R.id.consumableIdEdit)
        assetIdEdit = findViewById(R.id.assetIdEdit)
        decisionRequestIdEdit = findViewById(R.id.decisionRequestIdEdit)
        decisionNoteEdit = findViewById(R.id.decisionNoteEdit)
        decisionReasonEdit = findViewById(R.id.decisionReasonEdit)
        listOffsetEdit = findViewById(R.id.listOffsetEdit)
        listLimitEdit = findViewById(R.id.listLimitEdit)

        saveBaseUrlButton = findViewById(R.id.saveBaseUrlButton)
        switchProfileButton = findViewById(R.id.switchProfileButton)
        loginButton = findViewById(R.id.loginButton)
        pingButton = findViewById(R.id.pingButton)
        pingRequestablesButton = findViewById(R.id.pingRequestablesButton)
        pingRequestablesAllButton = findViewById(R.id.pingRequestablesAllButton)
        requestAccessoryButton = findViewById(R.id.requestAccessoryButton)
        requestComponentButton = findViewById(R.id.requestComponentButton)
        requestConsumableButton = findViewById(R.id.requestConsumableButton)
        requestAssetButton = findViewById(R.id.requestAssetButton)
        fulfillButton = findViewById(R.id.fulfillButton)
        rejectButton = findViewById(R.id.rejectButton)
        listRequestsButton = findViewById(R.id.listRequestsButton)
        useFirstRequestIdButton = findViewById(R.id.useFirstRequestIdButton)
        logoutButton = findViewById(R.id.logoutButton)

        internalBaseUrlEdit.setText(serverProfileStorage.getBaseUrl(ServerProfile.Internal))
        internalClientIdEdit.setText(oauthClientStorage.getClientId(ServerProfile.Internal))
        externalBaseUrlEdit.setText(serverProfileStorage.getBaseUrl(ServerProfile.External))
        externalClientIdEdit.setText(oauthClientStorage.getClientId(ServerProfile.External))

        saveBaseUrlButton.setOnClickListener {
            serverProfileStorage.setBaseUrl(ServerProfile.Internal, internalBaseUrlEdit.text.toString())
            oauthClientStorage.setClientId(ServerProfile.Internal, internalClientIdEdit.text.toString())
            serverProfileStorage.setBaseUrl(ServerProfile.External, externalBaseUrlEdit.text.toString())
            oauthClientStorage.setClientId(ServerProfile.External, externalClientIdEdit.text.toString())
            updateStatus()
        }

        switchProfileButton.setOnClickListener {
            val active = serverProfileStorage.getActiveProfile()
            val next = if (active == ServerProfile.Internal) ServerProfile.External else ServerProfile.Internal
            serverProfileStorage.setActiveProfile(next)
            suppressNextIntent = true
            updateStatus()
        }

        loginButton.setOnClickListener {
            startAuthorization()
        }

        pingButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()

            if (!session.isBaseUrlValid() || token.isNullOrBlank()) {
                pingStatusStorage.setLastPingResult(session.profile, 0, null)
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val result = runCatching { SnipeItApi.pingAccountRequests(session.baseUrl, token) }.getOrNull()
                val httpCode = result?.httpCode ?: 0
                val snippet = result?.body
                    ?.replace("\r", " ")
                    ?.replace("\n", " ")
                    ?.take(180)
                pingStatusStorage.setLastPingResult(session.profile, httpCode, snippet)
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        pingRequestablesButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()

            if (!session.isBaseUrlValid() || token.isNullOrBlank()) {
                requestablesPingStatusStorage.setLastResult(session.profile, 0, null)
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val result = runCatching { SnipeItApi.pingRequestablesAccessories(session.baseUrl, token) }.getOrNull()
                val httpCode = result?.httpCode ?: 0
                val snippet = result?.body
                    ?.replace("\r", " ")
                    ?.replace("\n", " ")
                    ?.take(180)
                requestablesPingStatusStorage.setLastResult(session.profile, httpCode, snippet)
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        pingRequestablesAllButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()

            if (!session.isBaseUrlValid() || token.isNullOrBlank()) {
                requestablesProbeStatusStorage.setSummary(session.profile, null)
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val calls = listOf(
                    "hardware" to runCatching { SnipeItApi.pingRequestablesHardware(session.baseUrl, token).httpCode }.getOrElse { 0 },
                    "models" to runCatching { SnipeItApi.pingRequestablesModels(session.baseUrl, token).httpCode }.getOrElse { 0 },
                    "accessories" to runCatching { SnipeItApi.pingRequestablesAccessories(session.baseUrl, token).httpCode }.getOrElse { 0 },
                    "consumables" to runCatching { SnipeItApi.pingRequestablesConsumables(session.baseUrl, token).httpCode }.getOrElse { 0 },
                    "components" to runCatching { SnipeItApi.pingRequestablesComponents(session.baseUrl, token).httpCode }.getOrElse { 0 },
                )

                val summary = calls.joinToString(separator = " ") { (k, c) -> "$k=$c" }
                requestablesProbeStatusStorage.setSummary(session.profile, summary)
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        requestAccessoryButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()
            val accessoryId = accessoryIdEdit.text.toString().trim().toIntOrNull()
            val quantity = requestQuantityEdit.text.toString().trim().toIntOrNull()
            val notes = requestNotesEdit.text.toString().trim().ifBlank { null }

            if (!session.isBaseUrlValid() || token.isNullOrBlank() || accessoryId == null || accessoryId <= 0) {
                requestActionStatusStorage.setLastResult(session.profile, 0, null)
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val result = runCatching { SnipeItApi.requestAccessory(session.baseUrl, token, accessoryId, quantity, notes) }.getOrNull()
                val httpCode = result?.httpCode ?: 0
                val snippet = result?.body
                    ?.replace("\r", " ")
                    ?.replace("\n", " ")
                    ?.take(180)
                requestActionStatusStorage.setLastResult(session.profile, httpCode, snippet)
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        requestComponentButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()
            val componentId = componentIdEdit.text.toString().trim().toIntOrNull()
            val targetAssetId = targetAssetIdEdit.text.toString().trim().toIntOrNull()
            val quantity = requestQuantityEdit.text.toString().trim().toIntOrNull()
            val notes = requestNotesEdit.text.toString().trim().ifBlank { null }

            if (!session.isBaseUrlValid() || token.isNullOrBlank() || componentId == null || componentId <= 0) {
                requestActionStatusStorage.setLastResult(session.profile, 0, null)
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val result = runCatching {
                    SnipeItApi.requestComponent(session.baseUrl, token, componentId, targetAssetId, quantity, notes)
                }.getOrNull()
                val httpCode = result?.httpCode ?: 0
                val snippet = result?.body
                    ?.replace("\r", " ")
                    ?.replace("\n", " ")
                    ?.take(180)
                requestActionStatusStorage.setLastResult(session.profile, httpCode, snippet)
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        requestConsumableButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()
            val consumableId = consumableIdEdit.text.toString().trim().toIntOrNull()

            if (!session.isBaseUrlValid() || token.isNullOrBlank() || consumableId == null || consumableId <= 0) {
                requestActionStatusStorage.setLastResult(session.profile, 0, null)
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val result = runCatching { SnipeItApi.requestConsumable(session.baseUrl, token, consumableId) }.getOrNull()
                val httpCode = result?.httpCode ?: 0
                val snippet = result?.body
                    ?.replace("\r", " ")
                    ?.replace("\n", " ")
                    ?.take(180)
                requestActionStatusStorage.setLastResult(session.profile, httpCode, snippet)
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        requestAssetButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()
            val assetId = assetIdEdit.text.toString().trim().toIntOrNull()

            if (!session.isBaseUrlValid() || token.isNullOrBlank() || assetId == null || assetId <= 0) {
                requestActionStatusStorage.setLastResult(session.profile, 0, null)
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val result = runCatching { SnipeItApi.requestAsset(session.baseUrl, token, assetId) }.getOrNull()
                val httpCode = result?.httpCode ?: 0
                val snippet = result?.body
                    ?.replace("\r", " ")
                    ?.replace("\n", " ")
                    ?.take(180)
                requestActionStatusStorage.setLastResult(session.profile, httpCode, snippet)
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        fulfillButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()
            val requestId = decisionRequestIdEdit.text.toString().trim().toIntOrNull()
            val note = decisionNoteEdit.text.toString().trim().ifBlank { null }

            if (!session.isBaseUrlValid() || token.isNullOrBlank() || requestId == null || requestId <= 0) {
                decisionStatusStorage.setLastResult(session.profile, 0, null)
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val result = runCatching { SnipeItApi.fulfillCheckoutRequest(session.baseUrl, token, requestId, note) }.getOrNull()
                val httpCode = result?.httpCode ?: 0
                val snippet = result?.body
                    ?.replace("\r", " ")
                    ?.replace("\n", " ")
                    ?.take(180)
                decisionStatusStorage.setLastResult(session.profile, httpCode, snippet)
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        rejectButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()
            val requestId = decisionRequestIdEdit.text.toString().trim().toIntOrNull()
            val reason = decisionReasonEdit.text.toString().trim()

            if (!session.isBaseUrlValid() || token.isNullOrBlank() || requestId == null || requestId <= 0 || reason.isBlank()) {
                decisionStatusStorage.setLastResult(session.profile, 0, null)
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val result = runCatching { SnipeItApi.rejectCheckoutRequest(session.baseUrl, token, requestId, reason) }.getOrNull()
                val httpCode = result?.httpCode ?: 0
                val snippet = result?.body
                    ?.replace("\r", " ")
                    ?.replace("\n", " ")
                    ?.take(180)
                decisionStatusStorage.setLastResult(session.profile, httpCode, snippet)
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        listRequestsButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()
            val offset = listOffsetEdit.text.toString().trim().toIntOrNull() ?: 0
            val limit = listLimitEdit.text.toString().trim().toIntOrNull() ?: 20

            if (!session.isBaseUrlValid() || token.isNullOrBlank() || offset < 0 || limit <= 0) {
                requestsListStatusStorage.setLastResult(session.profile, 0, null, null)
                lastListedFirstPendingRequestId = null
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val result = runCatching { SnipeItApi.listRequests(session.baseUrl, token, offset, limit) }.getOrNull()
                val httpCode = result?.httpCode ?: 0
                val body = result?.body
                val parsed = parseRequestsSummary(body, offset, limit)
                val summary = parsed?.first
                val firstPendingId = parsed?.second
                lastListedFirstPendingRequestId = firstPendingId
                val snippet = body
                    ?.replace("\r", " ")
                    ?.replace("\n", " ")
                    ?.take(180)
                requestsListStatusStorage.setLastResult(session.profile, httpCode, summary, snippet)
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        useFirstRequestIdButton.setOnClickListener {
            val firstId = lastListedFirstPendingRequestId
            if (firstId != null && firstId > 0) {
                decisionRequestIdEdit.setText(firstId.toString())
            }
            updateStatus()
        }

        logoutButton.setOnClickListener {
            val session = activeSession()
            val token = session.accessToken()

            if (!session.isBaseUrlValid() || token.isNullOrBlank()) {
                authStateStorage.clear(session.profile)
                logoutStatusStorage.setLastLogoutHttpCode(session.profile, 0)
                pingStatusStorage.setLastPingResult(session.profile, 0, null)
                requestablesPingStatusStorage.setLastResult(session.profile, 0, null)
                requestablesProbeStatusStorage.setSummary(session.profile, null)
                requestActionStatusStorage.setLastResult(session.profile, 0, null)
                decisionStatusStorage.setLastResult(session.profile, 0, null)
                requestsListStatusStorage.setLastResult(session.profile, 0, null, null)
                lastListedFirstPendingRequestId = null
                updateStatus()
                return@setOnClickListener
            }

            Thread {
                val httpCode = runCatching { SnipeItApi.logout(session.baseUrl, token) }.getOrElse { 0 }
                logoutStatusStorage.setLastLogoutHttpCode(session.profile, httpCode)
                authStateStorage.clear(session.profile)
                pingStatusStorage.setLastPingResult(session.profile, 0, null)
                requestablesPingStatusStorage.setLastResult(session.profile, 0, null)
                requestablesProbeStatusStorage.setSummary(session.profile, null)
                requestActionStatusStorage.setLastResult(session.profile, 0, null)
                decisionStatusStorage.setLastResult(session.profile, 0, null)
                requestsListStatusStorage.setLastResult(session.profile, 0, null, null)
                lastListedFirstPendingRequestId = null
                runOnUiThread { updateStatus() }
            }.start()
            updateStatus()
        }

        handleAuthorizationResult(intent)
        updateStatus()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        if (suppressNextIntent) {
            suppressNextIntent = false
            return
        }
        handleAuthorizationResult(intent)
        updateStatus()
    }

    override fun onDestroy() {
        authService.dispose()
        super.onDestroy()
    }

    private fun updateStatus() {
        val session = activeSession()

        val baseUrlLine = when {
            session.baseUrl.isBlank() -> "Server: (not set)"
            !session.isBaseUrlValid() -> "Server: invalid"
            else -> "Server: ${session.baseUrl}"
        }

        val activeLine = "Profile: ${session.profile.name}"

        val clientLine = if (session.clientId.isBlank()) {
            "Client: (not set)"
        } else {
            "Client: ${session.clientId}"
        }

        val authLine = if (session.authState?.isAuthorized == true) {
            if (session.accessToken().isNullOrBlank()) {
                "Auth: authorized (no access_token cached)"
            } else {
                "Auth: authorized (access_token cached)"
            }
        } else {
            "Auth: not authorized"
        }

        val logoutCode = logoutStatusStorage.getLastLogoutHttpCode(session.profile)
        val logoutLine = if (logoutCode == null) {
            "Logout: (none)"
        } else if (logoutCode == 0) {
            "Logout: local-only"
        } else {
            "Logout: HTTP $logoutCode"
        }

        val pingCode = pingStatusStorage.getLastPingHttpCode(session.profile)
        val pingBody = pingStatusStorage.getLastPingBodySnippet(session.profile)
        val pingLine = if (pingCode == null) {
            "Ping: (none)"
        } else if (pingCode == 0) {
            "Ping: (not available)"
        } else {
            "Ping: HTTP $pingCode"
        }

        val pingBodyLine = if (pingBody.isNullOrBlank()) {
            "PingBody: (none)"
        } else {
            "PingBody: $pingBody"
        }

        val requestablesCode = requestablesPingStatusStorage.getLastHttpCode(session.profile)
        val requestablesLine = if (requestablesCode == null) {
            "Requestables: (none)"
        } else if (requestablesCode == 0) {
            "Requestables: (not available)"
        } else {
            "Requestables: HTTP $requestablesCode"
        }

        val requestablesBody = requestablesPingStatusStorage.getLastBodySnippet(session.profile)
        val requestablesBodyLine = if (requestablesBody.isNullOrBlank()) {
            "RequestablesBody: (none)"
        } else {
            "RequestablesBody: $requestablesBody"
        }

        val requestablesProbe = requestablesProbeStatusStorage.getSummary(session.profile)
        val requestablesProbeLine = if (requestablesProbe.isNullOrBlank()) {
            "RequestablesAll: (none)"
        } else {
            "RequestablesAll: $requestablesProbe"
        }

        val requestHttpCode = requestActionStatusStorage.getLastHttpCode(session.profile)
        val requestLine = if (requestHttpCode == null) {
            "Request: (none)"
        } else if (requestHttpCode == 0) {
            "Request: (not available)"
        } else {
            "Request: HTTP $requestHttpCode"
        }

        val requestBody = requestActionStatusStorage.getLastBodySnippet(session.profile)
        val requestBodyLine = if (requestBody.isNullOrBlank()) {
            "RequestBody: (none)"
        } else {
            "RequestBody: $requestBody"
        }

        val decisionCode = decisionStatusStorage.getLastHttpCode(session.profile)
        val decisionLine = if (decisionCode == null) {
            "Decision: (none)"
        } else if (decisionCode == 0) {
            "Decision: (not available)"
        } else {
            "Decision: HTTP $decisionCode"
        }

        val decisionBody = decisionStatusStorage.getLastBodySnippet(session.profile)
        val decisionBodyLine = if (decisionBody.isNullOrBlank()) {
            "DecisionBody: (none)"
        } else {
            "DecisionBody: $decisionBody"
        }

        val listCode = requestsListStatusStorage.getLastHttpCode(session.profile)
        val listLine = if (listCode == null) {
            "RequestsList: (none)"
        } else if (listCode == 0) {
            "RequestsList: (not available)"
        } else {
            "RequestsList: HTTP $listCode"
        }

        val listSummary = requestsListStatusStorage.getLastSummary(session.profile)
        val listSummaryLine = if (listSummary.isNullOrBlank()) {
            "RequestsSummary: (none)"
        } else {
            "RequestsSummary: $listSummary"
        }

        val listBody = requestsListStatusStorage.getLastBodySnippet(session.profile)
        val listBodyLine = if (listBody.isNullOrBlank()) {
            "RequestsBody: (none)"
        } else {
            "RequestsBody: $listBody"
        }

        statusText.text = listOf(
            activeLine,
            baseUrlLine,
            clientLine,
            authLine,
            pingLine,
            pingBodyLine,
            requestablesLine,
            requestablesBodyLine,
            requestablesProbeLine,
            requestLine,
requestBodyLine,
            decisionLine,
            decisionBodyLine,
            listLine,
            listSummaryLine,
            listBodyLine,
            logoutLine
        ).joinToString("\n")
    }

    private fun parseRequestsSummary(body: String?, offset: Int, limit: Int): Pair<String, Int?>? {
        if (body.isNullOrBlank()) {
            return null
        }

        return runCatching {
            val root = JSONObject(body)
            val total = root.optInt("total", -1)
            val rows = root.optJSONArray("rows")
            val count = rows?.length() ?: 0

            val ids = mutableListOf<String>()
            var firstPendingId: Int? = null
            if (rows != null) {
                for (i in 0 until minOf(rows.length(), 5)) {
                    val row = rows.optJSONObject(i) ?: continue
                    val id = row.optInt("id", -1)
                    val type = row.optJSONObject("requestable")?.optString("type")
                    val state = row.optJSONObject("state")?.optString("value")
                    val token = if (!type.isNullOrBlank()) "$id:$type:$state" else "$id:$state"
                    ids.add(token)
                    if (firstPendingId == null && id > 0 && state == "pending") {
                        firstPendingId = id
                    }
                }
            }

            val totalText = if (total >= 0) "total=$total" else "total=?"
            val rowsText = "rows=$count"
            val idsText = if (ids.isEmpty()) "ids=" else "ids=" + ids.joinToString(",")
            Pair("offset=$offset limit=$limit $totalText $rowsText $idsText", firstPendingId)
        }.getOrNull()
    }

    private fun startAuthorization() {
        val session = activeSession()
        if (session.baseUrl.isBlank() || !session.isBaseUrlValid() || session.clientId.isBlank()) {
            updateStatus()
            return
        }

        val config = SnipeItOAuth.serviceConfiguration(session.baseUrl)
        val request = SnipeItOAuth.authorizationRequest(config, session.clientId)

        val completionIntent = Intent(this, DiagnosticsActivity::class.java)
        val pendingIntent = PendingIntent.getActivity(
            this,
            0,
            completionIntent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_MUTABLE
        )

        authService.performAuthorizationRequest(request, pendingIntent)
    }

    private fun handleAuthorizationResult(intent: Intent) {
        val session = activeSession()
        val response = AuthorizationResponse.fromIntent(intent)
        val exception = AuthorizationException.fromIntent(intent)

        if (response == null && exception == null) {
            return
        }

        val authState = AuthState(response, exception)

        if (exception != null) {
            authStateStorage.save(session.profile, authState)
            return
        }

        val tokenRequest = response!!.createTokenExchangeRequest()
        authService.performTokenRequest(tokenRequest) { tokenResponse, tokenEx ->
            val updated = authState.apply { update(tokenResponse, tokenEx) }
            authStateStorage.save(session.profile, updated)
            runOnUiThread { updateStatus() }
        }
    }

    private fun activeSession(): ActiveSession {
        val profile = serverProfileStorage.getActiveProfile()
        val baseUrl = serverProfileStorage.getBaseUrl(profile)
        val clientId = oauthClientStorage.getClientId(profile)
        val state = authStateStorage.load(profile)
        return ActiveSession(profile, baseUrl, clientId, state)
    }
}

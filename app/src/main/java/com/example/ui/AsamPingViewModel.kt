package com.example.ui

import android.app.Application
import android.content.Intent
import androidx.core.content.ContextCompat
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.example.BuildConfig
import com.example.data.ActivationCodeValidator
import com.example.data.ApiResult
import com.example.data.AppLanguage
import com.example.data.AppRoute
import com.example.data.AppStrings
import com.example.data.AppUpdateState
import com.example.data.AsamPingApiClient
import com.example.data.AuthorizedDeviceItem
import com.example.data.ConnectionTelemetry
import com.example.data.Localization
import com.example.data.NetworkPathType
import com.example.data.SecureTokenStore
import com.example.data.ServerMessageItem
import com.example.data.ServerProbeResult
import com.example.data.ServerTab
import com.example.data.SpeedTestPhase
import com.example.data.SpeedTestProfile
import com.example.data.SpeedTestUiState
import com.example.data.SubscriptionInfo
import com.example.data.UserAccountInfo
import com.example.data.VpnConnectionState
import com.example.data.VpnServerItem
import com.example.diagnostics.NetworkSpeedTestEngine
import com.example.vpn.AsamPingVpnService
import com.example.vpn.ServerLatencyProber
import com.example.vpn.VpnConfigParser
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch

data class MainUiState(
    val language: AppLanguage = AppLanguage.FA,
    val route: AppRoute = AppRoute.HOME,
    val previousRoute: AppRoute = AppRoute.HOME,
    val isAuthenticated: Boolean = false,
    val isFreeMode: Boolean = false,
    val freeStatus: com.example.data.FreeTierStatus = com.example.data.FreeTierStatus(),
    val isLoadingFree: Boolean = false,
    val subscription: SubscriptionInfo? = null,
    val serverNotice: String = "",
    val hasUnreadNotice: Boolean = false,
    val servers: List<VpnServerItem> = emptyList(),
    val selectedServerId: String? = null,
    val selectedServerTab: ServerTab = ServerTab.PREMIUM,
    val autoSelectServer: Boolean = true,
    val isSyncingSubscription: Boolean = false,
    val isLoadingServers: Boolean = false,
    val isActivating: Boolean = false,
    val isRevoking: Boolean = false,
    val activationInput: String = "",
    val activationError: String? = null,
    val bannerMessage: String? = null,
    val bannerIsError: Boolean = false,
    val showNoticeDialog: Boolean = false,
    val showRevokeDialog: Boolean = false,
    val showAboutDialog: Boolean = false,
    val userAccount: UserAccountInfo? = null,
    val devices: List<AuthorizedDeviceItem> = emptyList(),
    val deviceCapacity: Int = 1,
    val canRemoveDevices: Boolean = false,
    val canRenameDevice: Boolean = true,
    val isLoadingDevices: Boolean = false,
    val serverMessages: List<ServerMessageItem> = emptyList(),
    val telemetry: ConnectionTelemetry = ConnectionTelemetry(),
    val speedTest: SpeedTestUiState = SpeedTestUiState(),
    val updateState: AppUpdateState = AppUpdateState(),
    val showUpdateDialog: Boolean = false,
) {
    val strings: AppStrings get() = Localization.forLanguage(language)
    val selectedServer: VpnServerItem?
        get() = servers.firstOrNull { it.config.id == selectedServerId } ?: servers.firstOrNull()
    val unreadMessageCount: Int
        get() = serverMessages.count { !it.seen }
}

class AsamPingViewModel(application: Application) : AndroidViewModel(application) {
    private val tokenStore = SecureTokenStore(application)
    private val noticePrefs = application.getSharedPreferences("asamping_notice_prefs", android.content.Context.MODE_PRIVATE)
    private val apiClient = AsamPingApiClient()
    private val prober = ServerLatencyProber()
    private val speedTestEngine = NetworkSpeedTestEngine(application)

    private var syncLoopJob: Job? = null
    private var messageLoopJob: Job? = null
    private var speedTestJob: Job? = null
    private var isForegroundVisible = false
    private var userWantsConnected = false
    private val failedServerIds = mutableSetOf<String>()
    private var lastObservedConnState: VpnConnectionState = VpnConnectionState.DISCONNECTED

    private val _uiState = MutableStateFlow(
        MainUiState(
            language = tokenStore.readLanguage(),
            autoSelectServer = true,
            selectedServerId = tokenStore.readSelectedServerId(),
            isAuthenticated = tokenStore.readAccessToken() != null,
            speedTest = SpeedTestUiState(
                networkPath = speedTestEngine.detectNetworkPath(),
                isVpnTransportActive = speedTestEngine.detectNetworkPath() == NetworkPathType.VPN_TUNNEL,
                lastResult = tokenStore.readLastSpeedTest(),
            ),
        ),
    )
    val uiState: StateFlow<MainUiState> = _uiState.asStateFlow()

    init {
        AsamPingVpnService.refreshEngineAvailability(application)
        viewModelScope.launch {
            AsamPingVpnService.telemetry.collect { telemetry ->
                val prevState = lastObservedConnState
                lastObservedConnState = telemetry.state

                if (telemetry.state == VpnConnectionState.CONNECTED) {
                    failedServerIds.clear()
                }

                val isRecoverableFailure = telemetry.state == VpnConnectionState.FAILED &&
                    telemetry.errorMessage !in setOf("LIBV2RAY_MISSING", "VPN_PERMISSION_DENIED", "TUN_CREATE_FAILED")
                val isUnexpectedDrop = prevState == VpnConnectionState.CONNECTED &&
                    telemetry.state == VpnConnectionState.DISCONNECTED

                if (userWantsConnected && (isRecoverableFailure || isUnexpectedDrop)) {
                    telemetry.activeServerId?.takeIf { it.isNotBlank() }?.let { failedServerIds.add(it) }
                    val stateSnap = _uiState.value
                    val fallback = stateSnap.servers
                        .filter { it.config.id !in failedServerIds }
                        .sortedWith(
                            compareBy<VpnServerItem>(
                                { !it.probe.reachable },
                                { it.probe.latencyMs ?: Int.MAX_VALUE },
                            ),
                        )
                        .firstOrNull()
                    val canRetry = (stateSnap.isAuthenticated && stateSnap.subscription?.active != false) || stateSnap.isFreeMode
                    if (fallback != null && canRetry) {
                        tokenStore.saveSelectedServerId(fallback.config.id)
                        _uiState.update { it.copy(telemetry = telemetry, selectedServerId = fallback.config.id) }
                        connectSelectedServer(isFailover = true)
                        return@collect
                    } else {
                        // All servers exhausted — stop retrying quietly
                        userWantsConnected = false
                        failedServerIds.clear()
                    }
                }

                _uiState.update { state ->
                    val errBanner = telemetry.errorMessage?.let { mapVpnErrorCode(it, state.strings) }
                    val showErrorBanner = telemetry.state == VpnConnectionState.FAILED &&
                        errBanner != null &&
                        !userWantsConnected
                    state.copy(
                        telemetry = telemetry,
                        bannerMessage = if (showErrorBanner) errBanner else state.bannerMessage,
                        bannerIsError = if (showErrorBanner) true else state.bannerIsError,
                    )
                }
            }
        }

        if (_uiState.value.isAuthenticated) {
            refreshSubscriptionAndMaybeServers(fetchServers = true)
            fetchMessages(markRead = false)
        } else {
            refreshFreeStatus()
        }
    }

    fun onAppStart() {
        isForegroundVisible = true
        AsamPingVpnService.refreshEngineAvailability(getApplication())
        refreshSpeedTestNetworkPath()
        if (_uiState.value.isAuthenticated) {
            refreshSubscription(silent = true)
            fetchMessages(markRead = false)
            startPeriodicSyncLoop()
            startMessageSyncLoop()
        } else {
            refreshFreeStatus()
        }
        if (!_uiState.value.updateState.checked && !_uiState.value.updateState.checking) {
            checkForAppUpdate(openDialog = false)
        }
    }

    fun onAppStop() {
        isForegroundVisible = false
        syncLoopJob?.cancel()
        syncLoopJob = null
        messageLoopJob?.cancel()
        messageLoopJob = null
    }

    private fun startPeriodicSyncLoop() {
        syncLoopJob?.cancel()
        syncLoopJob = viewModelScope.launch {
            while (isActive && isForegroundVisible) {
                delay(120_000L)
                val state = _uiState.value
                if (state.isAuthenticated &&
                    !state.isSyncingSubscription &&
                    !state.isActivating &&
                    !state.isRevoking
                ) {
                    refreshSubscription(silent = true)
                }
            }
        }
    }

    private fun startMessageSyncLoop() {
        messageLoopJob?.cancel()
        messageLoopJob = viewModelScope.launch {
            while (isActive && isForegroundVisible) {
                delay(30_000L)
                if (_uiState.value.isAuthenticated && !_uiState.value.isRevoking) {
                    fetchMessages(markRead = _uiState.value.showNoticeDialog)
                }
            }
        }
    }

    fun navigateTo(route: AppRoute) {
        val target = if (route == AppRoute.SERVERS) AppRoute.HOME else route
        val current = _uiState.value.route
        if (current == target) return
        if (target == AppRoute.DIAGNOSTICS) {
            refreshSpeedTestNetworkPath()
        } else if (target == AppRoute.ACCESS_SELECTION && !_uiState.value.isAuthenticated) {
            refreshFreeStatus()
        }
        _uiState.update {
            it.copy(
                previousRoute = current,
                route = target,
                bannerMessage = null,
            )
        }
    }

    fun navigateBack(): Boolean {
        val state = _uiState.value
        return when (state.route) {
            AppRoute.DIAGNOSTICS -> {
                cancelSpeedTest()
                val target = if (state.previousRoute == AppRoute.DIAGNOSTICS) AppRoute.SETTINGS else state.previousRoute
                _uiState.update { it.copy(route = target) }
                true
            }
            AppRoute.ACTIVATION -> {
                _uiState.update { it.copy(route = AppRoute.ACCESS_SELECTION, activationError = null) }
                true
            }
            AppRoute.ACCESS_SELECTION -> {
                val target = if (state.isAuthenticated || state.isFreeMode) AppRoute.HOME else return false
                _uiState.update { it.copy(route = target) }
                true
            }
            AppRoute.SERVERS, AppRoute.SUBSCRIPTION, AppRoute.DEVICES, AppRoute.SETTINGS -> {
                _uiState.update { it.copy(route = AppRoute.HOME) }
                true
            }
            AppRoute.HOME -> false
        }
    }

    fun toggleLanguage(language: AppLanguage) {
        tokenStore.saveLanguage(language)
        _uiState.update { it.copy(language = language) }
    }

    fun setServerTab(tab: ServerTab) {
        _uiState.update { state ->
            val allowed = if (state.isAuthenticated) ServerTab.PREMIUM else tab
            state.copy(selectedServerTab = allowed)
        }
    }

    fun selectServer(serverId: String) {
        tokenStore.saveSelectedServerId(serverId)
        _uiState.update {
            it.copy(
                selectedServerId = serverId,
            )
        }
    }

    fun updateActivationInput(raw: String) {
        val normalized = ActivationCodeValidator.normalize(raw)
        _uiState.update { it.copy(activationInput = normalized, activationError = null) }
    }

    fun pasteActivationCode(raw: String) {
        val normalized = ActivationCodeValidator.normalize(raw)
        _uiState.update {
            it.copy(
                activationInput = normalized,
                activationError = null,
                bannerMessage = if (normalized.isNotEmpty()) it.strings.activationPasteSuccess else null,
                bannerIsError = false,
            )
        }
    }

    fun submitActivationCode() {
        val state = _uiState.value
        val code = ActivationCodeValidator.normalizeForValidation(state.activationInput)
        if (!ActivationCodeValidator.isValid(code)) {
            _uiState.update { it.copy(activationError = it.strings.activationInvalidCode) }
            return
        }
        if (state.isActivating) return

        viewModelScope.launch {
            _uiState.update { it.copy(isActivating = true, activationError = null, bannerMessage = null) }
            when (val res = apiClient.exchangeActivationCode(code)) {
                is ApiResult.Success -> {
                    val saved = tokenStore.saveAccessToken(res.data.token)
                    if (!saved) {
                        _uiState.update {
                            it.copy(
                                isActivating = false,
                                activationError = it.strings.errServer,
                            )
                        }
                        return@launch
                    }
                    // Clear activation code immediately after successful exchange
                    _uiState.update {
                        it.copy(
                            isActivating = false,
                            activationInput = "",
                            activationError = null,
                            isAuthenticated = true,
                            isFreeMode = false,
                            selectedServerTab = ServerTab.PREMIUM,
                            route = AppRoute.HOME,
                        )
                    }
                    startPeriodicSyncLoop()
                    startMessageSyncLoop()
                    refreshSubscriptionAndMaybeServers(fetchServers = true)
                    fetchMessages(markRead = false)
                }
                is ApiResult.Unauthorized -> {
                    _uiState.update {
                        it.copy(
                            isActivating = false,
                            activationError = mapExchangeError(res.errorCode, it.strings),
                        )
                    }
                }
                is ApiResult.IncompatibleConfig -> {
                    _uiState.update {
                        it.copy(
                            isActivating = false,
                            activationError = mapExchangeError(res.message, it.strings),
                        )
                    }
                }
                is ApiResult.ServerError -> {
                    _uiState.update {
                        it.copy(
                            isActivating = false,
                            activationError = mapExchangeError(res.message, it.strings),
                        )
                    }
                }
                is ApiResult.NetworkError -> {
                    val msg = when {
                        res.isTlsError -> _uiState.value.strings.errTls
                        res.isTimeout -> _uiState.value.strings.errTimeout
                        else -> _uiState.value.strings.errNetwork
                    }
                    _uiState.update { it.copy(isActivating = false, activationError = msg) }
                }
                is ApiResult.InvalidResponse -> {
                    _uiState.update {
                        it.copy(
                            isActivating = false,
                            activationError = it.strings.errServer,
                        )
                    }
                }
            }
        }
    }

    fun refreshSubscriptionAndMaybeServers(fetchServers: Boolean = false) {
        refreshSubscription(silent = false)
        if (fetchServers) {
            fetchAndProbeServers()
        }
    }

    fun refreshSubscription(silent: Boolean = false) {
        val token = tokenStore.readAccessToken() ?: return
        if (_uiState.value.isSyncingSubscription) return

        viewModelScope.launch {
            if (!silent) {
                _uiState.update { it.copy(isSyncingSubscription = true) }
            }
            when (val res = apiClient.fetchServices(token)) {
                is ApiResult.Success -> {
                    val sub = res.data.service
                    _uiState.update {
                        it.copy(
                            isSyncingSubscription = false,
                            subscription = sub,
                            serverNotice = res.data.notice,
                            hasUnreadNotice = isNoticeUnread(res.data.notice),
                        )
                    }
                    if (!sub.active && isVpnActive()) {
                        stopVpn()
                        showBanner(_uiState.value.strings.errInactiveSub, isError = true)
                    }
                }
                is ApiResult.Unauthorized -> {
                    handleSessionInvalidated()
                }
                is ApiResult.NetworkError -> {
                    _uiState.update { it.copy(isSyncingSubscription = false) }
                    if (!silent) {
                        val msg = when {
                            res.isTlsError -> _uiState.value.strings.errTls
                            res.isTimeout -> _uiState.value.strings.errTimeout
                            else -> _uiState.value.strings.errNetwork
                        }
                        showBanner(msg, isError = true)
                    }
                }
                is ApiResult.IncompatibleConfig -> {
                    _uiState.update { it.copy(isSyncingSubscription = false) }
                    if (!silent) showBanner(res.message ?: _uiState.value.strings.errIncompatible, true)
                }
                is ApiResult.ServerError -> {
                    _uiState.update { it.copy(isSyncingSubscription = false) }
                    if (!silent) showBanner(res.message ?: _uiState.value.strings.errServer, true)
                }
                is ApiResult.InvalidResponse -> {
                    _uiState.update { it.copy(isSyncingSubscription = false) }
                    if (!silent) showBanner(_uiState.value.strings.errServer, true)
                }
            }
        }
    }

    fun fetchAndProbeServers() {
        val token = tokenStore.readAccessToken()
        if (token == null) {
            showBanner(_uiState.value.strings.activateFirstDesc, isError = false)
            return
        }
        if (_uiState.value.isLoadingServers) return

        viewModelScope.launch {
            _uiState.update { it.copy(isLoadingServers = true, bannerMessage = null) }
            when (val res = apiClient.fetchConnectConfigs(token)) {
                is ApiResult.Success -> {
                    val sub = res.data.service
                    val parsed = VpnConfigParser.parseAll(res.data.links)
                    val initialItems = parsed.map {
                        VpnServerItem(config = it, probe = ServerProbeResult(probing = true))
                    }
                    val chosenId = resolveSelectedServerId(initialItems.map { it.config.id })

                    _uiState.update {
                        it.copy(
                            subscription = sub,
                            serverNotice = res.data.notice,
                            hasUnreadNotice = isNoticeUnread(res.data.notice),
                            servers = initialItems,
                            selectedServerId = chosenId,
                            isLoadingServers = parsed.isNotEmpty(),
                        )
                    }

                    if (!sub.active) {
                        if (isVpnActive()) stopVpn()
                        showBanner(_uiState.value.strings.errInactiveSub, true)
                        _uiState.update { it.copy(isLoadingServers = false) }
                        return@launch
                    }

                    if (parsed.isEmpty()) {
                        showBanner(_uiState.value.strings.errNoConfig, true)
                        _uiState.update { it.copy(isLoadingServers = false) }
                        return@launch
                    }

                    prober.probeServers(parsed) { id, probeResult ->
                        _uiState.update { state ->
                            val updated = state.servers.map { item ->
                                if (item.config.id == id) item.copy(probe = probeResult) else item
                            }
                            state.copy(servers = updated)
                        }
                    }

                    _uiState.update { it.copy(isLoadingServers = false) }
                    pickBestReachableServer()
                }
                is ApiResult.Unauthorized -> {
                    _uiState.update { it.copy(isLoadingServers = false) }
                    handleSessionInvalidated()
                }
                is ApiResult.IncompatibleConfig -> {
                    _uiState.update { it.copy(isLoadingServers = false) }
                    showBanner(res.message ?: _uiState.value.strings.errIncompatible, true)
                }
                is ApiResult.NetworkError -> {
                    _uiState.update { it.copy(isLoadingServers = false) }
                    val msg = when {
                        res.isTlsError -> _uiState.value.strings.errTls
                        res.isTimeout -> _uiState.value.strings.errTimeout
                        else -> _uiState.value.strings.errNetwork
                    }
                    showBanner(msg, true)
                }
                is ApiResult.ServerError -> {
                    _uiState.update { it.copy(isLoadingServers = false) }
                    showBanner(res.message ?: _uiState.value.strings.errServer, true)
                }
                is ApiResult.InvalidResponse -> {
                    _uiState.update { it.copy(isLoadingServers = false) }
                    showBanner(_uiState.value.strings.errServer, true)
                }
            }
        }
    }

    private fun resolveSelectedServerId(availableIds: List<String>): String? {
        val current = _uiState.value.selectedServerId
        return when {
            current != null && current in availableIds -> current
            else -> availableIds.firstOrNull()
        }
    }

    private fun pickBestReachableServer() {
        val best = _uiState.value.servers
            .filter { it.probe.reachable && it.probe.latencyMs != null }
            .minByOrNull { it.probe.latencyMs ?: Int.MAX_VALUE }
            ?: return
        tokenStore.saveSelectedServerId(best.config.id)
        _uiState.update { it.copy(selectedServerId = best.config.id) }
    }

    fun isVpnActive(): Boolean {
        val st = _uiState.value.telemetry.state
        return st == VpnConnectionState.CONNECTED || st == VpnConnectionState.CONNECTING
    }

    /**
     * Initiates a real VPN start after permission has been granted in Activity.
     * Automatically picks the best reachable config and silently fails over on drop.
     */
    fun connectSelectedServer(isFailover: Boolean = false) {
        val state = _uiState.value
        if (!state.isAuthenticated && !state.isFreeMode) {
            navigateTo(AppRoute.ACCESS_SELECTION)
            return
        }
        val sub = state.subscription
        if (state.isAuthenticated && sub != null && !sub.active) {
            userWantsConnected = false
            failedServerIds.clear()
            showBanner(state.strings.errInactiveSub, true)
            return
        }
        if (!isFailover) {
            failedServerIds.clear()
        }
        userWantsConnected = true

        val chosen = state.servers
            .filter { it.config.id !in failedServerIds }
            .sortedWith(
                compareBy<VpnServerItem>(
                    { !it.probe.reachable },
                    { it.probe.latencyMs ?: Int.MAX_VALUE },
                ),
            )
            .firstOrNull()
            ?: state.selectedServer

        if (chosen == null) {
            if (!isFailover) {
                showBanner(state.strings.errNoConfig, true)
                fetchAndProbeServers()
            }
            return
        }

        tokenStore.saveSelectedServerId(chosen.config.id)
        _uiState.update { it.copy(selectedServerId = chosen.config.id) }

        val app = getApplication<Application>()
        AsamPingVpnService.refreshEngineAvailability(app)
        val intent = Intent(app, AsamPingVpnService::class.java).apply {
            action = AsamPingVpnService.ACTION_START
            putExtra(AsamPingVpnService.EXTRA_XRAY_JSON, chosen.config.xrayJson)
            putExtra(AsamPingVpnService.EXTRA_SERVER_ID, chosen.config.id)
            putExtra(AsamPingVpnService.EXTRA_SERVER_LABEL, "AsamPing")
            putExtra(AsamPingVpnService.EXTRA_SERVER_ADDRESS, chosen.config.address)
        }
        ContextCompat.startForegroundService(app, intent)
    }

    fun onVpnPermissionDenied() {
        userWantsConnected = false
        failedServerIds.clear()
        AsamPingVpnService.reportVpnError("VPN_PERMISSION_DENIED")
        showBanner(_uiState.value.strings.errVpnPermissionDenied, isError = true)
    }

    fun stopVpn() {
        userWantsConnected = false
        failedServerIds.clear()
        val app = getApplication<Application>()
        val intent = Intent(app, AsamPingVpnService::class.java).apply {
            action = AsamPingVpnService.ACTION_STOP
        }
        runCatching { app.startService(intent) }
    }

    fun requestRevokeDialog(show: Boolean) {
        _uiState.update { it.copy(showRevokeDialog = show) }
    }

    fun confirmRevokeSession() {
        val token = tokenStore.readAccessToken()
        _uiState.update { it.copy(showRevokeDialog = false, isRevoking = true) }

        viewModelScope.launch {
            if (isVpnActive()) stopVpn()
            if (token != null) {
                apiClient.revokeSession(token)
            }
            handleSessionInvalidated(showExpiredBanner = false)
            _uiState.update { it.copy(isRevoking = false) }
        }
    }

    private fun handleSessionInvalidated(showExpiredBanner: Boolean = true) {
        userWantsConnected = false
        failedServerIds.clear()
        if (isVpnActive()) stopVpn()
        syncLoopJob?.cancel()
        messageLoopJob?.cancel()
        tokenStore.clearSession()
        _uiState.update {
            it.copy(
                isAuthenticated = false,
                subscription = null,
                serverNotice = "",
                hasUnreadNotice = false,
                serverMessages = emptyList(),
                servers = emptyList(),
                selectedServerId = null,
                isSyncingSubscription = false,
                route = AppRoute.ACTIVATION,
                bannerMessage = if (showExpiredBanner) it.strings.errUnauthorized else null,
                bannerIsError = showExpiredBanner,
            )
        }
    }

    fun refreshFreeStatus() {
        if (_uiState.value.isAuthenticated) return
        viewModelScope.launch {
            when (val res = apiClient.fetchFreeStatus()) {
                is ApiResult.Success -> {
                    val fs = res.data
                    val wasFree = _uiState.value.isFreeMode
                    _uiState.update { state ->
                        val next = state.copy(freeStatus = fs)
                        if (!fs.enabled && wasFree) {
                            next.copy(
                                isFreeMode = false,
                                servers = emptyList(),
                                selectedServerId = null,
                                bannerMessage = fs.disabledMessage.ifBlank { state.strings.freeUnavailableMsg },
                                bannerIsError = false,
                            )
                        } else {
                            next
                        }
                    }
                    if (!fs.enabled && wasFree && isVpnActive()) {
                        stopVpn()
                    }
                }
                else -> Unit
            }
        }
    }

    fun enterFreeMode() {
        if (_uiState.value.isAuthenticated || _uiState.value.isLoadingFree) return
        viewModelScope.launch {
            _uiState.update { it.copy(isLoadingFree = true, bannerMessage = null) }
            when (val res = apiClient.fetchFreeLinks()) {
                is ApiResult.Success -> {
                    val parsed = VpnConfigParser.parseAll(res.data.links)
                    if (parsed.isEmpty()) {
                        val msg = if (_uiState.value.strings.isRtl) {
                            "فرمت کانفیگ رایگان دریافتی از سرور توسط برنامه پشتیبانی نمی‌شود."
                        } else {
                            "The free config format returned by the server is not supported."
                        }
                        _uiState.update {
                            it.copy(
                                isLoadingFree = false,
                                isFreeMode = false,
                                bannerMessage = if (res.data.links.isNotEmpty()) msg else it.strings.freeUnavailableMsg,
                                bannerIsError = res.data.links.isNotEmpty(),
                            )
                        }
                        return@launch
                    }
                    val initialItems = parsed.map {
                        VpnServerItem(config = it, probe = ServerProbeResult(probing = true))
                    }
                    _uiState.update {
                        it.copy(
                            isLoadingFree = false,
                            isFreeMode = true,
                            selectedServerTab = ServerTab.FREE,
                            serverNotice = res.data.notice,
                            hasUnreadNotice = isNoticeUnread(res.data.notice),
                            servers = initialItems,
                            selectedServerId = initialItems.firstOrNull()?.config?.id,
                            route = AppRoute.HOME,
                        )
                    }
                    prober.probeServers(parsed) { id, probeResult ->
                        _uiState.update { state ->
                            val updated = state.servers.map { item ->
                                if (item.config.id == id) item.copy(probe = probeResult) else item
                            }
                            state.copy(servers = updated)
                        }
                    }
                    pickBestReachableServer()
                }
                is ApiResult.Unauthorized -> {
                    val disabledMsg = res.errorCode?.takeIf { it.isNotBlank() && it != "free_disabled" }
                        ?: _uiState.value.freeStatus.disabledMessage.ifBlank { _uiState.value.strings.freeUnavailableMsg }
                    _uiState.update {
                        it.copy(
                            isLoadingFree = false,
                            isFreeMode = false,
                            freeStatus = it.freeStatus.copy(enabled = false, serverCount = 0),
                            bannerMessage = disabledMsg,
                            bannerIsError = false,
                        )
                    }
                }
                is ApiResult.ServerError -> {
                    val disabledMsg = res.message?.takeIf { it.isNotBlank() }
                        ?: _uiState.value.freeStatus.disabledMessage.ifBlank { _uiState.value.strings.freeUnavailableMsg }
                    _uiState.update {
                        it.copy(
                            isLoadingFree = false,
                            isFreeMode = false,
                            freeStatus = it.freeStatus.copy(enabled = false, serverCount = 0),
                            bannerMessage = disabledMsg,
                            bannerIsError = false,
                        )
                    }
                }
                else -> {
                    _uiState.update {
                        it.copy(
                            isLoadingFree = false,
                            bannerMessage = it.strings.errNetwork,
                            bannerIsError = true,
                        )
                    }
                }
            }
        }
    }

    fun exitFreeMode() {
        if (isVpnActive()) stopVpn()
        _uiState.update {
            it.copy(
                isFreeMode = false,
                servers = emptyList(),
                selectedServerId = null,
                route = AppRoute.ACCESS_SELECTION,
            )
        }
    }

    fun showFreeAccessUnavailable() {
        enterFreeMode()
    }

    private fun isNoticeUnread(notice: String): Boolean {
        val trimmed = notice.trim()
        if (trimmed.isEmpty()) return false
        val readNotice = noticePrefs.getString("last_read_notice", "") ?: ""
        return trimmed != readNotice
    }

    fun showNoticeDialog(show: Boolean) {
        if (show) {
            val currentNotice = _uiState.value.serverNotice.trim()
            if (currentNotice.isNotEmpty()) {
                noticePrefs.edit().putString("last_read_notice", currentNotice).apply()
            }
            val unreadLocal = _uiState.value.serverMessages.filter { !it.seen }.take(30)
            _uiState.update { state ->
                state.copy(
                    showNoticeDialog = true,
                    hasUnreadNotice = false,
                    serverMessages = state.serverMessages.map { it.copy(seen = true) },
                )
            }
            val token = tokenStore.readAccessToken()
            if (token != null && unreadLocal.isNotEmpty()) {
                viewModelScope.launch {
                    unreadLocal.forEach { msg -> apiClient.markMessageRead(token, msg.id) }
                }
            }
            fetchMessages(markRead = true)
        } else {
            _uiState.update { it.copy(showNoticeDialog = false) }
        }
    }

    fun fetchDevices() {
        val token = tokenStore.readAccessToken() ?: return
        if (_uiState.value.isLoadingDevices) return
        viewModelScope.launch {
            _uiState.update { it.copy(isLoadingDevices = true) }
            when (val res = apiClient.fetchDevices(token)) {
                is ApiResult.Success -> {
                    _uiState.update {
                        it.copy(
                            isLoadingDevices = false,
                            devices = res.data.devices,
                            deviceCapacity = res.data.capacity,
                            canRemoveDevices = res.data.canRemove,
                            canRenameDevice = res.data.canRename,
                        )
                    }
                }
                is ApiResult.Unauthorized -> {
                    _uiState.update { it.copy(isLoadingDevices = false) }
                    if (res.httpCode == 401) handleSessionInvalidated()
                }
                else -> _uiState.update { it.copy(isLoadingDevices = false) }
            }
        }
    }

    fun renameCurrentDevice(newName: String) {
        val token = tokenStore.readAccessToken() ?: return
        val trimmed = newName.trim()
        if (trimmed.isEmpty()) return
        viewModelScope.launch {
            when (apiClient.renameCurrentDevice(token, trimmed)) {
                is ApiResult.Success -> {
                    showBanner(
                        if (_uiState.value.strings.isRtl) "نام دستگاه به‌روزرسانی شد." else "Device renamed.",
                        isError = false,
                    )
                    fetchDevices()
                }
                else -> showBanner(_uiState.value.strings.errServer, isError = true)
            }
        }
    }

    fun revokeRemoteDevice(deviceId: String) {
        val token = tokenStore.readAccessToken() ?: return
        val idLong = deviceId.toLongOrNull() ?: return
        viewModelScope.launch {
            when (val res = apiClient.revokeDeviceById(token, idLong)) {
                is ApiResult.Success -> {
                    if (res.data) {
                        handleSessionInvalidated(showExpiredBanner = false)
                    } else {
                        showBanner(
                            if (_uiState.value.strings.isRtl) "دستگاه با موفقیت حذف شد." else "Device removed.",
                            isError = false,
                        )
                        fetchDevices()
                    }
                }
                else -> showBanner(_uiState.value.strings.errServer, isError = true)
            }
        }
    }

    fun fetchMessages(markRead: Boolean = false) {
        val token = tokenStore.readAccessToken() ?: return
        viewModelScope.launch {
            when (val res = apiClient.fetchMessages(token)) {
                is ApiResult.Success -> {
                    val messages = res.data
                    val shouldMarkRead = markRead || _uiState.value.showNoticeDialog
                    if (shouldMarkRead) {
                        val unread = messages.filter { !it.seen }.take(30)
                        _uiState.update { it.copy(serverMessages = messages.map { m -> m.copy(seen = true) }) }
                        unread.forEach { msg ->
                            apiClient.markMessageRead(token, msg.id)
                        }
                    } else {
                        _uiState.update { it.copy(serverMessages = messages) }
                    }
                }
                else -> Unit
            }
        }
    }

    fun applyDeepLinkCode(rawCode: String) {
        val normalized = ActivationCodeValidator.normalize(rawCode)
        if (normalized.isNotEmpty()) {
            _uiState.update {
                it.copy(
                    activationInput = normalized,
                    activationError = null,
                    route = AppRoute.ACTIVATION,
                )
            }
        }
    }

    private fun mapExchangeError(code: String?, strings: AppStrings): String {
        val fa = strings.isRtl
        if (code != null && code.startsWith("capacity_full:")) {
            val parts = code.split(":")
            val active = parts.getOrNull(1)?.toIntOrNull()
            val cap = parts.getOrNull(2)?.toIntOrNull()
            if (active != null && cap != null && cap > 0) {
                return if (fa) {
                    "ظرفیت این اشتراک تکمیل است ($active کاربر فعال از $cap کاربر مجاز). یکی از دستگاه‌های قبلی را حذف کنید و دوباره کد بزنید."
                } else {
                    "Subscription limit reached ($active of $cap active users). Remove an old device first and try again."
                }
            }
        }
        return when (code) {
            "invalid_code" -> strings.activationInvalidCode
            "code_not_found" -> if (fa) "این کد فعال‌سازی در سرور یافت نشد. دوباره از سایت کد بسازید." else "Activation code not found on server."
            "code_already_used" -> if (fa) "این کد قبلاً استفاده شده است. یک کد جدید از سایت بسازید." else "Activation code was already used."
            "code_expired", "code_expired_or_used" -> if (fa) "کد منقضی یا استفاده‌شده است. لطفاً از سایت کد جدید صادر کنید." else "Activation code expired or already used."
            "capacity_full" -> if (fa) "ظرفیت دستگاه‌های مجاز این اشتراک تکمیل است. ابتدا یکی از دستگاه‌های قبلی را حذف کنید." else "Device capacity for this subscription is full. Remove an old device first."
            "schema_upgrade_required" -> if (fa) "نیاز به به‌روزرسانی دیتابیس سایت است (upgrade_mobile_fix.sql)." else "Database schema upgrade required on server."
            "disabled" -> if (fa) "فعال‌سازی اپلیکیشن از پنل مدیریت غیرفعال است." else "App activation is disabled by administrator."
            "account_disabled" -> if (fa) "حساب کاربری شما غیرفعال شده است." else "Your account is disabled."
            "rate_limited" -> if (fa) "تعداد تلاش زیاد بود؛ چند دقیقه دیگر امتحان کنید." else "Too many attempts. Please wait a few minutes."
            else -> code?.takeIf { it.isNotBlank() } ?: strings.errServer
        }
    }

    fun showAboutDialog(show: Boolean) {
        _uiState.update { it.copy(showAboutDialog = show) }
    }

    fun dismissUpdateDialog() {
        _uiState.update { it.copy(showUpdateDialog = false) }
    }

    fun checkForAppUpdate(openDialog: Boolean = true) {
        if (_uiState.value.updateState.checking) {
            if (openDialog) {
                _uiState.update { it.copy(showUpdateDialog = true) }
            }
            return
        }
        _uiState.update {
            it.copy(
                showUpdateDialog = if (openDialog) true else it.showUpdateDialog,
                updateState = it.updateState.copy(checking = true, error = null),
            )
        }
        viewModelScope.launch {
            when (val res = apiClient.checkAppUpdate()) {
                is ApiResult.Success -> {
                    val info = res.data
                    val currentCode = BuildConfig.VERSION_CODE
                    val available = info.versionCode > currentCode
                    val forced = currentCode < info.minSupportedCode
                    _uiState.update {
                        it.copy(
                            updateState = AppUpdateState(
                                checking = false,
                                checked = true,
                                updateAvailable = available,
                                forceUpdate = forced,
                                info = info,
                                error = null,
                            ),
                        )
                    }
                }
                is ApiResult.NetworkError -> {
                    val msg = when {
                        res.isTlsError -> _uiState.value.strings.errTls
                        res.isTimeout -> _uiState.value.strings.errTimeout
                        else -> _uiState.value.strings.errNetwork
                    }
                    _uiState.update {
                        it.copy(
                            updateState = it.updateState.copy(
                                checking = false,
                                checked = true,
                                error = msg,
                            ),
                        )
                    }
                }
                else -> {
                    _uiState.update {
                        it.copy(
                            updateState = it.updateState.copy(
                                checking = false,
                                checked = true,
                                error = _uiState.value.strings.errServer,
                            ),
                        )
                    }
                }
            }
        }
    }

    fun dismissBanner() {
        _uiState.update { it.copy(bannerMessage = null) }
    }

    fun showBanner(message: String, isError: Boolean) {
        _uiState.update { it.copy(bannerMessage = message, bannerIsError = isError) }
    }

    // ---- Network Speed Test / Diagnostics ----

    fun refreshSpeedTestNetworkPath() {
        val path = speedTestEngine.detectNetworkPath()
        _uiState.update {
            it.copy(
                speedTest = it.speedTest.copy(
                    networkPath = path,
                    isVpnTransportActive = path == NetworkPathType.VPN_TUNNEL,
                ),
            )
        }
    }

    fun setSpeedTestProfile(profile: SpeedTestProfile) {
        val phase = _uiState.value.speedTest.phase
        if (phase == SpeedTestPhase.PROBING_LATENCY ||
            phase == SpeedTestPhase.TESTING_DOWNLOAD ||
            phase == SpeedTestPhase.TESTING_UPLOAD
        ) {
            return
        }
        _uiState.update { it.copy(speedTest = it.speedTest.copy(profile = profile)) }
    }

    fun startSpeedTest() {
        speedTestJob?.cancel()
        val path = speedTestEngine.detectNetworkPath()
        val profile = _uiState.value.speedTest.profile
        if (path == NetworkPathType.OFFLINE) {
            _uiState.update {
                it.copy(
                    speedTest = it.speedTest.copy(
                        phase = SpeedTestPhase.ERROR,
                        networkPath = path,
                        isVpnTransportActive = false,
                        errorMessage = it.strings.errSpeedTestOffline,
                    ),
                )
            }
            return
        }

        _uiState.update {
            it.copy(
                speedTest = it.speedTest.copy(
                    phase = SpeedTestPhase.PROBING_LATENCY,
                    networkPath = path,
                    isVpnTransportActive = path == NetworkPathType.VPN_TUNNEL,
                    liveGaugeMbps = 0.0,
                    phaseProgress = 0f,
                    latencyMs = null,
                    jitterMs = null,
                    minLatencyMs = null,
                    maxLatencyMs = null,
                    downloadMbps = null,
                    uploadMbps = null,
                    downloadSamples = emptyList(),
                    uploadSamples = emptyList(),
                    bytesTransferred = 0L,
                    errorMessage = null,
                ),
            )
        }

        speedTestJob = viewModelScope.launch {
            try {
                val result = speedTestEngine.runFullTest(profile) { event ->
                    _uiState.update { state ->
                        val prev = state.speedTest
                        state.copy(
                            speedTest = prev.copy(
                                phase = event.phase,
                                liveGaugeMbps = event.liveGaugeMbps,
                                phaseProgress = event.phaseProgress,
                                latencyMs = event.latencyMs ?: prev.latencyMs,
                                jitterMs = event.jitterMs ?: prev.jitterMs,
                                minLatencyMs = event.minLatencyMs ?: prev.minLatencyMs,
                                maxLatencyMs = event.maxLatencyMs ?: prev.maxLatencyMs,
                                downloadMbps = event.downloadMbps ?: prev.downloadMbps,
                                uploadMbps = event.uploadMbps ?: prev.uploadMbps,
                                bytesTransferred = event.bytesTransferred,
                                activeEndpointLabel = event.endpointHost,
                                downloadSamples = event.newDownloadSample?.let {
                                    (prev.downloadSamples + it).takeLast(48)
                                } ?: prev.downloadSamples,
                                uploadSamples = event.newUploadSample?.let {
                                    (prev.uploadSamples + it).takeLast(48)
                                } ?: prev.uploadSamples,
                            ),
                        )
                    }
                }
                tokenStore.saveLastSpeedTest(result)
                _uiState.update { state ->
                    state.copy(
                        speedTest = state.speedTest.copy(
                            phase = SpeedTestPhase.COMPLETED,
                            liveGaugeMbps = result.downloadMbps ?: 0.0,
                            phaseProgress = 1f,
                            latencyMs = result.latencyMs,
                            jitterMs = result.jitterMs,
                            minLatencyMs = result.minLatencyMs,
                            maxLatencyMs = result.maxLatencyMs,
                            downloadMbps = result.downloadMbps,
                            uploadMbps = result.uploadMbps,
                            bytesTransferred = result.bytesUsed,
                            lastResult = result,
                            errorMessage = null,
                        ),
                    )
                }
            } catch (_: CancellationException) {
                _uiState.update {
                    it.copy(
                        speedTest = it.speedTest.copy(
                            phase = SpeedTestPhase.CANCELLED,
                            liveGaugeMbps = 0.0,
                        ),
                    )
                }
            } catch (_: Exception) {
                _uiState.update {
                    it.copy(
                        speedTest = it.speedTest.copy(
                            phase = SpeedTestPhase.ERROR,
                            liveGaugeMbps = 0.0,
                            errorMessage = it.strings.errSpeedTestFailed,
                        ),
                    )
                }
            }
        }
    }

    fun cancelSpeedTest() {
        val active = speedTestJob?.isActive == true
        speedTestJob?.cancel()
        speedTestJob = null
        if (active) {
            _uiState.update {
                it.copy(
                    speedTest = it.speedTest.copy(
                        phase = SpeedTestPhase.CANCELLED,
                        liveGaugeMbps = 0.0,
                    ),
                )
            }
        }
    }

    fun checkBackendHealth() {
        if (_uiState.value.speedTest.backendHealth.checking) return
        AsamPingVpnService.refreshEngineAvailability(getApplication())
        _uiState.update {
            it.copy(
                speedTest = it.speedTest.copy(
                    backendHealth = it.speedTest.backendHealth.copy(checking = true),
                ),
            )
        }
        viewModelScope.launch {
            val health = apiClient.checkHealth()
            _uiState.update {
                it.copy(
                    speedTest = it.speedTest.copy(backendHealth = health),
                )
            }
        }
    }

    private fun mapVpnErrorCode(code: String, strings: AppStrings): String = when (code) {
        "LIBV2RAY_MISSING" -> strings.errEngineMissing
        "VPN_PERMISSION_DENIED" -> strings.errVpnPermissionDenied
        "INVALID_CONFIG" -> strings.errIncompatible
        "TUN_CREATE_FAILED" -> strings.errVpnPermissionDenied
        else -> strings.statusFailed
    }
}

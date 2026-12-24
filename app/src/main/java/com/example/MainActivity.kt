package com.example

import android.Manifest
import android.app.Activity
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.net.VpnService
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.viewModels
import androidx.compose.animation.AnimatedContent
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.togetherWith
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.Logout
import androidx.compose.material.icons.rounded.OpenInBrowser
import androidx.compose.material.icons.rounded.Speed
import androidx.compose.material.icons.rounded.SwapHoriz
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.DrawerValue
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalDrawerSheet
import androidx.compose.material3.ModalNavigationDrawer
import androidx.compose.material3.NavigationDrawerItem
import androidx.compose.material3.NavigationDrawerItemDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDrawerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.example.data.AppRoute
import com.example.data.AsamPingEndpoints
import com.example.ui.AsamPingViewModel
import com.example.ui.components.AsamPingBottomBar
import com.example.ui.components.AsamPingLogo
import com.example.ui.screens.AccessSelectionScreen
import com.example.ui.screens.ActivationScreen
import com.example.ui.screens.DevicesScreen
import com.example.ui.screens.DiagnosticsScreen
import com.example.ui.screens.HomeScreen
import com.example.ui.screens.ServersScreen
import com.example.ui.screens.SettingsScreen
import com.example.ui.screens.SubscriptionScreen
import com.example.ui.theme.AsamBgPrimary
import com.example.ui.theme.AsamBgSecondary
import com.example.ui.theme.AsamCardBg
import com.example.ui.theme.AsamCyanFree
import com.example.ui.theme.AsamDivider
import com.example.ui.theme.AsamError
import com.example.ui.theme.AsamPingTheme
import com.example.ui.theme.AsamPurpleBright
import com.example.ui.theme.AsamPurpleDeep
import com.example.ui.theme.AsamTextPrimary
import com.example.ui.theme.AsamTextSecondary
import kotlinx.coroutines.launch

class MainActivity : ComponentActivity() {
    private val viewModel: AsamPingViewModel by viewModels()

    private val vpnPermissionLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult(),
    ) { result ->
        if (result.resultCode == Activity.RESULT_OK) {
            viewModel.connectSelectedServer()
        } else {
            viewModel.onVpnPermissionDenied()
        }
    }

    private val notificationPermissionLauncher = registerForActivityResult(
        ActivityResultContracts.RequestPermission(),
    ) {
        // Proceed with VPN preparation regardless of notification grant
        prepareAndConnectVpn()
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        handleDeepLink(intent)

        setContent {
            val state by viewModel.uiState.collectAsStateWithLifecycle()
            val drawerState = rememberDrawerState(DrawerValue.Closed)
            val scope = rememberCoroutineScope()

            AsamPingTheme(isRtl = state.strings.isRtl) {
                ModalNavigationDrawer(
                    drawerState = drawerState,
                    gesturesEnabled = state.route == AppRoute.HOME,
                    drawerContent = {
                        ModalDrawerSheet(
                            drawerContainerColor = AsamBgSecondary,
                            drawerContentColor = AsamTextPrimary,
                            modifier = Modifier.width(290.dp),
                        ) {
                            Column(
                                modifier = Modifier
                                    .statusBarsPadding()
                                    .padding(horizontal = 20.dp, vertical = 18.dp),
                            ) {
                                Row(
                                    verticalAlignment = Alignment.CenterVertically,
                                    horizontalArrangement = Arrangement.spacedBy(12.dp),
                                ) {
                                    AsamPingLogo(size = 44.dp)
                                    Column {
                                        Text(
                                            text = state.strings.brandName,
                                            style = MaterialTheme.typography.titleLarge.copy(fontWeight = FontWeight.Bold),
                                            color = AsamTextPrimary,
                                        )
                                        Text(
                                            text = "${state.strings.appTitle} • v${BuildConfig.VERSION_NAME}",
                                            style = MaterialTheme.typography.labelSmall,
                                            color = AsamTextSecondary,
                                        )
                                    }
                                }
                            }
                            HorizontalDivider(color = AsamDivider)
                            Spacer(modifier = Modifier.height(8.dp))

                            NavigationDrawerItem(
                                label = { Text(state.strings.settingsDiagnostics) },
                                icon = { Icon(Icons.Rounded.Speed, contentDescription = null, tint = AsamCyanFree) },
                                selected = state.route == AppRoute.DIAGNOSTICS,
                                onClick = {
                                    scope.launch { drawerState.close() }
                                    viewModel.navigateTo(AppRoute.DIAGNOSTICS)
                                },
                                colors = NavigationDrawerItemDefaults.colors(
                                    unselectedContainerColor = Color.Transparent,
                                    selectedContainerColor = AsamPurpleDeep.copy(alpha = 0.45f),
                                    unselectedTextColor = AsamTextPrimary,
                                    selectedTextColor = AsamTextPrimary,
                                ),
                                modifier = Modifier.padding(horizontal = 12.dp),
                            )
                            NavigationDrawerItem(
                                label = { Text(state.strings.settingsChangeSub) },
                                icon = { Icon(Icons.Rounded.SwapHoriz, contentDescription = null, tint = AsamPurpleBright) },
                                selected = false,
                                onClick = {
                                    scope.launch { drawerState.close() }
                                    viewModel.navigateTo(AppRoute.ACCESS_SELECTION)
                                },
                                colors = NavigationDrawerItemDefaults.colors(
                                    unselectedContainerColor = Color.Transparent,
                                    unselectedTextColor = AsamTextPrimary,
                                ),
                                modifier = Modifier.padding(horizontal = 12.dp),
                            )
                            NavigationDrawerItem(
                                label = { Text(state.strings.settingsWebsite) },
                                icon = { Icon(Icons.Rounded.OpenInBrowser, contentDescription = null, tint = AsamPurpleBright) },
                                selected = false,
                                onClick = {
                                    scope.launch { drawerState.close() }
                                    openExternalHttps(this@MainActivity, AsamPingEndpoints.OFFICIAL_SITE_URL)
                                },
                                colors = NavigationDrawerItemDefaults.colors(
                                    unselectedContainerColor = Color.Transparent,
                                    unselectedTextColor = AsamTextPrimary,
                                ),
                                modifier = Modifier.padding(horizontal = 12.dp),
                            )
                            NavigationDrawerItem(
                                label = { Text(state.strings.settingsAbout) },
                                icon = { Icon(Icons.Rounded.Info, contentDescription = null, tint = AsamPurpleBright) },
                                selected = false,
                                onClick = {
                                    scope.launch { drawerState.close() }
                                    viewModel.showAboutDialog(true)
                                },
                                colors = NavigationDrawerItemDefaults.colors(
                                    unselectedContainerColor = Color.Transparent,
                                    unselectedTextColor = AsamTextPrimary,
                                ),
                                modifier = Modifier.padding(horizontal = 12.dp),
                            )
                            if (state.isAuthenticated) {
                                Spacer(modifier = Modifier.weight(1f))
                                HorizontalDivider(color = AsamDivider)
                                NavigationDrawerItem(
                                    label = { Text(state.strings.revokeSessionButton) },
                                    icon = { Icon(Icons.Rounded.Logout, contentDescription = null, tint = AsamError) },
                                    selected = false,
                                    onClick = {
                                        scope.launch { drawerState.close() }
                                        viewModel.requestRevokeDialog(true)
                                    },
                                    colors = NavigationDrawerItemDefaults.colors(
                                        unselectedContainerColor = Color.Transparent,
                                        unselectedTextColor = AsamError,
                                    ),
                                    modifier = Modifier.padding(horizontal = 12.dp, vertical = 10.dp),
                                )
                            }
                        }
                    },
                ) {
                    val showBottomBar = state.route in setOf(
                        AppRoute.HOME,
                        AppRoute.SERVERS,
                        AppRoute.SUBSCRIPTION,
                        AppRoute.DEVICES,
                        AppRoute.SETTINGS,
                        AppRoute.ACCESS_SELECTION,
                        AppRoute.ACTIVATION,
                    )

                    Scaffold(
                        modifier = Modifier.fillMaxSize(),
                        containerColor = AsamBgPrimary,
                        bottomBar = {
                            if (showBottomBar) {
                                AsamPingBottomBar(
                                    currentRoute = when (state.route) {
                                        AppRoute.ACCESS_SELECTION, AppRoute.ACTIVATION -> AppRoute.SUBSCRIPTION
                                        else -> state.route
                                    },
                                    strings = state.strings,
                                    onSelect = { viewModel.navigateTo(it) },
                                )
                            }
                        },
                    ) { innerPadding ->
                        Box(
                            modifier = Modifier
                                .fillMaxSize()
                                .padding(bottom = innerPadding.calculateBottomPadding()),
                        ) {
                            AnimatedContent(
                                targetState = state.route,
                                transitionSpec = { fadeIn() togetherWith fadeOut() },
                                label = "route_transition",
                            ) { route ->
                                when (route) {
                                    AppRoute.HOME -> HomeScreen(
                                        state = state,
                                        onMenuClick = { scope.launch { drawerState.open() } },
                                        onNoticeClick = { viewModel.showNoticeDialog(true) },
                                        onPowerClick = { handlePowerToggle() },
                                        onSelectServerClick = {
                                            if (state.isAuthenticated) viewModel.navigateTo(AppRoute.SERVERS)
                                            else viewModel.navigateTo(AppRoute.ACCESS_SELECTION)
                                        },
                                        onDiagnosticsClick = { viewModel.navigateTo(AppRoute.DIAGNOSTICS) },
                                    )
                                    AppRoute.ACCESS_SELECTION -> AccessSelectionScreen(
                                        state = state,
                                        onBack = { viewModel.navigateBack() },
                                        onSelectPremium = { viewModel.navigateTo(AppRoute.ACTIVATION) },
                                        onSelectFree = { viewModel.showFreeAccessUnavailable() },
                                    )
                                    AppRoute.ACTIVATION -> ActivationScreen(
                                        state = state,
                                        onBack = { viewModel.navigateBack() },
                                        onCodeChanged = { viewModel.updateActivationInput(it) },
                                        onPasteCode = { viewModel.pasteActivationCode(it) },
                                        onSubmit = { viewModel.submitActivationCode() },
                                        onGetCodeFromWebsite = {
                                            openExternalHttps(this@MainActivity, AsamPingEndpoints.ACTIVATION_PAGE_URL)
                                        },
                                    )
                                    AppRoute.SERVERS -> ServersScreen(
                                        state = state,
                                        onBack = { viewModel.navigateBack() },
                                        onTabChange = { viewModel.setServerTab(it) },
                                        onRefresh = { viewModel.fetchAndProbeServers() },
                                        onAutoSelectToggle = { viewModel.setAutoSelectServer(it) },
                                        onSelectServer = { viewModel.selectServer(it) },
                                    )
                                    AppRoute.SUBSCRIPTION -> SubscriptionScreen(
                                        state = state,
                                        onBack = { viewModel.navigateBack() },
                                        onRefresh = { viewModel.refreshSubscription(silent = false) },
                                        onRenew = {
                                            val url = state.subscription?.renewalUrl()
                                                ?: AsamPingEndpoints.ACTIVATION_PAGE_URL
                                            openExternalHttps(this@MainActivity, url)
                                        },
                                        onActivateClick = { viewModel.navigateTo(AppRoute.ACCESS_SELECTION) },
                                    )
                                    AppRoute.DEVICES -> DevicesScreen(
                                        state = state,
                                        onBack = { viewModel.navigateBack() },
                                        onRefreshDevices = { viewModel.fetchDevices() },
                                        onRenameCurrentDevice = { viewModel.renameCurrentDevice(it) },
                                        onRevokeRemoteDevice = { viewModel.revokeRemoteDevice(it) },
                                        onRevokeClick = { viewModel.requestRevokeDialog(true) },
                                    )
                                    AppRoute.SETTINGS -> SettingsScreen(
                                        state = state,
                                        onBack = { viewModel.navigateBack() },
                                        onAutoSelectToggle = { viewModel.setAutoSelectServer(it) },
                                        onLanguageChange = { viewModel.toggleLanguage(it) },
                                        onOpenDiagnostics = { viewModel.navigateTo(AppRoute.DIAGNOSTICS) },
                                        onRefreshSub = { viewModel.refreshSubscription(silent = false) },
                                        onOpenWebsite = {
                                            openExternalHttps(this@MainActivity, AsamPingEndpoints.OFFICIAL_SITE_URL)
                                        },
                                        onChangeSubscription = { viewModel.navigateTo(AppRoute.ACCESS_SELECTION) },
                                        onAboutClick = { viewModel.showAboutDialog(true) },
                                        onRevokeClick = { viewModel.requestRevokeDialog(true) },
                                    )
                                    AppRoute.DIAGNOSTICS -> DiagnosticsScreen(
                                        state = state,
                                        onBack = { viewModel.navigateBack() },
                                        onProfileChange = { viewModel.setSpeedTestProfile(it) },
                                        onStartTest = { viewModel.startSpeedTest() },
                                        onStopTest = { viewModel.cancelSpeedTest() },
                                        onCheckHealth = { viewModel.checkBackendHealth() },
                                    )
                                }
                            }

                            // Floating banner for errors / informational notices
                            state.bannerMessage?.let { msg ->
                                StatusBanner(
                                    message = msg,
                                    isError = state.bannerIsError,
                                    onDismiss = { viewModel.dismissBanner() },
                                    modifier = Modifier
                                        .align(Alignment.TopCenter)
                                        .statusBarsPadding()
                                        .padding(horizontal = 16.dp, vertical = 62.dp),
                                )
                            }
                        }
                    }

                    // Server Notice dialog
                    if (state.showNoticeDialog) {
                        AlertDialog(
                            onDismissRequest = { viewModel.showNoticeDialog(false) },
                            containerColor = AsamCardBg,
                            titleContentColor = AsamTextPrimary,
                            textContentColor = AsamTextSecondary,
                            title = { Text(state.strings.noticeTitle, fontWeight = FontWeight.Bold) },
                            text = {
                                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                    if (state.serverNotice.isNotBlank()) {
                                        Text(state.serverNotice, color = AsamTextPrimary)
                                    }
                                    state.serverMessages.take(5).forEach { msg ->
                                        HorizontalDivider(color = AsamDivider)
                                        Text(msg.title, fontWeight = FontWeight.Bold, color = AsamPurpleBright)
                                        Text(msg.body, color = AsamTextSecondary)
                                    }
                                    if (state.serverNotice.isBlank() && state.serverMessages.isEmpty()) {
                                        Text(
                                            text = if (state.strings.isRtl) "اعلان جدیدی از سرور ثبت نشده است." else "No active server announcements.",
                                        )
                                    }
                                }
                            },
                            confirmButton = {
                                TextButton(onClick = { viewModel.showNoticeDialog(false) }) {
                                    Text(state.strings.ok, color = AsamPurpleBright)
                                }
                            },
                        )
                    }

                    // Revoke confirmation dialog
                    if (state.showRevokeDialog) {
                        AlertDialog(
                            onDismissRequest = { viewModel.requestRevokeDialog(false) },
                            containerColor = AsamCardBg,
                            titleContentColor = AsamTextPrimary,
                            textContentColor = AsamTextSecondary,
                            title = { Text(state.strings.revokeDialogTitle, fontWeight = FontWeight.Bold) },
                            text = { Text(state.strings.revokeDialogBody) },
                            dismissButton = {
                                TextButton(onClick = { viewModel.requestRevokeDialog(false) }) {
                                    Text(state.strings.cancel, color = AsamTextSecondary)
                                }
                            },
                            confirmButton = {
                                TextButton(
                                    onClick = { viewModel.confirmRevokeSession() },
                                    modifier = Modifier.testTag("confirm_revoke_button"),
                                ) {
                                    Text(state.strings.confirm, color = AsamError, fontWeight = FontWeight.Bold)
                                }
                            },
                        )
                    }

                    // About dialog
                    if (state.showAboutDialog) {
                        AlertDialog(
                            onDismissRequest = { viewModel.showAboutDialog(false) },
                            containerColor = AsamCardBg,
                            titleContentColor = AsamTextPrimary,
                            textContentColor = AsamTextSecondary,
                            title = {
                                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    AsamPingLogo(size = 28.dp)
                                    Text("${state.strings.brandName} Pro", fontWeight = FontWeight.Bold)
                                }
                            },
                            text = {
                                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                    Text(state.strings.aboutBody)
                                    Text(
                                        text = "${state.strings.settingsVersion}: ${BuildConfig.VERSION_NAME} (${BuildConfig.VERSION_CODE})",
                                        style = MaterialTheme.typography.labelMedium,
                                        color = AsamPurpleBright,
                                    )
                                }
                            },
                            confirmButton = {
                                TextButton(onClick = { viewModel.showAboutDialog(false) }) {
                                    Text(state.strings.ok, color = AsamPurpleBright)
                                }
                            },
                        )
                    }
                }
            }
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        handleDeepLink(intent)
    }

    private fun handleDeepLink(intent: Intent?) {
        val data = intent?.data ?: return
        if (data.scheme == "asamping" && data.host == "activate") {
            val code = data.getQueryParameter("code").orEmpty()
            viewModel.applyDeepLinkCode(code)
        }
    }

    override fun onStart() {
        super.onStart()
        viewModel.onAppStart()
    }

    override fun onStop() {
        viewModel.onAppStop()
        super.onStop()
    }

    private fun handlePowerToggle() {
        val state = viewModel.uiState.value
        if (viewModel.isVpnActive()) {
            viewModel.stopVpn()
            return
        }
        if (!state.isAuthenticated) {
            viewModel.navigateTo(AppRoute.ACCESS_SELECTION)
            return
        }

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
            ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED
        ) {
            notificationPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
            return
        }
        prepareAndConnectVpn()
    }

    private fun prepareAndConnectVpn() {
        val state = viewModel.uiState.value
        if (!state.telemetry.engineAvailable) {
            viewModel.connectSelectedServer() // Reports honest engine-missing error without fake timer
            return
        }
        val prepareIntent = VpnService.prepare(this)
        if (prepareIntent != null) {
            vpnPermissionLauncher.launch(prepareIntent)
        } else {
            viewModel.connectSelectedServer()
        }
    }

    private fun openExternalHttps(context: Context, url: String) {
        if (!url.startsWith("https://")) return
        runCatching {
            val intent = Intent(Intent.ACTION_VIEW, Uri.parse(url)).apply {
                addCategory(Intent.CATEGORY_BROWSABLE)
                putExtras(
                    Bundle().apply {
                        putBinder("android.support.customtabs.extra.SESSION", null)
                    },
                )
            }
            context.startActivity(intent)
        }
    }
}

@Composable
private fun StatusBanner(
    message: String,
    isError: Boolean,
    onDismiss: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val bg = if (isError) AsamError.copy(alpha = 0.94f) else AsamPurpleDeep.copy(alpha = 0.96f)
    Row(
        modifier = modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(14.dp))
            .background(bg)
            .clickable(onClick = onDismiss)
            .padding(horizontal = 14.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(
            text = message,
            style = MaterialTheme.typography.bodySmall.copy(fontWeight = FontWeight.SemiBold),
            color = if (isError) AsamBgPrimary else AsamTextPrimary,
            modifier = Modifier.weight(1f),
        )
        IconButton(onClick = onDismiss) {
            Icon(
                imageVector = Icons.Rounded.Close,
                contentDescription = "Dismiss",
                tint = if (isError) AsamBgPrimary else AsamTextPrimary,
                modifier = Modifier.size(18.dp),
            )
        }
    }
}

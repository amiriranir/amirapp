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
import androidx.activity.SystemBarStyle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.viewModels
import androidx.compose.animation.AnimatedContent
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.togetherWith
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.rounded.Campaign
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Logout
import androidx.compose.material.icons.rounded.Notifications
import androidx.compose.material.icons.rounded.NotificationsNone
import androidx.compose.material.icons.rounded.OpenInBrowser
import androidx.compose.material.icons.rounded.Speed
import androidx.compose.material.icons.rounded.SwapHoriz
import androidx.compose.material.icons.rounded.SystemUpdate
import androidx.compose.material.icons.rounded.WorkspacePremium
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DrawerValue
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalDrawerSheet
import androidx.compose.material3.ModalNavigationDrawer
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDrawerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.ContextCompat
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.example.data.AppRoute
import com.example.data.AsamPingEndpoints
import com.example.data.PersianDate
import com.example.data.VpnConnectionState
import com.example.ui.AsamPingViewModel
import com.example.ui.components.AsamPingBottomBar
import com.example.ui.components.AsamPingLogo
import com.example.ui.screens.AccessSelectionScreen
import com.example.ui.screens.ActivationScreen
import com.example.ui.screens.DevicesScreen
import com.example.ui.screens.DiagnosticsScreen
import com.example.ui.screens.HomeScreen
import com.example.ui.screens.SettingsScreen
import com.example.ui.screens.SubscriptionScreen
import com.example.ui.theme.AsamBgPrimary
import com.example.ui.theme.AsamBgSecondary
import com.example.ui.theme.AsamBorderSubtle
import com.example.ui.theme.AsamCardBg
import com.example.ui.theme.AsamConnected
import com.example.ui.theme.AsamCyanFree
import com.example.ui.theme.AsamDivider
import com.example.ui.theme.AsamError
import com.example.ui.theme.AsamGold
import com.example.ui.theme.AsamPingTheme
import com.example.ui.theme.AsamPurpleBright
import com.example.ui.theme.AsamPurpleDeep
import com.example.ui.theme.AsamPurpleNeon
import com.example.ui.theme.AsamPurplePrimary
import com.example.ui.theme.AsamTextPrimary
import com.example.ui.theme.AsamTextSecondary
import com.example.ui.theme.JetBrainsMonoFamily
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
        enableEdgeToEdge(
            statusBarStyle = SystemBarStyle.dark(android.graphics.Color.TRANSPARENT),
            navigationBarStyle = SystemBarStyle.dark(android.graphics.Color.TRANSPARENT),
        )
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
                            modifier = Modifier.width(304.dp),
                        ) {
                            Column(
                                modifier = Modifier
                                    .fillMaxSize()
                                    .background(
                                        Brush.verticalGradient(
                                            colors = listOf(Color(0xFF1A0F3B), AsamBgSecondary, AsamBgPrimary),
                                        ),
                                    )
                                    .statusBarsPadding()
                                    .navigationBarsPadding()
                                    .padding(horizontal = 16.dp, vertical = 14.dp),
                            ) {
                                // Glowing brand header card
                                Box(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .clip(RoundedCornerShape(20.dp))
                                        .background(
                                            Brush.linearGradient(
                                                colors = listOf(AsamPurpleDeep.copy(alpha = 0.9f), AsamCardBg),
                                            ),
                                        )
                                        .border(1.dp, AsamPurpleBright.copy(alpha = 0.4f), RoundedCornerShape(20.dp))
                                        .padding(16.dp),
                                ) {
                                    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                                        Row(
                                            verticalAlignment = Alignment.CenterVertically,
                                            horizontalArrangement = Arrangement.spacedBy(12.dp),
                                        ) {
                                            AsamPingLogo(size = 48.dp)
                                            Column(modifier = Modifier.weight(1f)) {
                                                Text(
                                                    text = state.strings.brandName,
                                                    style = MaterialTheme.typography.titleLarge.copy(fontWeight = FontWeight.ExtraBold),
                                                    color = AsamTextPrimary,
                                                )
                                                Text(
                                                    text = if (state.strings.isRtl) "آسام پینگ" else "Secure VPN",
                                                    style = MaterialTheme.typography.labelMedium,
                                                    color = AsamPurpleBright,
                                                )
                                            }
                                            Box(
                                                modifier = Modifier
                                                    .clip(RoundedCornerShape(50))
                                                    .background(AsamBgPrimary.copy(alpha = 0.7f))
                                                    .border(1.dp, AsamBorderSubtle, RoundedCornerShape(50))
                                                    .padding(horizontal = 9.dp, vertical = 4.dp),
                                            ) {
                                                Text(
                                                    text = "v${BuildConfig.VERSION_NAME}",
                                                    style = MaterialTheme.typography.labelSmall.copy(
                                                        fontFamily = JetBrainsMonoFamily,
                                                        fontWeight = FontWeight.Bold,
                                                    ),
                                                    color = AsamTextPrimary,
                                                )
                                            }
                                        }

                                        val connected = state.telemetry.state == VpnConnectionState.CONNECTED
                                        val statusColor = when {
                                            connected -> AsamConnected
                                            state.isAuthenticated -> AsamGold
                                            else -> AsamTextSecondary
                                        }
                                        val statusLabel = when {
                                            connected -> if (state.strings.isRtl) "متصل به تونل امن" else "Connected"
                                            state.isAuthenticated -> if (state.strings.isRtl) "اشتراک فعال · آماده اتصال" else "Active Plan · Ready"
                                            else -> if (state.strings.isRtl) "اشتراک فعال نشده است" else "Not Activated"
                                        }
                                        Row(
                                            modifier = Modifier
                                                .fillMaxWidth()
                                                .clip(RoundedCornerShape(12.dp))
                                                .background(statusColor.copy(alpha = 0.14f))
                                                .border(1.dp, statusColor.copy(alpha = 0.35f), RoundedCornerShape(12.dp))
                                                .padding(horizontal = 12.dp, vertical = 8.dp),
                                            verticalAlignment = Alignment.CenterVertically,
                                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                                        ) {
                                            Box(
                                                modifier = Modifier
                                                    .size(8.dp)
                                                    .clip(CircleShape)
                                                    .background(statusColor),
                                            )
                                            Text(
                                                text = statusLabel,
                                                style = MaterialTheme.typography.labelMedium.copy(fontWeight = FontWeight.Bold),
                                                color = statusColor,
                                            )
                                        }
                                    }
                                }

                                Spacer(modifier = Modifier.height(14.dp))

                                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                    DrawerMenuRow(
                                        title = state.strings.navSubscription,
                                        subtitle = if (state.strings.isRtl) "حجم و تاریخ انقضا" else "Quota & expiry details",
                                        icon = Icons.Rounded.WorkspacePremium,
                                        accent = AsamGold,
                                        selected = state.route == AppRoute.SUBSCRIPTION,
                                        onClick = {
                                            scope.launch { drawerState.close() }
                                            viewModel.navigateTo(AppRoute.SUBSCRIPTION)
                                        },
                                    )
                                    if (!state.isAuthenticated) {
                                        DrawerMenuRow(
                                            title = state.strings.settingsChangeSub,
                                            subtitle = if (state.strings.isRtl) "ورود کد جدید یا تعویض" else "Enter code or switch",
                                            icon = Icons.Rounded.SwapHoriz,
                                            accent = AsamPurpleBright,
                                            selected = false,
                                            onClick = {
                                                scope.launch { drawerState.close() }
                                                viewModel.navigateTo(AppRoute.ACCESS_SELECTION)
                                            },
                                        )
                                    }
                                    DrawerMenuRow(
                                        title = state.strings.settingsWebsite,
                                        subtitle = "asamping.ir",
                                        icon = Icons.Rounded.OpenInBrowser,
                                        accent = AsamPurpleNeon,
                                        selected = false,
                                        onClick = {
                                            scope.launch { drawerState.close() }
                                            openExternalHttps(this@MainActivity, AsamPingEndpoints.OFFICIAL_SITE_URL)
                                        },
                                    )
                                    DrawerMenuRow(
                                        title = state.strings.settingsDiagnostics,
                                        subtitle = if (state.strings.isRtl) "تست سرعت و پینگ" else "Speed test & ping",
                                        icon = Icons.Rounded.Speed,
                                        accent = AsamCyanFree,
                                        selected = state.route == AppRoute.DIAGNOSTICS,
                                        onClick = {
                                            scope.launch { drawerState.close() }
                                            viewModel.navigateTo(AppRoute.DIAGNOSTICS)
                                        },
                                    )
                                    DrawerMenuRow(
                                        title = state.strings.settingsCheckUpdate,
                                        subtitle = if (state.updateState.updateAvailable) {
                                            "${state.strings.updateNewBadge} · v${state.updateState.info?.version.orEmpty()}"
                                        } else {
                                            "v${BuildConfig.VERSION_NAME}"
                                        },
                                        icon = Icons.Rounded.SystemUpdate,
                                        accent = if (state.updateState.updateAvailable) AsamGold else AsamPurpleNeon,
                                        selected = false,
                                        onClick = {
                                            scope.launch { drawerState.close() }
                                            viewModel.checkForAppUpdate(openDialog = true)
                                        },
                                    )
                                }

                                Spacer(modifier = Modifier.weight(1f))

                                if (state.isAuthenticated) {
                                    HorizontalDivider(color = AsamDivider)
                                    Spacer(modifier = Modifier.height(10.dp))
                                    DrawerMenuRow(
                                        title = state.strings.revokeSessionButton,
                                        subtitle = if (state.strings.isRtl) "قطع اتصال این دستگاه" else "Sign out this device",
                                        icon = Icons.Rounded.Logout,
                                        accent = AsamError,
                                        selected = false,
                                        onClick = {
                                            scope.launch { drawerState.close() }
                                            viewModel.requestRevokeDialog(true)
                                        },
                                    )
                                    Spacer(modifier = Modifier.height(8.dp))
                                }

                                Text(
                                    text = "${state.strings.brandName} · v${BuildConfig.VERSION_NAME}",
                                    style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                                    color = AsamTextSecondary.copy(alpha = 0.65f),
                                    modifier = Modifier.align(Alignment.CenterHorizontally),
                                )
                            }
                        }
                    },
                ) {
                    val showBottomBar = state.route in setOf(
                        AppRoute.HOME,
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
                                    AppRoute.HOME, AppRoute.SERVERS -> HomeScreen(
                                        state = state,
                                        onMenuClick = { scope.launch { drawerState.open() } },
                                        onNoticeClick = { viewModel.showNoticeDialog(true) },
                                        onPowerClick = { handlePowerToggle() },
                                        onSelectServerClick = {
                                            if (state.isAuthenticated) viewModel.navigateTo(AppRoute.DIAGNOSTICS)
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
                                        onLanguageChange = { viewModel.toggleLanguage(it) },
                                        onOpenDiagnostics = { viewModel.navigateTo(AppRoute.DIAGNOSTICS) },
                                        onOpenWebsite = {
                                            openExternalHttps(this@MainActivity, AsamPingEndpoints.OFFICIAL_SITE_URL)
                                        },
                                        onCheckUpdate = { viewModel.checkForAppUpdate(openDialog = true) },
                                        onChangeSubscription = { viewModel.navigateTo(AppRoute.ACCESS_SELECTION) },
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
                            shape = RoundedCornerShape(24.dp),
                            title = {
                                Row(
                                    verticalAlignment = Alignment.CenterVertically,
                                    horizontalArrangement = Arrangement.spacedBy(10.dp),
                                ) {
                                    Box(
                                        modifier = Modifier
                                            .size(38.dp)
                                            .clip(CircleShape)
                                            .background(AsamPurplePrimary.copy(alpha = 0.2f)),
                                        contentAlignment = Alignment.Center,
                                    ) {
                                        Icon(
                                            imageVector = Icons.Rounded.Notifications,
                                            contentDescription = null,
                                            tint = AsamPurpleBright,
                                            modifier = Modifier.size(20.dp),
                                        )
                                    }
                                    Column {
                                        Text(
                                            text = state.strings.noticeTitle,
                                            style = MaterialTheme.typography.titleMedium,
                                            fontWeight = FontWeight.Bold,
                                            color = AsamTextPrimary,
                                        )
                                        Text(
                                            text = if (state.strings.isRtl) "پیام‌ها و اطلاعیه‌های مهم" else "Updates & announcements",
                                            style = MaterialTheme.typography.labelSmall,
                                            color = AsamTextSecondary,
                                        )
                                    }
                                }
                            },
                            text = {
                                val hasAny = state.serverNotice.isNotBlank() || state.serverMessages.isNotEmpty()
                                if (!hasAny) {
                                    Column(
                                        modifier = Modifier
                                            .fillMaxWidth()
                                            .padding(vertical = 18.dp),
                                        horizontalAlignment = Alignment.CenterHorizontally,
                                        verticalArrangement = Arrangement.spacedBy(10.dp),
                                    ) {
                                        Icon(
                                            imageVector = Icons.Rounded.NotificationsNone,
                                            contentDescription = null,
                                            tint = AsamTextSecondary.copy(alpha = 0.6f),
                                            modifier = Modifier.size(40.dp),
                                        )
                                        Text(
                                            text = if (state.strings.isRtl) "اعلان جدیدی ثبت نشده است." else "No new notifications.",
                                            style = MaterialTheme.typography.bodyMedium,
                                            color = AsamTextSecondary,
                                        )
                                    }
                                } else {
                                    Column(
                                        modifier = Modifier
                                            .fillMaxWidth()
                                            .heightIn(max = 340.dp)
                                            .verticalScroll(rememberScrollState()),
                                        verticalArrangement = Arrangement.spacedBy(10.dp),
                                    ) {
                                        if (state.serverNotice.isNotBlank()) {
                                            Surface(
                                                shape = RoundedCornerShape(16.dp),
                                                color = AsamPurplePrimary.copy(alpha = 0.14f),
                                                border = BorderStroke(1.dp, AsamPurpleBright.copy(alpha = 0.45f)),
                                                modifier = Modifier.fillMaxWidth(),
                                            ) {
                                                Column(
                                                    modifier = Modifier.padding(14.dp),
                                                    verticalArrangement = Arrangement.spacedBy(6.dp),
                                                ) {
                                                    Row(
                                                        verticalAlignment = Alignment.CenterVertically,
                                                        horizontalArrangement = Arrangement.spacedBy(6.dp),
                                                    ) {
                                                        Icon(
                                                            imageVector = Icons.Rounded.Campaign,
                                                            contentDescription = null,
                                                            tint = AsamGold,
                                                            modifier = Modifier.size(16.dp),
                                                        )
                                                        Text(
                                                            text = if (state.strings.isRtl) "اطلاعیه عمومی" else "Announcement",
                                                            style = MaterialTheme.typography.labelMedium,
                                                            fontWeight = FontWeight.Bold,
                                                            color = AsamGold,
                                                        )
                                                    }
                                                    Text(
                                                        text = state.serverNotice,
                                                        style = MaterialTheme.typography.bodyMedium,
                                                        color = AsamTextPrimary,
                                                        lineHeight = 22.sp,
                                                    )
                                                }
                                            }
                                        }
                                        state.serverMessages.take(15).forEach { msg ->
                                            Surface(
                                                shape = RoundedCornerShape(16.dp),
                                                color = AsamBgSecondary,
                                                border = BorderStroke(1.dp, AsamDivider),
                                                modifier = Modifier.fillMaxWidth(),
                                            ) {
                                                Column(
                                                    modifier = Modifier.padding(14.dp),
                                                    verticalArrangement = Arrangement.spacedBy(6.dp),
                                                ) {
                                                    Text(
                                                        text = msg.title,
                                                        style = MaterialTheme.typography.titleSmall,
                                                        fontWeight = FontWeight.Bold,
                                                        color = AsamPurpleBright,
                                                    )
                                                    Text(
                                                        text = msg.body,
                                                        style = MaterialTheme.typography.bodyMedium,
                                                        color = AsamTextPrimary.copy(alpha = 0.9f),
                                                        lineHeight = 22.sp,
                                                    )
                                                }
                                            }
                                        }
                                    }
                                }
                            },
                            confirmButton = {
                                Button(
                                    onClick = { viewModel.showNoticeDialog(false) },
                                    colors = ButtonDefaults.buttonColors(
                                        containerColor = AsamPurplePrimary,
                                        contentColor = Color.White,
                                    ),
                                    shape = RoundedCornerShape(12.dp),
                                    modifier = Modifier
                                        .heightIn(min = 48.dp)
                                        .fillMaxWidth()
                                        .testTag("notice_exit_button"),
                                ) {
                                    Text(
                                        text = if (state.strings.isRtl) "خروج" else "Close",
                                        fontWeight = FontWeight.Bold,
                                    )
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

                    // In-app Update dialog
                    if (state.showUpdateDialog) {
                        val upd = state.updateState
                        val info = upd.info
                        val progressMb = String.format(java.util.Locale.US, "%.1f", upd.downloadedBytes / 1_048_576.0)
                        val totalMb = if (upd.totalBytes > 0L) String.format(java.util.Locale.US, "%.1f", upd.totalBytes / 1_048_576.0) else null
                        val hasApkReady = upd.downloadedApkPath != null && java.io.File(upd.downloadedApkPath).exists()

                        AlertDialog(
                            onDismissRequest = {
                                if (!upd.forceUpdate && !upd.downloading) viewModel.dismissUpdateDialog()
                            },
                            containerColor = AsamCardBg,
                            titleContentColor = AsamTextPrimary,
                            textContentColor = AsamTextSecondary,
                            title = {
                                Row(
                                    verticalAlignment = Alignment.CenterVertically,
                                    horizontalArrangement = Arrangement.spacedBy(10.dp),
                                ) {
                                    Icon(
                                        imageVector = Icons.Rounded.SystemUpdate,
                                        contentDescription = null,
                                        tint = if (upd.updateAvailable) AsamCyanFree else AsamPurpleBright,
                                    )
                                    Text(state.strings.updateTitle, fontWeight = FontWeight.Bold)
                                }
                            },
                            text = {
                                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                                    when {
                                        upd.checking -> {
                                            Row(
                                                verticalAlignment = Alignment.CenterVertically,
                                                horizontalArrangement = Arrangement.spacedBy(12.dp),
                                            ) {
                                                CircularProgressIndicator(
                                                    color = AsamCyanFree,
                                                    strokeWidth = 2.5.dp,
                                                    modifier = Modifier.size(22.dp),
                                                )
                                                Text(state.strings.updateChecking, color = AsamTextPrimary)
                                            }
                                        }
                                        upd.downloading -> {
                                            Text(
                                                text = state.strings.updateDownloading,
                                                style = MaterialTheme.typography.titleSmall.copy(fontWeight = FontWeight.Bold),
                                                color = AsamCyanFree,
                                            )
                                            if (upd.totalBytes > 0L) {
                                                LinearProgressIndicator(
                                                    progress = { upd.downloadFraction },
                                                    modifier = Modifier
                                                        .fillMaxWidth()
                                                        .height(8.dp)
                                                        .clip(RoundedCornerShape(50)),
                                                    color = AsamCyanFree,
                                                    trackColor = AsamPurpleDeep.copy(alpha = 0.65f),
                                                )
                                                Text(
                                                    text = "$progressMb / $totalMb MB  (${(upd.downloadFraction * 100).toInt()}%)",
                                                    style = MaterialTheme.typography.labelMedium.copy(
                                                        fontFamily = JetBrainsMonoFamily,
                                                        fontWeight = FontWeight.Bold,
                                                    ),
                                                    color = AsamTextPrimary,
                                                )
                                            } else {
                                                LinearProgressIndicator(
                                                    modifier = Modifier
                                                        .fillMaxWidth()
                                                        .height(8.dp)
                                                        .clip(RoundedCornerShape(50)),
                                                    color = AsamCyanFree,
                                                    trackColor = AsamPurpleDeep.copy(alpha = 0.65f),
                                                )
                                                Text(
                                                    text = "$progressMb MB",
                                                    style = MaterialTheme.typography.labelMedium.copy(fontFamily = JetBrainsMonoFamily),
                                                    color = AsamTextPrimary,
                                                )
                                            }
                                        }
                                        upd.updateAvailable && info != null -> {
                                            if (upd.forceUpdate) {
                                                Text(
                                                    text = state.strings.updateRequiredLabel,
                                                    style = MaterialTheme.typography.labelMedium.copy(fontWeight = FontWeight.Bold),
                                                    color = AsamError,
                                                )
                                            }
                                            Text(
                                                text = state.strings.updateAvailableTitle,
                                                style = MaterialTheme.typography.titleSmall.copy(fontWeight = FontWeight.Bold),
                                                color = AsamConnected,
                                            )
                                            Text(
                                                text = "v${BuildConfig.VERSION_NAME} (${BuildConfig.VERSION_CODE})  →  v${info.version} (${info.versionCode})",
                                                style = MaterialTheme.typography.labelMedium.copy(
                                                    fontFamily = JetBrainsMonoFamily,
                                                    fontWeight = FontWeight.Bold,
                                                ),
                                                color = AsamCyanFree,
                                            )
                                            if (info.sizeBytes > 0L) {
                                                val sizeMb = String.format(java.util.Locale.US, "%.1f MB", info.sizeBytes / 1_048_576.0)
                                                Text(
                                                    text = listOfNotNull(
                                                        info.buildDate.takeIf { it.isNotBlank() }?.let { PersianDate.formatDate(it) },
                                                        sizeMb,
                                                    ).joinToString("  •  "),
                                                    style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                                                    color = AsamTextSecondary,
                                                )
                                            } else if (info.buildDate.isNotBlank()) {
                                                Text(
                                                    text = PersianDate.formatDate(info.buildDate),
                                                    style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                                                    color = AsamTextSecondary,
                                                )
                                            }
                                            if (info.notes.isNotBlank()) {
                                                HorizontalDivider(color = AsamDivider)
                                                Text(
                                                    text = info.notes,
                                                    style = MaterialTheme.typography.bodySmall,
                                                    color = AsamTextPrimary,
                                                )
                                            }
                                            if (upd.needsInstallPermission) {
                                                Text(
                                                    text = state.strings.updatePermissionHint,
                                                    style = MaterialTheme.typography.bodySmall.copy(fontWeight = FontWeight.SemiBold),
                                                    color = AsamGold,
                                                )
                                            }
                                            if (upd.error != null) {
                                                Text(upd.error, style = MaterialTheme.typography.bodySmall, color = AsamError)
                                                TextButton(
                                                    onClick = { openExternalHttps(this@MainActivity, info.downloadUrl) },
                                                ) {
                                                    Text(state.strings.updateBrowserFallback, color = AsamPurpleBright)
                                                }
                                            }
                                        }
                                        upd.error != null -> {
                                            Text(upd.error, color = AsamError)
                                        }
                                        else -> {
                                            Text(state.strings.updateUpToDate, color = AsamConnected, fontWeight = FontWeight.SemiBold)
                                            Text(
                                                text = "${state.strings.settingsVersion}: v${BuildConfig.VERSION_NAME} (${BuildConfig.VERSION_CODE})",
                                                style = MaterialTheme.typography.labelMedium.copy(fontFamily = JetBrainsMonoFamily),
                                                color = AsamTextSecondary,
                                            )
                                        }
                                    }
                                }
                            },
                            dismissButton = {
                                when {
                                    upd.downloading -> {
                                        TextButton(onClick = { viewModel.cancelAppUpdateDownload() }) {
                                            Text(state.strings.cancel, color = AsamError)
                                        }
                                    }
                                    !upd.forceUpdate -> {
                                        TextButton(onClick = { viewModel.dismissUpdateDialog() }) {
                                            Text(state.strings.cancel, color = AsamTextSecondary)
                                        }
                                    }
                                }
                            },
                            confirmButton = {
                                when {
                                    upd.checking || upd.downloading -> Unit
                                    hasApkReady && upd.updateAvailable -> {
                                        TextButton(
                                            onClick = { viewModel.installDownloadedUpdate() },
                                            modifier = Modifier.testTag("update_install_button"),
                                        ) {
                                            Text(state.strings.updateInstallButton, color = AsamConnected, fontWeight = FontWeight.Bold)
                                        }
                                    }
                                    upd.updateAvailable && info != null -> {
                                        TextButton(
                                            onClick = { viewModel.startAppUpdateDownload() },
                                            modifier = Modifier.testTag("update_download_button"),
                                        ) {
                                            Text(state.strings.updateDownloadButton, color = AsamCyanFree, fontWeight = FontWeight.Bold)
                                        }
                                    }
                                    else -> {
                                        TextButton(
                                            onClick = { viewModel.checkForAppUpdate(openDialog = true) },
                                            modifier = Modifier.testTag("update_retry_button"),
                                        ) {
                                            Text(state.strings.retry, color = AsamPurpleBright, fontWeight = FontWeight.Bold)
                                        }
                                    }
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

@Composable
private fun DrawerMenuRow(
    title: String,
    subtitle: String,
    icon: ImageVector,
    accent: Color,
    selected: Boolean,
    onClick: () -> Unit,
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(16.dp))
            .background(if (selected) accent.copy(alpha = 0.16f) else AsamCardBg.copy(alpha = 0.72f))
            .border(
                width = 1.dp,
                color = if (selected) accent.copy(alpha = 0.55f) else AsamBorderSubtle.copy(alpha = 0.45f),
                shape = RoundedCornerShape(16.dp),
            )
            .clickable(onClick = onClick)
            .padding(horizontal = 12.dp, vertical = 11.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        Box(
            modifier = Modifier
                .size(38.dp)
                .clip(RoundedCornerShape(11.dp))
                .background(accent.copy(alpha = 0.16f))
                .border(0.8.dp, accent.copy(alpha = 0.35f), RoundedCornerShape(11.dp)),
            contentAlignment = Alignment.Center,
        ) {
            Icon(
                imageVector = icon,
                contentDescription = null,
                tint = accent,
                modifier = Modifier.size(20.dp),
            )
        }
        Column(modifier = Modifier.weight(1f)) {
            Text(
                text = title,
                style = MaterialTheme.typography.titleSmall.copy(
                    fontWeight = FontWeight.Bold,
                    fontSize = 14.5.sp,
                ),
                color = AsamTextPrimary,
                maxLines = 1,
            )
            Text(
                text = subtitle,
                style = MaterialTheme.typography.labelSmall.copy(fontSize = 11.sp),
                color = AsamTextSecondary,
                maxLines = 1,
            )
        }
        Icon(
            imageVector = Icons.AutoMirrored.Rounded.KeyboardArrowRight,
            contentDescription = null,
            tint = AsamTextSecondary.copy(alpha = 0.6f),
            modifier = Modifier.size(18.dp),
        )
    }
}

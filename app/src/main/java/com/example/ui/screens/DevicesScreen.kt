package com.example.ui.screens

import android.os.Build
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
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
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.DeleteOutline
import androidx.compose.material.icons.rounded.Devices
import androidx.compose.material.icons.rounded.Edit
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.Logout
import androidx.compose.material.icons.rounded.PhoneAndroid
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.example.data.AsamPingApiClient
import com.example.data.PersianDate
import com.example.ui.MainUiState
import com.example.ui.components.AmbientEnergyWaves
import com.example.ui.components.GlassCard
import com.example.ui.components.ScreenBackground
import com.example.ui.components.TopBarHeader
import com.example.ui.theme.AsamBorderSubtle
import com.example.ui.theme.AsamCardBg
import com.example.ui.theme.AsamConnected
import com.example.ui.theme.AsamDivider
import com.example.ui.theme.AsamError
import com.example.ui.theme.AsamPurpleBright
import com.example.ui.theme.AsamPurpleDeep
import com.example.ui.theme.AsamTextPrimary
import com.example.ui.theme.AsamTextSecondary
import com.example.ui.theme.JetBrainsMonoFamily

@Composable
fun DevicesScreen(
    state: MainUiState,
    onBack: () -> Unit,
    onRefreshDevices: () -> Unit,
    onRenameCurrentDevice: (String) -> Unit,
    onRevokeRemoteDevice: (String) -> Unit,
    onRevokeClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val strings = state.strings
    val deviceName = AsamPingApiClient.buildDeviceName()
    var showRenameDialog by remember { mutableStateOf(false) }
    var renameDraft by remember { mutableStateOf(deviceName) }

    LaunchedEffect(state.isAuthenticated) {
        if (state.isAuthenticated) {
            onRefreshDevices()
        }
    }

    BackHandler { onBack() }

    ScreenBackground {
        AmbientEnergyWaves()

        Column(
            modifier = modifier
                .fillMaxSize()
                .widthIn(max = 560.dp)
                .align(Alignment.TopCenter),
        ) {
            TopBarHeader(
                title = strings.devicesTitle,
                onBack = onBack,
                trailing = {
                    if (state.isAuthenticated) {
                        IconButton(
                            onClick = onRefreshDevices,
                            enabled = !state.isLoadingDevices,
                            modifier = Modifier.testTag("devices_refresh_button"),
                        ) {
                            if (state.isLoadingDevices) {
                                CircularProgressIndicator(
                                    color = AsamPurpleBright,
                                    strokeWidth = 2.dp,
                                    modifier = Modifier.size(20.dp),
                                )
                            } else {
                                Icon(
                                    imageVector = Icons.Rounded.Refresh,
                                    contentDescription = "Refresh",
                                    tint = AsamTextPrimary,
                                )
                            }
                        }
                    } else {
                        Spacer(modifier = Modifier.width(48.dp))
                    }
                },
            )

            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 18.dp, vertical = 10.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                // Current device card (real Build.MANUFACTURER + Build.MODEL)
                val currentRemote = state.devices.firstOrNull { it.isCurrent }
                GlassCard(
                    modifier = Modifier.fillMaxWidth(),
                    borderColor = AsamConnected.copy(alpha = 0.5f),
                    cornerRadius = 20.dp,
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(18.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Box(
                            modifier = Modifier
                                .size(50.dp)
                                .clip(RoundedCornerShape(14.dp))
                                .background(AsamPurpleDeep.copy(alpha = 0.8f)),
                            contentAlignment = Alignment.Center,
                        ) {
                            Icon(
                                imageVector = Icons.Rounded.PhoneAndroid,
                                contentDescription = null,
                                tint = AsamConnected,
                                modifier = Modifier.size(28.dp),
                            )
                        }
                        Spacer(modifier = Modifier.width(14.dp))
                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                text = strings.currentDevice,
                                style = MaterialTheme.typography.labelMedium.copy(fontWeight = FontWeight.Bold),
                                color = AsamConnected,
                            )
                            Spacer(modifier = Modifier.height(2.dp))
                            Text(
                                text = currentRemote?.name ?: deviceName,
                                style = MaterialTheme.typography.titleMedium.copy(fontWeight = FontWeight.Bold),
                                color = AsamTextPrimary,
                            )
                            Text(
                                text = "Android ${Build.VERSION.RELEASE} (API ${Build.VERSION.SDK_INT})",
                                style = MaterialTheme.typography.bodySmall.copy(fontFamily = JetBrainsMonoFamily),
                                color = AsamTextSecondary,
                            )
                        }
                        if (state.isAuthenticated && state.canRenameDevice) {
                            IconButton(
                                onClick = {
                                    renameDraft = currentRemote?.name ?: deviceName
                                    showRenameDialog = true
                                },
                                modifier = Modifier.testTag("devices_rename_button"),
                            ) {
                                Icon(
                                    imageVector = Icons.Rounded.Edit,
                                    contentDescription = "Rename device",
                                    tint = AsamPurpleBright,
                                    modifier = Modifier.size(20.dp),
                                )
                            }
                        }
                    }
                }

                // Real authorized devices returned from mobile_api.php?action=devices
                GlassCard(
                    modifier = Modifier.fillMaxWidth(),
                    borderColor = AsamBorderSubtle,
                    cornerRadius = 20.dp,
                ) {
                    Column(
                        modifier = Modifier.padding(18.dp),
                        verticalArrangement = Arrangement.spacedBy(10.dp),
                    ) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.SpaceBetween,
                        ) {
                            Row(
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(8.dp),
                            ) {
                                Icon(
                                    imageVector = Icons.Rounded.Devices,
                                    contentDescription = null,
                                    tint = AsamPurpleBright,
                                    modifier = Modifier.size(22.dp),
                                )
                                Text(
                                    text = strings.otherDevicesTitle,
                                    style = MaterialTheme.typography.titleMedium.copy(fontWeight = FontWeight.Bold),
                                    color = AsamTextPrimary,
                                )
                            }
                            if (state.isAuthenticated) {
                                Text(
                                    text = if (state.deviceCapacity > 0) "${state.devices.size}/${state.deviceCapacity}" else "${state.devices.size}",
                                    style = MaterialTheme.typography.labelMedium.copy(fontFamily = JetBrainsMonoFamily),
                                    color = AsamPurpleBright,
                                )
                            }
                        }

                        if (!state.isAuthenticated || state.devices.isEmpty()) {
                            Row(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .clip(RoundedCornerShape(14.dp))
                                    .background(AsamPurpleDeep.copy(alpha = 0.35f))
                                    .padding(14.dp),
                                horizontalArrangement = Arrangement.spacedBy(10.dp),
                            ) {
                                Icon(
                                    imageVector = Icons.Rounded.Info,
                                    contentDescription = null,
                                    tint = AsamTextSecondary,
                                    modifier = Modifier.size(20.dp),
                                )
                                Text(
                                    text = if (!state.isAuthenticated) strings.activateFirstDesc
                                    else if (strings.isRtl) "دستگاه دیگری روی این اشتراک ثبت نشده است."
                                    else "No additional devices registered on this subscription.",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = AsamTextSecondary,
                                )
                            }
                        } else {
                            if (state.canRemoveDevices) {
                                Text(
                                    text = if (strings.isRtl) "با حذف هر دستگاه، ظرفیت برای ورود گوشی جدید آزاد می‌شود."
                                    else "Removing a device frees its slot for a new phone.",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = AsamTextSecondary,
                                )
                            }
                            state.devices.forEachIndexed { idx, dev ->
                                if (idx > 0) HorizontalDivider(color = AsamDivider)
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .padding(vertical = 6.dp),
                                    verticalAlignment = Alignment.CenterVertically,
                                ) {
                                    Column(modifier = Modifier.weight(1f)) {
                                        Row(
                                            verticalAlignment = Alignment.CenterVertically,
                                            horizontalArrangement = Arrangement.spacedBy(6.dp),
                                        ) {
                                            Text(
                                                text = dev.name,
                                                style = MaterialTheme.typography.bodyMedium.copy(fontWeight = FontWeight.SemiBold),
                                                color = AsamTextPrimary,
                                            )
                                            if (dev.isCurrent) {
                                                Text(
                                                    text = if (strings.isRtl) "(فعلی)" else "(current)",
                                                    style = MaterialTheme.typography.labelSmall,
                                                    color = AsamConnected,
                                                )
                                            }
                                        }
                                        val lastSeenFormatted = dev.lastSeen?.takeIf { it.isNotBlank() }?.let {
                                            val jalali = PersianDate.formatDateTime(it)
                                            if (strings.isRtl) "آخرین فعالیت: $jalali" else "Last active: $jalali"
                                        }
                                        Text(
                                            text = listOfNotNull(dev.platform, lastSeenFormatted).joinToString(" • "),
                                            style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                                            color = AsamTextSecondary,
                                        )
                                    }
                                    if (!dev.isCurrent && state.canRemoveDevices) {
                                        IconButton(onClick = { onRevokeRemoteDevice(dev.id) }) {
                                            Icon(
                                                imageVector = Icons.Rounded.DeleteOutline,
                                                contentDescription = "Remove device",
                                                tint = AsamError,
                                                modifier = Modifier.size(20.dp),
                                            )
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                if (state.isAuthenticated) {
                    OutlinedButton(
                        onClick = onRevokeClick,
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(52.dp)
                            .testTag("devices_revoke_button"),
                        shape = RoundedCornerShape(16.dp),
                        border = BorderStroke(1.dp, AsamError.copy(alpha = 0.7f)),
                        colors = ButtonDefaults.outlinedButtonColors(contentColor = AsamError),
                    ) {
                        Icon(
                            imageVector = Icons.Rounded.Logout,
                            contentDescription = null,
                            modifier = Modifier.size(20.dp),
                        )
                        Spacer(modifier = Modifier.width(8.dp))
                        Text(
                            text = strings.revokeSessionButton,
                            style = MaterialTheme.typography.titleSmall.copy(fontWeight = FontWeight.Bold),
                        )
                    }
                }
            }
        }
    }

    if (showRenameDialog) {
        AlertDialog(
            onDismissRequest = { showRenameDialog = false },
            containerColor = AsamCardBg,
            titleContentColor = AsamTextPrimary,
            title = { Text(if (strings.isRtl) "تغییر نام دستگاه فعلی" else "Rename Current Device", fontWeight = FontWeight.Bold) },
            text = {
                OutlinedTextField(
                    value = renameDraft,
                    onValueChange = { renameDraft = it.take(80) },
                    singleLine = true,
                    label = { Text(if (strings.isRtl) "نام جدید" else "New name") },
                )
            },
            dismissButton = {
                TextButton(onClick = { showRenameDialog = false }) {
                    Text(strings.cancel, color = AsamTextSecondary)
                }
            },
            confirmButton = {
                TextButton(
                    onClick = {
                        onRenameCurrentDevice(renameDraft)
                        showRenameDialog = false
                    },
                ) {
                    Text(strings.ok, color = AsamPurpleBright, fontWeight = FontWeight.Bold)
                }
            },
        )
    }
}

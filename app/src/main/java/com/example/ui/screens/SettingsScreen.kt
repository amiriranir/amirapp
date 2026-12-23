package com.example.ui.screens

import androidx.activity.compose.BackHandler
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
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.rounded.AutoAwesome
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.Language
import androidx.compose.material.icons.rounded.Logout
import androidx.compose.material.icons.rounded.OpenInBrowser
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.Speed
import androidx.compose.material.icons.rounded.SwapHoriz
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.example.BuildConfig
import com.example.data.AppLanguage
import com.example.ui.MainUiState
import com.example.ui.components.AmbientEnergyWaves
import com.example.ui.components.GlassCard
import com.example.ui.components.ScreenBackground
import com.example.ui.components.TopBarHeader
import com.example.ui.theme.AsamBorderSubtle
import com.example.ui.theme.AsamCyanFree
import com.example.ui.theme.AsamDivider
import com.example.ui.theme.AsamError
import com.example.ui.theme.AsamPurpleBright
import com.example.ui.theme.AsamPurpleDeep
import com.example.ui.theme.AsamPurpleNeon
import com.example.ui.theme.AsamTextPrimary
import com.example.ui.theme.AsamTextSecondary
import com.example.ui.theme.JetBrainsMonoFamily

@Composable
fun SettingsScreen(
    state: MainUiState,
    onBack: () -> Unit,
    onAutoSelectToggle: (Boolean) -> Unit,
    onLanguageChange: (AppLanguage) -> Unit,
    onOpenDiagnostics: () -> Unit,
    onRefreshSub: () -> Unit,
    onOpenWebsite: () -> Unit,
    onChangeSubscription: () -> Unit,
    onAboutClick: () -> Unit,
    onRevokeClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val strings = state.strings
    BackHandler { onBack() }

    ScreenBackground {
        AmbientEnergyWaves()

        Column(
            modifier = modifier
                .fillMaxSize()
                .widthIn(max = 560.dp)
                .align(Alignment.TopCenter),
        ) {
            TopBarHeader(title = strings.settingsTitle, onBack = onBack)

            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 18.dp, vertical = 10.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                // Highlighted Diagnostics / Speed Test card
                GlassCard(
                    modifier = Modifier
                        .fillMaxWidth()
                        .testTag("settings_diagnostics_card"),
                    borderColor = AsamCyanFree.copy(alpha = 0.65f),
                    backgroundColor = AsamCyanFree.copy(alpha = 0.10f),
                    cornerRadius = 20.dp,
                    onClick = onOpenDiagnostics,
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(16.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Box(
                            modifier = Modifier
                                .size(44.dp)
                                .clip(RoundedCornerShape(14.dp))
                                .background(AsamCyanFree.copy(alpha = 0.2f)),
                            contentAlignment = Alignment.Center,
                        ) {
                            Icon(
                                imageVector = Icons.Rounded.Speed,
                                contentDescription = null,
                                tint = AsamCyanFree,
                                modifier = Modifier.size(24.dp),
                            )
                        }
                        Spacer(modifier = Modifier.width(12.dp))
                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                text = strings.settingsDiagnostics,
                                style = MaterialTheme.typography.titleSmall.copy(fontWeight = FontWeight.Bold),
                                color = AsamTextPrimary,
                            )
                            Text(
                                text = strings.settingsDiagnosticsDesc,
                                style = MaterialTheme.typography.bodySmall,
                                color = AsamTextSecondary,
                            )
                        }
                        Icon(
                            imageVector = Icons.AutoMirrored.Rounded.KeyboardArrowRight,
                            contentDescription = null,
                            tint = AsamCyanFree,
                        )
                    }
                }

                // Connection & Language settings
                GlassCard(
                    modifier = Modifier.fillMaxWidth(),
                    borderColor = AsamBorderSubtle,
                    cornerRadius = 20.dp,
                ) {
                    Column(modifier = Modifier.padding(horizontal = 16.dp, vertical = 6.dp)) {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(vertical = 10.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Icon(
                                imageVector = Icons.Rounded.AutoAwesome,
                                contentDescription = null,
                                tint = AsamPurpleBright,
                                modifier = Modifier.size(22.dp),
                            )
                            Spacer(modifier = Modifier.width(12.dp))
                            Column(modifier = Modifier.weight(1f)) {
                                Text(
                                    text = if (state.autoSelectServer) strings.settingsAutoSelect else strings.settingsManualSelect,
                                    style = MaterialTheme.typography.bodyLarge,
                                    color = AsamTextPrimary,
                                )
                            }
                            Switch(
                                checked = state.autoSelectServer,
                                onCheckedChange = onAutoSelectToggle,
                                modifier = Modifier.testTag("settings_auto_server_switch"),
                                colors = SwitchDefaults.colors(
                                    checkedThumbColor = AsamTextPrimary,
                                    checkedTrackColor = AsamPurpleNeon,
                                    uncheckedTrackColor = AsamPurpleDeep.copy(alpha = 0.6f),
                                ),
                            )
                        }

                        HorizontalDivider(color = AsamDivider)

                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(vertical = 12.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.SpaceBetween,
                        ) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Icon(
                                    imageVector = Icons.Rounded.Language,
                                    contentDescription = null,
                                    tint = AsamPurpleBright,
                                    modifier = Modifier.size(22.dp),
                                )
                                Spacer(modifier = Modifier.width(12.dp))
                                Text(
                                    text = strings.settingsLanguage,
                                    style = MaterialTheme.typography.bodyLarge,
                                    color = AsamTextPrimary,
                                )
                            }

                            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                LangChip(
                                    label = "فارسی",
                                    selected = state.language == AppLanguage.FA,
                                    onClick = { onLanguageChange(AppLanguage.FA) },
                                    testTag = "lang_fa",
                                )
                                LangChip(
                                    label = "EN",
                                    selected = state.language == AppLanguage.EN,
                                    onClick = { onLanguageChange(AppLanguage.EN) },
                                    testTag = "lang_en",
                                )
                            }
                        }
                    }
                }

                // Actions list
                GlassCard(
                    modifier = Modifier.fillMaxWidth(),
                    borderColor = AsamBorderSubtle,
                    cornerRadius = 20.dp,
                ) {
                    Column(modifier = Modifier.padding(vertical = 4.dp)) {
                        if (state.isAuthenticated) {
                            SettingsActionRow(
                                icon = Icons.Rounded.Refresh,
                                title = strings.settingsRefreshSub,
                                onClick = onRefreshSub,
                                testTag = "settings_refresh_sub",
                            )
                            HorizontalDivider(color = AsamDivider, modifier = Modifier.padding(horizontal = 16.dp))
                        }
                        SettingsActionRow(
                            icon = Icons.Rounded.SwapHoriz,
                            title = strings.settingsChangeSub,
                            onClick = onChangeSubscription,
                            testTag = "settings_change_sub",
                        )
                        HorizontalDivider(color = AsamDivider, modifier = Modifier.padding(horizontal = 16.dp))
                        SettingsActionRow(
                            icon = Icons.Rounded.OpenInBrowser,
                            title = strings.settingsWebsite,
                            onClick = onOpenWebsite,
                            testTag = "settings_website",
                        )
                        HorizontalDivider(color = AsamDivider, modifier = Modifier.padding(horizontal = 16.dp))
                        SettingsActionRow(
                            icon = Icons.Rounded.Info,
                            title = strings.settingsAbout,
                            trailingText = "v${BuildConfig.VERSION_NAME} (${BuildConfig.VERSION_CODE})",
                            onClick = onAboutClick,
                            testTag = "settings_about",
                        )
                        if (state.isAuthenticated) {
                            HorizontalDivider(color = AsamDivider, modifier = Modifier.padding(horizontal = 16.dp))
                            SettingsActionRow(
                                icon = Icons.Rounded.Logout,
                                title = strings.settingsRevoke,
                                iconTint = AsamError,
                                textColor = AsamError,
                                onClick = onRevokeClick,
                                testTag = "settings_revoke",
                            )
                        }
                    }
                }

                Spacer(modifier = Modifier.height(12.dp))
            }
        }
    }
}

@Composable
private fun LangChip(
    label: String,
    selected: Boolean,
    onClick: () -> Unit,
    testTag: String,
) {
    Box(
        modifier = Modifier
            .clip(RoundedCornerShape(10.dp))
            .background(if (selected) AsamPurpleNeon else AsamPurpleDeep.copy(alpha = 0.5f))
            .border(
                width = 1.dp,
                color = if (selected) Color.White.copy(alpha = 0.35f) else AsamBorderSubtle,
                shape = RoundedCornerShape(10.dp),
            )
            .testTag(testTag)
            .clickable(onClick = onClick)
            .padding(horizontal = 12.dp, vertical = 7.dp),
    ) {
        Text(
            text = label,
            style = MaterialTheme.typography.labelMedium.copy(fontWeight = FontWeight.Bold),
            color = AsamTextPrimary,
        )
    }
}

@Composable
private fun SettingsActionRow(
    icon: ImageVector,
    title: String,
    trailingText: String? = null,
    iconTint: Color = AsamPurpleBright,
    textColor: Color = AsamTextPrimary,
    onClick: () -> Unit,
    testTag: String,
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .testTag(testTag)
            .clickable(onClick = onClick)
            .padding(horizontal = 16.dp, vertical = 14.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(
            imageVector = icon,
            contentDescription = null,
            tint = iconTint,
            modifier = Modifier.size(22.dp),
        )
        Spacer(modifier = Modifier.width(12.dp))
        Text(
            text = title,
            style = MaterialTheme.typography.bodyLarge,
            color = textColor,
            modifier = Modifier.weight(1f),
        )
        if (trailingText != null) {
            Text(
                text = trailingText,
                style = MaterialTheme.typography.labelMedium.copy(fontFamily = JetBrainsMonoFamily),
                color = AsamTextSecondary,
            )
        } else {
            Icon(
                imageVector = Icons.AutoMirrored.Rounded.KeyboardArrowRight,
                contentDescription = null,
                tint = AsamTextSecondary,
            )
        }
    }
}

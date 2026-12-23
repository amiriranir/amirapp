package com.example.ui.screens

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.background
import androidx.compose.foundation.border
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
import androidx.compose.material.icons.rounded.Badge
import androidx.compose.material.icons.rounded.CalendarMonth
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.DataUsage
import androidx.compose.material.icons.rounded.Devices
import androidx.compose.material.icons.rounded.Group
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.Schedule
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.example.data.Formatters
import com.example.ui.MainUiState
import com.example.ui.components.AmbientEnergyWaves
import com.example.ui.components.CrownBadge
import com.example.ui.components.GlassCard
import com.example.ui.components.GlowingGradientButton
import com.example.ui.components.ScreenBackground
import com.example.ui.components.TopBarHeader
import com.example.ui.theme.AsamConnected
import com.example.ui.theme.AsamCyanFree
import com.example.ui.theme.AsamDivider
import com.example.ui.theme.AsamError
import com.example.ui.theme.AsamGold
import com.example.ui.theme.AsamPurpleBright
import com.example.ui.theme.AsamPurpleDeep
import com.example.ui.theme.AsamPurpleNeon
import com.example.ui.theme.AsamPurplePrimary
import com.example.ui.theme.AsamTextPrimary
import com.example.ui.theme.AsamTextSecondary
import com.example.ui.theme.AsamVioletSecondary
import com.example.ui.theme.JetBrainsMonoFamily

@Composable
fun SubscriptionScreen(
    state: MainUiState,
    onBack: () -> Unit,
    onRefresh: () -> Unit,
    onRenew: () -> Unit,
    onActivateClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val strings = state.strings
    val sub = state.subscription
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
                title = strings.subscriptionTitle,
                onBack = onBack,
                trailing = {
                    if (state.isAuthenticated) {
                        IconButton(
                            onClick = onRefresh,
                            enabled = !state.isSyncingSubscription,
                            modifier = Modifier.testTag("subscription_refresh_button"),
                        ) {
                            if (state.isSyncingSubscription) {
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
                    .padding(horizontal = 18.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Spacer(modifier = Modifier.height(10.dp))

                if (sub == null) {
                    GlassCard(
                        borderColor = AsamPurpleNeon.copy(alpha = 0.45f),
                        cornerRadius = 22.dp,
                    ) {
                        Column(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(26.dp),
                            horizontalAlignment = Alignment.CenterHorizontally,
                        ) {
                            CrownBadge(size = 64.dp)
                            Spacer(modifier = Modifier.height(12.dp))
                            Text(
                                text = strings.activateFirstTitle,
                                style = MaterialTheme.typography.titleLarge.copy(fontWeight = FontWeight.Bold),
                                color = AsamTextPrimary,
                                textAlign = TextAlign.Center,
                            )
                            Spacer(modifier = Modifier.height(8.dp))
                            Text(
                                text = strings.activateFirstDesc,
                                style = MaterialTheme.typography.bodyMedium,
                                color = AsamTextSecondary,
                                textAlign = TextAlign.Center,
                            )
                            Spacer(modifier = Modifier.height(22.dp))
                            GlowingGradientButton(
                                text = strings.activationButton,
                                onClick = onActivateClick,
                                testTag = "subscription_activate_button",
                            )
                        }
                    }
                } else {
                    // Luxurious top membership card matching reference screen #5
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .shadow(
                                elevation = 20.dp,
                                shape = RoundedCornerShape(22.dp),
                                ambientColor = AsamPurpleNeon.copy(alpha = 0.55f),
                                spotColor = AsamPurpleNeon.copy(alpha = 0.6f),
                            )
                            .clip(RoundedCornerShape(22.dp))
                            .background(
                                Brush.linearGradient(
                                    colors = listOf(AsamPurpleDeep, AsamVioletSecondary, AsamPurpleNeon.copy(alpha = 0.72f)),
                                ),
                            )
                            .border(
                                width = 1.2.dp,
                                brush = Brush.linearGradient(
                                    colors = listOf(AsamGold.copy(alpha = 0.7f), Color.White.copy(alpha = 0.25f), AsamPurpleBright),
                                ),
                                shape = RoundedCornerShape(22.dp),
                            )
                            .padding(vertical = 22.dp, horizontal = 20.dp),
                        contentAlignment = Alignment.Center,
                    ) {
                        Column(horizontalAlignment = Alignment.CenterHorizontally) {
                            CrownBadge(size = 56.dp)
                            Spacer(modifier = Modifier.height(6.dp))
                            Text(
                                text = strings.premiumTitle,
                                style = MaterialTheme.typography.headlineMedium,
                                color = AsamTextPrimary,
                            )
                            Spacer(modifier = Modifier.height(8.dp))
                            val pillColor = if (sub.active) AsamConnected else AsamError
                            Box(
                                modifier = Modifier
                                    .clip(RoundedCornerShape(50))
                                    .background(pillColor.copy(alpha = 0.18f))
                                    .border(1.dp, pillColor.copy(alpha = 0.7f), RoundedCornerShape(50))
                                    .padding(horizontal = 18.dp, vertical = 5.dp),
                            ) {
                                Text(
                                    text = if (sub.active) strings.statusActive else strings.statusInactive,
                                    style = MaterialTheme.typography.labelMedium.copy(fontWeight = FontWeight.Bold),
                                    color = pillColor,
                                )
                            }
                        }
                    }

                    Spacer(modifier = Modifier.height(16.dp))

                    // Detail table card (displays ONLY real backend fields; optional fields shown only if provided)
                    GlassCard(
                        modifier = Modifier.fillMaxWidth(),
                        borderColor = AsamPurplePrimary.copy(alpha = 0.4f),
                        cornerRadius = 20.dp,
                    ) {
                        Column(modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
                            sub.accountName?.let {
                                DetailRow(icon = Icons.Rounded.Person, label = strings.fieldName, value = it)
                                HorizontalDivider(color = AsamDivider)
                            }
                            DetailRow(
                                icon = Icons.Rounded.Badge,
                                label = strings.fieldId,
                                value = sub.id.ifBlank { strings.unavailable },
                                monospace = true,
                            )
                            HorizontalDivider(color = AsamDivider)
                            DetailRow(
                                icon = Icons.Rounded.CheckCircle,
                                label = strings.fieldStatus,
                                value = if (sub.active) strings.statusActive else strings.statusInactive,
                                valueColor = if (sub.active) AsamConnected else AsamError,
                            )
                            sub.startDate?.let {
                                HorizontalDivider(color = AsamDivider)
                                DetailRow(icon = Icons.Rounded.CalendarMonth, label = strings.fieldStartDate, value = it, monospace = true)
                            }
                            sub.endDate?.let {
                                HorizontalDivider(color = AsamDivider)
                                DetailRow(icon = Icons.Rounded.CalendarMonth, label = strings.fieldEndDate, value = it, monospace = true)
                            }
                            HorizontalDivider(color = AsamDivider)
                            DetailRow(
                                icon = Icons.Rounded.Schedule,
                                label = strings.fieldRemainingTime,
                                value = if (sub.isUnlimitedDuration) strings.unlimited else "${sub.days} ${strings.dayUnit}",
                            )
                            HorizontalDivider(color = AsamDivider)
                            DetailRow(
                                icon = Icons.Rounded.DataUsage,
                                label = strings.fieldTotalTraffic,
                                value = if (sub.isUnlimitedTraffic) strings.unlimited else Formatters.formatBytes(sub.limitBytes, strings.isRtl),
                                monospace = !sub.isUnlimitedTraffic,
                            )
                            HorizontalDivider(color = AsamDivider)
                            DetailRow(
                                icon = Icons.Rounded.DataUsage,
                                label = strings.fieldUsedTraffic,
                                value = Formatters.formatBytes(sub.usedBytes, strings.isRtl),
                                monospace = true,
                            )
                            HorizontalDivider(color = AsamDivider)
                            DetailRow(
                                icon = Icons.Rounded.DataUsage,
                                label = strings.fieldRemainingTraffic,
                                value = if (sub.isUnlimitedTraffic) strings.unlimited else Formatters.formatBytes(sub.remainingBytes, strings.isRtl),
                                monospace = !sub.isUnlimitedTraffic,
                                valueColor = AsamCyanFree,
                            )
                            sub.allowedUsers?.let {
                                HorizontalDivider(color = AsamDivider)
                                DetailRow(icon = Icons.Rounded.Group, label = strings.fieldAllowedUsers, value = it.toString(), monospace = true)
                            }
                            sub.activeDevices?.let {
                                HorizontalDivider(color = AsamDivider)
                                DetailRow(icon = Icons.Rounded.Devices, label = strings.fieldActiveDevices, value = it.toString(), monospace = true)
                            }

                            if (!sub.isUnlimitedTraffic) {
                                Spacer(modifier = Modifier.height(10.dp))
                                LinearProgressIndicator(
                                    progress = { sub.usageFraction },
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .height(8.dp)
                                        .clip(RoundedCornerShape(50)),
                                    color = if (sub.usageFraction > 0.85f) AsamError else AsamPurpleBright,
                                    trackColor = AsamPurpleDeep.copy(alpha = 0.55f),
                                )
                                Text(
                                    text = "${(sub.usageFraction * 100).toInt()}%",
                                    style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                                    color = AsamTextSecondary,
                                    modifier = Modifier
                                        .align(Alignment.End)
                                        .padding(top = 4.dp, bottom = 6.dp),
                                )
                            }
                        }
                    }

                    Spacer(modifier = Modifier.height(20.dp))

                    GlowingGradientButton(
                        text = strings.renewButton,
                        onClick = onRenew,
                        testTag = "subscription_renew_button",
                    )
                }

                Spacer(modifier = Modifier.height(24.dp))
            }
        }
    }
}

@Composable
private fun DetailRow(
    icon: ImageVector,
    label: String,
    value: String,
    valueColor: Color = AsamTextPrimary,
    monospace: Boolean = false,
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(vertical = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.SpaceBetween,
    ) {
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Icon(
                imageVector = icon,
                contentDescription = null,
                tint = AsamPurpleBright,
                modifier = Modifier.size(20.dp),
            )
            Text(
                text = label,
                style = MaterialTheme.typography.bodyMedium,
                color = AsamTextSecondary,
            )
        }
        Text(
            text = value,
            style = MaterialTheme.typography.bodyMedium.copy(
                fontWeight = FontWeight.SemiBold,
                fontFamily = if (monospace) JetBrainsMonoFamily else MaterialTheme.typography.bodyMedium.fontFamily,
            ),
            color = valueColor,
        )
    }
}

package com.example.ui.screens

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.AutoAwesome
import androidx.compose.material.icons.rounded.CloudOff
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.Wifi
import androidx.compose.material.icons.rounded.WorkspacePremium
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.example.data.Formatters
import com.example.data.ServerTab
import com.example.data.VpnServerItem
import com.example.ui.MainUiState
import com.example.ui.components.AmbientEnergyWaves
import com.example.ui.components.CountryFlagBadge
import com.example.ui.components.GlassCard
import com.example.ui.components.ScreenBackground
import com.example.ui.components.SignalBars
import com.example.ui.components.TopBarHeader
import com.example.ui.theme.AsamBorderSubtle
import com.example.ui.theme.AsamCardBg
import com.example.ui.theme.AsamCyanFree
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
fun ServersScreen(
    state: MainUiState,
    onBack: () -> Unit,
    onTabChange: (ServerTab) -> Unit,
    onRefresh: () -> Unit,
    onAutoSelectToggle: (Boolean) -> Unit,
    onSelectServer: (String) -> Unit,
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
            TopBarHeader(
                title = strings.serversTitle,
                onBack = onBack,
                trailing = {
                    IconButton(
                        onClick = onRefresh,
                        enabled = !state.isLoadingServers,
                        modifier = Modifier.testTag("servers_refresh_button"),
                    ) {
                        if (state.isLoadingServers) {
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
                                modifier = Modifier.size(24.dp),
                            )
                        }
                    }
                },
            )

            if (state.isAuthenticated) {
                // Activated users see ONLY Premium — never show Free servers tab
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 16.dp, vertical = 8.dp)
                        .clip(RoundedCornerShape(16.dp))
                        .background(
                            Brush.horizontalGradient(
                                listOf(AsamVioletSecondary.copy(alpha = 0.7f), AsamPurpleNeon.copy(alpha = 0.55f)),
                            ),
                        )
                        .border(1.dp, AsamPurpleBright.copy(alpha = 0.55f), RoundedCornerShape(16.dp))
                        .padding(horizontal = 16.dp, vertical = 12.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.SpaceBetween,
                ) {
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        Icon(
                            imageVector = Icons.Rounded.WorkspacePremium,
                            contentDescription = null,
                            tint = AsamGold,
                            modifier = Modifier.size(20.dp),
                        )
                        Text(
                            text = strings.premiumServersTab,
                            style = MaterialTheme.typography.titleSmall.copy(fontWeight = FontWeight.Bold),
                            color = AsamTextPrimary,
                        )
                    }
                    if (state.servers.isNotEmpty()) {
                        Box(
                            modifier = Modifier
                                .clip(RoundedCornerShape(50))
                                .background(AsamPurpleDeep.copy(alpha = 0.8f))
                                .padding(horizontal = 10.dp, vertical = 3.dp),
                        ) {
                            Text(
                                text = "${state.servers.size}",
                                style = MaterialTheme.typography.labelSmall.copy(
                                    fontFamily = JetBrainsMonoFamily,
                                    fontWeight = FontWeight.Bold,
                                ),
                                color = AsamGold,
                            )
                        }
                    }
                }
            } else {
                // Segmented Premium / Free Tabs (shown only before activation)
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 16.dp, vertical = 8.dp)
                        .clip(RoundedCornerShape(16.dp))
                        .background(AsamCardBg.copy(alpha = 0.85f))
                        .border(1.dp, AsamBorderSubtle, RoundedCornerShape(16.dp))
                        .padding(4.dp),
                    horizontalArrangement = Arrangement.spacedBy(4.dp),
                ) {
                    ServerSegmentTab(
                        label = strings.premiumServersTab,
                        icon = Icons.Rounded.WorkspacePremium,
                        selected = state.selectedServerTab == ServerTab.PREMIUM,
                        activeGradient = listOf(AsamVioletSecondary, AsamPurpleNeon),
                        iconTint = if (state.selectedServerTab == ServerTab.PREMIUM) AsamGold else AsamTextSecondary,
                        onClick = { onTabChange(ServerTab.PREMIUM) },
                        modifier = Modifier.weight(1f),
                        testTag = "servers_tab_premium",
                    )
                    ServerSegmentTab(
                        label = strings.freeServersTab,
                        icon = Icons.Rounded.Wifi,
                        selected = state.selectedServerTab == ServerTab.FREE,
                        activeGradient = listOf(AsamCyanFree.copy(alpha = 0.65f), AsamVioletSecondary),
                        iconTint = if (state.selectedServerTab == ServerTab.FREE) AsamCyanFree else AsamTextSecondary,
                        onClick = { onTabChange(ServerTab.FREE) },
                        modifier = Modifier.weight(1f),
                        testTag = "servers_tab_free",
                    )
                }
            }

            if (!state.isAuthenticated && state.selectedServerTab == ServerTab.FREE) {
                // Honest empty state — no free endpoint in existing backend API
                Box(
                    modifier = Modifier
                        .fillMaxSize()
                        .padding(horizontal = 24.dp),
                    contentAlignment = Alignment.Center,
                ) {
                    GlassCard(
                        borderColor = AsamCyanFree.copy(alpha = 0.35f),
                        cornerRadius = 22.dp,
                    ) {
                        Column(
                            modifier = Modifier.padding(26.dp),
                            horizontalAlignment = Alignment.CenterHorizontally,
                        ) {
                            Icon(
                                imageVector = Icons.Rounded.Wifi,
                                contentDescription = null,
                                tint = AsamCyanFree,
                                modifier = Modifier.size(44.dp),
                            )
                            Spacer(modifier = Modifier.height(12.dp))
                            Text(
                                text = strings.serversFreeEmpty,
                                style = MaterialTheme.typography.bodyLarge,
                                color = AsamTextPrimary,
                                textAlign = TextAlign.Center,
                            )
                            Spacer(modifier = Modifier.height(8.dp))
                            Text(
                                text = strings.freeUnavailableMsg,
                                style = MaterialTheme.typography.bodySmall,
                                color = AsamTextSecondary,
                                textAlign = TextAlign.Center,
                            )
                        }
                    }
                }
            } else {
                LazyColumn(
                    modifier = Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(horizontal = 16.dp, vertical = 8.dp),
                    verticalArrangement = Arrangement.spacedBy(10.dp),
                ) {
                    // Auto Best Server card
                    item {
                        GlassCard(
                            borderColor = if (state.autoSelectServer) AsamPurpleNeon.copy(alpha = 0.6f) else AsamBorderSubtle,
                            cornerRadius = 18.dp,
                        ) {
                            Row(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .padding(horizontal = 16.dp, vertical = 12.dp),
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Box(
                                    modifier = Modifier
                                        .size(38.dp)
                                        .clip(RoundedCornerShape(12.dp))
                                        .background(AsamPurpleDeep.copy(alpha = 0.8f)),
                                    contentAlignment = Alignment.Center,
                                ) {
                                    Icon(
                                        imageVector = Icons.Rounded.AutoAwesome,
                                        contentDescription = null,
                                        tint = AsamPurpleBright,
                                        modifier = Modifier.size(20.dp),
                                    )
                                }
                                Spacer(modifier = Modifier.width(12.dp))
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(
                                        text = strings.autoBestServer,
                                        style = MaterialTheme.typography.titleSmall.copy(fontWeight = FontWeight.SemiBold),
                                        color = AsamTextPrimary,
                                    )
                                    Text(
                                        text = strings.autoBestServerDesc,
                                        style = MaterialTheme.typography.bodySmall,
                                        color = AsamTextSecondary,
                                    )
                                }
                                Switch(
                                    checked = state.autoSelectServer,
                                    onCheckedChange = onAutoSelectToggle,
                                    modifier = Modifier.testTag("servers_auto_switch"),
                                    colors = SwitchDefaults.colors(
                                        checkedThumbColor = AsamTextPrimary,
                                        checkedTrackColor = AsamPurpleNeon,
                                        uncheckedTrackColor = AsamPurpleDeep.copy(alpha = 0.6f),
                                    ),
                                )
                            }
                        }
                    }

                    if (state.isLoadingServers && state.servers.isEmpty()) {
                        item {
                            GlassCard(cornerRadius = 18.dp) {
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .padding(24.dp),
                                    horizontalArrangement = Arrangement.Center,
                                    verticalAlignment = Alignment.CenterVertically,
                                ) {
                                    CircularProgressIndicator(
                                        color = AsamPurpleBright,
                                        strokeWidth = 2.5.dp,
                                        modifier = Modifier.size(22.dp),
                                    )
                                    Spacer(modifier = Modifier.width(12.dp))
                                    Text(
                                        text = strings.serversLoading,
                                        style = MaterialTheme.typography.bodyMedium,
                                        color = AsamTextSecondary,
                                    )
                                }
                            }
                        }
                    } else if (state.servers.isEmpty()) {
                        item {
                            GlassCard(cornerRadius = 20.dp) {
                                Column(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .padding(26.dp),
                                    horizontalAlignment = Alignment.CenterHorizontally,
                                ) {
                                    Icon(
                                        imageVector = Icons.Rounded.CloudOff,
                                        contentDescription = null,
                                        tint = AsamPurpleBright,
                                        modifier = Modifier.size(40.dp),
                                    )
                                    Spacer(modifier = Modifier.height(10.dp))
                                    Text(
                                        text = strings.serversEmpty,
                                        style = MaterialTheme.typography.bodyMedium,
                                        color = AsamTextPrimary,
                                        textAlign = TextAlign.Center,
                                    )
                                    Spacer(modifier = Modifier.height(14.dp))
                                    Box(
                                        modifier = Modifier
                                            .clip(RoundedCornerShape(12.dp))
                                            .background(AsamPurplePrimary.copy(alpha = 0.35f))
                                            .border(1.dp, AsamPurpleNeon.copy(alpha = 0.6f), RoundedCornerShape(12.dp))
                                            .clickable(onClick = onRefresh)
                                            .padding(horizontal = 20.dp, vertical = 10.dp),
                                    ) {
                                        Text(
                                            text = strings.retry,
                                            style = MaterialTheme.typography.labelLarge,
                                            color = AsamTextPrimary,
                                        )
                                    }
                                }
                            }
                        }
                    } else {
                        items(state.servers, key = { it.config.id }) { item ->
                            ServerRowCard(
                                item = item,
                                selected = item.config.id == state.selectedServerId,
                                tcpLabel = strings.tcpLatencyLabel,
                                unavailableText = strings.unavailable,
                                onClick = { onSelectServer(item.config.id) },
                            )
                        }
                    }

                    item { Spacer(modifier = Modifier.height(16.dp)) }
                }
            }
        }
    }
}

@Composable
private fun ServerSegmentTab(
    label: String,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    selected: Boolean,
    activeGradient: List<Color>,
    iconTint: Color,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    testTag: String,
) {
    Column(
        modifier = modifier
            .clip(RoundedCornerShape(12.dp))
            .background(
                if (selected) Brush.horizontalGradient(activeGradient)
                else Brush.horizontalGradient(listOf(Color.Transparent, Color.Transparent)),
            )
            .testTag(testTag)
            .clickable(onClick = onClick)
            .padding(vertical = 10.dp, horizontal = 8.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center,
    ) {
        Icon(
            imageVector = icon,
            contentDescription = null,
            tint = iconTint,
            modifier = Modifier.size(20.dp),
        )
        Spacer(modifier = Modifier.height(3.dp))
        Text(
            text = label,
            style = MaterialTheme.typography.labelMedium.copy(
                fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
            ),
            color = if (selected) AsamTextPrimary else AsamTextSecondary,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
    }
}

@Composable
private fun ServerRowCard(
    item: VpnServerItem,
    selected: Boolean,
    tcpLabel: String,
    unavailableText: String,
    onClick: () -> Unit,
) {
    val cfg = item.config
    GlassCard(
        modifier = Modifier
            .fillMaxWidth()
            .testTag("server_item_${cfg.id}"),
        borderColor = if (selected) AsamPurpleNeon else AsamBorderSubtle,
        backgroundColor = if (selected) AsamPurpleDeep.copy(alpha = 0.52f) else AsamCardBg.copy(alpha = 0.85f),
        cornerRadius = 18.dp,
        onClick = onClick,
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 14.dp, vertical = 14.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            // Selection radio ring
            Box(
                modifier = Modifier
                    .size(22.dp)
                    .clip(CircleShape)
                    .border(
                        width = 2.dp,
                        color = if (selected) AsamPurpleBright else AsamTextSecondary.copy(alpha = 0.5f),
                        shape = CircleShape,
                    ),
                contentAlignment = Alignment.Center,
            ) {
                if (selected) {
                    Box(
                        modifier = Modifier
                            .size(11.dp)
                            .clip(CircleShape)
                            .background(AsamPurpleBright),
                    )
                }
            }

            Spacer(modifier = Modifier.width(12.dp))

            CountryFlagBadge(hint = cfg.countryHint, size = 38.dp)

            Spacer(modifier = Modifier.width(12.dp))

            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = cfg.displayName,
                    style = MaterialTheme.typography.titleSmall.copy(fontWeight = FontWeight.Bold),
                    color = AsamTextPrimary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                )
                Spacer(modifier = Modifier.height(3.dp))
                Text(
                    text = "${cfg.protocol.label} • ${cfg.transport.label} • ${cfg.security.label}",
                    style = MaterialTheme.typography.labelSmall.copy(
                        fontFamily = JetBrainsMonoFamily,
                        fontSize = 10.sp,
                    ),
                    color = AsamTextSecondary,
                    maxLines = 1,
                )
            }

            Spacer(modifier = Modifier.width(8.dp))

            Column(horizontalAlignment = Alignment.End) {
                if (item.probe.probing) {
                    CircularProgressIndicator(
                        color = AsamPurpleBright,
                        strokeWidth = 2.dp,
                        modifier = Modifier.size(16.dp),
                    )
                } else {
                    SignalBars(latencyMs = item.probe.latencyMs, reachable = item.probe.reachable)
                }
                Spacer(modifier = Modifier.height(3.dp))
                Text(
                    text = if (item.probe.reachable) Formatters.formatPing(item.probe.latencyMs) else unavailableText,
                    style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                    color = if (item.probe.reachable) AsamTextPrimary else AsamTextSecondary,
                )
                Text(
                    text = tcpLabel,
                    style = MaterialTheme.typography.labelSmall.copy(fontSize = 9.sp),
                    color = AsamTextSecondary.copy(alpha = 0.75f),
                )
            }
        }
    }
}

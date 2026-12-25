package com.example.ui.screens

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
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
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.rounded.ArrowDownward
import androidx.compose.material.icons.rounded.ArrowUpward
import androidx.compose.material.icons.rounded.DataUsage
import androidx.compose.material.icons.rounded.Menu
import androidx.compose.material.icons.rounded.Notifications
import androidx.compose.material.icons.rounded.PowerSettingsNew
import androidx.compose.material.icons.rounded.Schedule
import androidx.compose.material.icons.rounded.Shield
import androidx.compose.material.icons.rounded.Speed
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.scale
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.rotate
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.example.R
import com.example.data.Formatters
import com.example.data.VpnConnectionState
import com.example.ui.MainUiState
import com.example.ui.components.AsamPingLogo
import com.example.ui.components.GlassCard
import com.example.ui.theme.AsamBgPrimary
import com.example.ui.theme.AsamBorderSubtle
import com.example.ui.theme.AsamCardBg
import com.example.ui.theme.AsamConnected
import com.example.ui.theme.AsamCyanFree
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
fun HomeScreen(
    state: MainUiState,
    onMenuClick: () -> Unit,
    onNoticeClick: () -> Unit,
    onPowerClick: () -> Unit,
    onSelectServerClick: () -> Unit,
    onDiagnosticsClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val strings = state.strings
    val telemetry = state.telemetry
    val connState = telemetry.state

    val statusText = when (connState) {
        VpnConnectionState.DISCONNECTED -> strings.statusTapToConnect
        VpnConnectionState.CONNECTING -> strings.statusConnecting
        VpnConnectionState.CONNECTED -> strings.statusConnected
        VpnConnectionState.DISCONNECTING -> strings.statusDisconnecting
        VpnConnectionState.FAILED -> strings.statusFailed
    }

    val ringPrimary by animateColorAsState(
        targetValue = when (connState) {
            VpnConnectionState.CONNECTED -> AsamConnected
            VpnConnectionState.FAILED -> AsamError
            VpnConnectionState.CONNECTING -> AsamPurpleBright
            else -> AsamPurpleNeon
        },
        label = "ring_primary",
    )

    val ringSecondary by animateColorAsState(
        targetValue = when (connState) {
            VpnConnectionState.CONNECTED -> AsamCyanFree
            VpnConnectionState.FAILED -> AsamError.copy(alpha = 0.6f)
            else -> AsamVioletSecondary
        },
        label = "ring_secondary",
    )

    val remainingTrafficLabel = when (val sub = state.subscription) {
        null -> strings.unavailable
        else -> if (sub.isUnlimitedTraffic) strings.unlimited else Formatters.formatBytes(sub.remainingBytes, strings.isRtl)
    }

    val durationOrDaysLabel = when {
        connState == VpnConnectionState.CONNECTED -> Formatters.formatDuration(telemetry.durationSeconds)
        state.subscription == null -> strings.unavailable
        state.subscription.isUnlimitedDuration -> strings.unlimited
        else -> "${state.subscription.days} ${strings.dayUnit}"
    }

    Box(
        modifier = modifier
            .fillMaxSize()
            .background(AsamBgPrimary),
    ) {
        // Futuristic glowing Earth horizon backdrop
        Image(
            painter = painterResource(id = R.drawable.earth_horizon_bg_1798063478579),
            contentDescription = null,
            contentScale = ContentScale.Crop,
            modifier = Modifier
                .fillMaxWidth()
                .height(470.dp)
                .align(Alignment.TopCenter)
                .alpha(0.82f),
        )

        // Blend gradient over Earth into main background
        Box(
            modifier = Modifier
                .fillMaxSize()
                .background(
                    Brush.verticalGradient(
                        0.0f to AsamBgPrimary.copy(alpha = 0.72f),
                        0.28f to Color.Transparent,
                        0.55f to AsamBgPrimary.copy(alpha = 0.78f),
                        0.72f to AsamBgPrimary,
                        1.0f to AsamBgPrimary,
                    ),
                ),
        )

        Column(
            modifier = Modifier
                .fillMaxSize()
                .statusBarsPadding()
                .verticalScroll(rememberScrollState())
                .widthIn(max = 560.dp)
                .align(Alignment.TopCenter)
                .padding(horizontal = 18.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            // Top bar: Menu / Logo + Brand / Bell
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(top = 6.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween,
            ) {
                IconButton(
                    onClick = onMenuClick,
                    modifier = Modifier.testTag("home_menu_button"),
                ) {
                    Icon(
                        imageVector = Icons.Rounded.Menu,
                        contentDescription = "Menu",
                        tint = AsamTextPrimary,
                        modifier = Modifier.size(26.dp),
                    )
                }

                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                    AsamPingLogo(size = 44.dp)
                    Text(
                        text = strings.brandName,
                        style = MaterialTheme.typography.titleLarge.copy(
                            fontWeight = FontWeight.ExtraBold,
                            fontSize = 20.sp,
                            letterSpacing = 0.5.sp,
                        ),
                        color = AsamTextPrimary,
                    )
                }

                Box {
                    IconButton(
                        onClick = onNoticeClick,
                        modifier = Modifier.testTag("home_notice_button"),
                    ) {
                        Icon(
                            imageVector = Icons.Rounded.Notifications,
                            contentDescription = "Notifications",
                            tint = AsamTextPrimary,
                            modifier = Modifier.size(24.dp),
                        )
                    }
                    if (state.unreadMessageCount > 0) {
                        Box(
                            modifier = Modifier
                                .align(Alignment.TopEnd)
                                .padding(top = 6.dp, end = 6.dp)
                                .clip(CircleShape)
                                .background(AsamError)
                                .border(1.dp, AsamBgPrimary, CircleShape)
                                .padding(horizontal = 5.dp, vertical = 1.dp)
                                .testTag("home_notice_badge"),
                            contentAlignment = Alignment.Center,
                        ) {
                            Text(
                                text = if (state.unreadMessageCount > 99) "99+" else state.unreadMessageCount.toString(),
                                style = MaterialTheme.typography.labelSmall.copy(
                                    fontFamily = JetBrainsMonoFamily,
                                    fontWeight = FontWeight.Bold,
                                    fontSize = 10.sp,
                                ),
                                color = Color.White,
                                maxLines = 1,
                            )
                        }
                    } else if (state.hasUnreadNotice) {
                        Box(
                            modifier = Modifier
                                .align(Alignment.TopEnd)
                                .padding(top = 10.dp, end = 10.dp)
                                .size(9.dp)
                                .clip(CircleShape)
                                .background(AsamGold),
                        )
                    }
                }
            }

            Spacer(modifier = Modifier.height(22.dp))

            // Large circular animated neon power button
            VpnPowerButton(
                connState = connState,
                primaryColor = ringPrimary,
                secondaryColor = ringSecondary,
                onClick = onPowerClick,
            )

            Spacer(modifier = Modifier.height(14.dp))

            // Status label
            Text(
                text = statusText,
                style = MaterialTheme.typography.titleMedium.copy(
                    fontWeight = FontWeight.ExtraBold,
                    fontSize = 18.5.sp,
                    color = when (connState) {
                        VpnConnectionState.CONNECTED -> AsamConnected
                        VpnConnectionState.FAILED -> AsamError
                        else -> AsamTextPrimary
                    },
                ),
                modifier = Modifier.testTag("vpn_status_text"),
            )

            Spacer(modifier = Modifier.height(12.dp))

            // Quick speed test / activation chip (no server name displayed)
            Row(
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                if (!state.isAuthenticated && !state.isFreeMode) {
                    SurfaceChip(
                        label = if (strings.isRtl) "ورود کد اشتراک" else "Enter code",
                        accent = AsamPurpleBright,
                        onClick = onSelectServerClick,
                        testTag = "home_activate_chip",
                    )
                } else if (state.isFreeMode && !state.isAuthenticated) {
                    SurfaceChip(
                        label = if (strings.isRtl) "حالت رایگان · ارتقا" else "Free Mode · Upgrade",
                        accent = AsamCyanFree,
                        onClick = onSelectServerClick,
                        testTag = "home_free_mode_chip",
                    )
                }

                SurfaceChip(
                    label = strings.openSpeedTest,
                    accent = AsamCyanFree,
                    icon = Icons.Rounded.Speed,
                    onClick = onDiagnosticsClick,
                    testTag = "home_speed_test_chip",
                )
            }

            Spacer(modifier = Modifier.height(20.dp))

            // Three-column live telemetry card (Ping / Download / Upload)
            GlassCard(
                modifier = Modifier.fillMaxWidth(),
                borderColor = if (connState == VpnConnectionState.CONNECTED) {
                    AsamConnected.copy(alpha = 0.45f)
                } else {
                    AsamPurplePrimary.copy(alpha = 0.45f)
                },
                cornerRadius = 18.dp,
            ) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(vertical = 14.dp, horizontal = 10.dp),
                    horizontalArrangement = Arrangement.SpaceEvenly,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    HomeStatCell(
                        label = strings.metricPing,
                        value = if (connState == VpnConnectionState.CONNECTED) {
                            Formatters.formatPing(telemetry.connectedPingMs)
                        } else {
                            strings.unavailable
                        },
                        unit = if (connState == VpnConnectionState.CONNECTED && telemetry.connectedPingMs != null) "" else "ms",
                        icon = Icons.Rounded.Speed,
                        tint = AsamPurpleBright,
                        modifier = Modifier.weight(1f),
                    )
                    VerticalHairline()
                    HomeStatCell(
                        label = strings.metricDownload,
                        value = Formatters.formatMbps(if (connState == VpnConnectionState.CONNECTED) telemetry.downloadMbps else null),
                        unit = "Mbps",
                        icon = Icons.Rounded.ArrowDownward,
                        tint = AsamCyanFree,
                        modifier = Modifier.weight(1f),
                    )
                    VerticalHairline()
                    HomeStatCell(
                        label = strings.metricUpload,
                        value = Formatters.formatMbps(if (connState == VpnConnectionState.CONNECTED) telemetry.uploadMbps else null),
                        unit = "Mbps",
                        icon = Icons.Rounded.ArrowUpward,
                        tint = AsamPurpleNeon,
                        modifier = Modifier.weight(1f),
                    )
                }
            }

            Spacer(modifier = Modifier.height(12.dp))

            // Two-column Time & Remaining Traffic cards (tight, balanced alignment)
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                GlassCard(
                    modifier = Modifier.weight(1f),
                    borderColor = AsamBorderSubtle.copy(alpha = 0.65f),
                    cornerRadius = 18.dp,
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 12.dp, vertical = 14.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(10.dp),
                    ) {
                        Box(
                            modifier = Modifier
                                .size(40.dp)
                                .clip(RoundedCornerShape(12.dp))
                                .background(AsamPurpleDeep.copy(alpha = 0.72f))
                                .border(0.8.dp, AsamPurpleBright.copy(alpha = 0.35f), RoundedCornerShape(12.dp)),
                            contentAlignment = Alignment.Center,
                        ) {
                            Icon(
                                imageVector = Icons.Rounded.Schedule,
                                contentDescription = null,
                                tint = AsamPurpleBright,
                                modifier = Modifier.size(21.dp),
                            )
                        }
                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                text = strings.metricTime,
                                style = MaterialTheme.typography.labelMedium,
                                color = AsamTextSecondary,
                                maxLines = 1,
                            )
                            Spacer(modifier = Modifier.height(2.dp))
                            CompositionLocalProvider(
                                LocalLayoutDirection provides if (connState == VpnConnectionState.CONNECTED) LayoutDirection.Ltr else LocalLayoutDirection.current,
                            ) {
                                Text(
                                    text = durationOrDaysLabel,
                                    style = MaterialTheme.typography.titleMedium.copy(
                                        fontFamily = if (connState == VpnConnectionState.CONNECTED) JetBrainsMonoFamily else MaterialTheme.typography.titleMedium.fontFamily,
                                        fontWeight = FontWeight.ExtraBold,
                                        fontSize = 15.5.sp,
                                    ),
                                    color = AsamTextPrimary,
                                    maxLines = 1,
                                    overflow = TextOverflow.Ellipsis,
                                )
                            }
                        }
                    }
                }

                GlassCard(
                    modifier = Modifier.weight(1f),
                    borderColor = AsamBorderSubtle.copy(alpha = 0.65f),
                    cornerRadius = 18.dp,
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 12.dp, vertical = 14.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(10.dp),
                    ) {
                        Box(
                            modifier = Modifier
                                .size(40.dp)
                                .clip(RoundedCornerShape(12.dp))
                                .background(AsamPurpleDeep.copy(alpha = 0.72f))
                                .border(0.8.dp, AsamCyanFree.copy(alpha = 0.35f), RoundedCornerShape(12.dp)),
                            contentAlignment = Alignment.Center,
                        ) {
                            Icon(
                                imageVector = Icons.Rounded.DataUsage,
                                contentDescription = null,
                                tint = AsamCyanFree,
                                modifier = Modifier.size(21.dp),
                            )
                        }
                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                text = strings.metricTraffic,
                                style = MaterialTheme.typography.labelMedium,
                                color = AsamTextSecondary,
                                maxLines = 1,
                            )
                            Spacer(modifier = Modifier.height(2.dp))
                            CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
                                Text(
                                    text = remainingTrafficLabel,
                                    style = MaterialTheme.typography.titleMedium.copy(
                                        fontWeight = FontWeight.ExtraBold,
                                        fontSize = 15.5.sp,
                                    ),
                                    color = AsamTextPrimary,
                                    maxLines = 1,
                                    overflow = TextOverflow.Ellipsis,
                                )
                            }
                        }
                    }
                }
            }

            Spacer(modifier = Modifier.height(12.dp))

            // Sleek status / quick action strip to balance the lower hero area
            GlassCard(
                modifier = Modifier.fillMaxWidth(),
                borderColor = if (connState == VpnConnectionState.CONNECTED) {
                    AsamConnected.copy(alpha = 0.42f)
                } else {
                    AsamPurplePrimary.copy(alpha = 0.38f)
                },
                backgroundColor = AsamCardBg.copy(alpha = 0.76f),
                cornerRadius = 18.dp,
                onClick = onSelectServerClick,
            ) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 14.dp, vertical = 14.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    Box(
                        modifier = Modifier
                            .size(40.dp)
                            .clip(RoundedCornerShape(12.dp))
                            .background(
                                if (connState == VpnConnectionState.CONNECTED) AsamConnected.copy(alpha = 0.16f)
                                else AsamPurpleNeon.copy(alpha = 0.16f),
                            ),
                        contentAlignment = Alignment.Center,
                    ) {
                        Icon(
                            imageVector = Icons.Rounded.Shield,
                            contentDescription = null,
                            tint = if (connState == VpnConnectionState.CONNECTED) AsamConnected else AsamPurpleBright,
                            modifier = Modifier.size(21.dp),
                        )
                    }
                    Column(modifier = Modifier.weight(1f)) {
                        Text(
                            text = when {
                                connState == VpnConnectionState.CONNECTED ->
                                    if (strings.isRtl) "اتصال امن فعال است" else "Encrypted Tunnel Active"
                                state.isAuthenticated ->
                                    if (strings.isRtl) "آماده اتصال" else "Ready to Connect"
                                state.isFreeMode ->
                                    if (strings.isRtl) "آماده اتصال (رایگان)" else "Ready to Connect (Free)"
                                else ->
                                    if (strings.isRtl) "ورود کد اشتراک" else "Enter Access Code"
                            },
                            style = MaterialTheme.typography.titleSmall.copy(fontWeight = FontWeight.Bold),
                            color = AsamTextPrimary,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis,
                        )
                        if (!state.isAuthenticated && !state.isFreeMode && connState != VpnConnectionState.CONNECTED) {
                            Text(
                                text = if (strings.isRtl) "برای شروع، کد دریافتی از سایت را وارد کنید" else "Enter your code from the website",
                                style = MaterialTheme.typography.bodySmall,
                                color = AsamTextSecondary,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis,
                            )
                        }
                    }
                    Icon(
                        imageVector = Icons.AutoMirrored.Rounded.KeyboardArrowRight,
                        contentDescription = null,
                        tint = AsamTextSecondary,
                        modifier = Modifier.size(20.dp),
                    )
                }
            }

            // Honest notice if native libv2ray.aar is not bundled
            if (!telemetry.engineAvailable) {
                Spacer(modifier = Modifier.height(12.dp))
                GlassCard(
                    modifier = Modifier.fillMaxWidth(),
                    borderColor = AsamGold.copy(alpha = 0.35f),
                    backgroundColor = AsamCardBg.copy(alpha = 0.72f),
                    cornerRadius = 14.dp,
                ) {
                    Text(
                        text = strings.errEngineMissing,
                        style = MaterialTheme.typography.bodySmall,
                        color = AsamGold,
                        modifier = Modifier.padding(horizontal = 14.dp, vertical = 10.dp),
                    )
                }
            }

            Spacer(modifier = Modifier.height(20.dp))
        }
    }
}

@Composable
private fun VpnPowerButton(
    connState: VpnConnectionState,
    primaryColor: Color,
    secondaryColor: Color,
    onClick: () -> Unit,
) {
    val transition = rememberInfiniteTransition(label = "power_rings")
    val pulse by transition.animateFloat(
        initialValue = 0.94f,
        targetValue = 1.07f,
        animationSpec = infiniteRepeatable(
            animation = tween(1800, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "pulse",
    )
    val rotation by transition.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(1400, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "rotation",
    )

    Box(
        modifier = Modifier
            .size(224.dp)
            .testTag("vpn_power_button")
            .clickable(
                onClick = onClick,
                interactionSource = null,
                indication = null,
            ),
        contentAlignment = Alignment.Center,
    ) {
        // Pulsing outer neon halo
        Canvas(
            modifier = Modifier
                .fillMaxSize()
                .scale(pulse),
        ) {
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(
                        primaryColor.copy(alpha = 0.38f),
                        secondaryColor.copy(alpha = 0.14f),
                        Color.Transparent,
                    ),
                ),
                radius = size.minDimension / 2f,
            )
            drawCircle(
                color = primaryColor.copy(alpha = 0.35f),
                radius = size.minDimension * 0.43f,
                style = Stroke(width = 1.5.dp.toPx()),
            )
        }

        // Rotating sweep arc when connecting/disconnecting
        if (connState == VpnConnectionState.CONNECTING || connState == VpnConnectionState.DISCONNECTING) {
            Canvas(modifier = Modifier.size(182.dp)) {
                rotate(rotation) {
                    drawArc(
                        brush = Brush.sweepGradient(
                            colors = listOf(Color.Transparent, primaryColor, Color.White, Color.Transparent),
                        ),
                        startAngle = 0f,
                        sweepAngle = 290f,
                        useCenter = false,
                        style = Stroke(width = 4.dp.toPx(), cap = StrokeCap.Round),
                    )
                }
            }
        }

        // Inner circular power core
        Box(
            modifier = Modifier
                .size(152.dp)
                .clip(CircleShape)
                .background(
                    Brush.radialGradient(
                        colors = listOf(
                            primaryColor.copy(alpha = 0.25f),
                            AsamCardBg.copy(alpha = 0.94f),
                            AsamBgPrimary,
                        ),
                    ),
                )
                .border(
                    width = 3.dp,
                    brush = Brush.linearGradient(
                        colors = listOf(Color.White.copy(alpha = 0.65f), primaryColor, secondaryColor),
                        start = Offset.Zero,
                        end = Offset(180f, 180f),
                    ),
                    shape = CircleShape,
                ),
            contentAlignment = Alignment.Center,
        ) {
            Icon(
                imageVector = Icons.Rounded.PowerSettingsNew,
                contentDescription = "VPN Power",
                tint = if (connState == VpnConnectionState.CONNECTED) AsamConnected else AsamTextPrimary,
                modifier = Modifier.size(62.dp),
            )
        }
    }
}

@Composable
private fun HomeStatCell(
    label: String,
    value: String,
    unit: String,
    icon: ImageVector,
    tint: Color,
    modifier: Modifier = Modifier,
) {
    Column(
        modifier = modifier.padding(horizontal = 4.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        Icon(
            imageVector = icon,
            contentDescription = null,
            tint = tint,
            modifier = Modifier.size(18.dp),
        )
        Spacer(modifier = Modifier.height(4.dp))
        Text(
            text = label,
            style = MaterialTheme.typography.labelMedium.copy(fontWeight = FontWeight.SemiBold),
            color = AsamTextSecondary,
            maxLines = 1,
        )
        Spacer(modifier = Modifier.height(3.dp))
        CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
            Row(
                verticalAlignment = Alignment.Bottom,
                horizontalArrangement = Arrangement.spacedBy(3.dp),
            ) {
                Text(
                    text = value,
                    style = MaterialTheme.typography.titleMedium.copy(
                        fontFamily = JetBrainsMonoFamily,
                        fontWeight = FontWeight.Bold,
                        fontSize = 16.sp,
                    ),
                    color = AsamTextPrimary,
                    maxLines = 1,
                )
                if (unit.isNotEmpty()) {
                    Text(
                        text = unit,
                        style = MaterialTheme.typography.labelSmall.copy(
                            fontFamily = JetBrainsMonoFamily,
                            fontSize = 10.5.sp,
                            fontWeight = FontWeight.SemiBold,
                        ),
                        color = AsamTextSecondary,
                        maxLines = 1,
                    )
                }
            }
        }
    }
}

@Composable
private fun VerticalHairline() {
    Box(
        modifier = Modifier
            .width(1.dp)
            .height(38.dp)
            .background(AsamBorderSubtle.copy(alpha = 0.6f)),
    )
}

@Composable
private fun SurfaceChip(
    label: String,
    accent: Color,
    icon: ImageVector? = null,
    onClick: () -> Unit,
    testTag: String,
) {
    Row(
        modifier = Modifier
            .clip(RoundedCornerShape(50))
            .background(AsamCardBg.copy(alpha = 0.85f))
            .border(1.dp, accent.copy(alpha = 0.45f), RoundedCornerShape(50))
            .testTag(testTag)
            .clickable(onClick = onClick)
            .padding(horizontal = 14.dp, vertical = 9.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(6.dp),
    ) {
        if (icon != null) {
            Icon(
                imageVector = icon,
                contentDescription = null,
                tint = accent,
                modifier = Modifier.size(16.dp),
            )
        } else {
            Box(
                modifier = Modifier
                    .size(8.dp)
                    .clip(CircleShape)
                    .background(accent),
            )
        }
        Text(
            text = label,
            style = MaterialTheme.typography.labelMedium.copy(fontWeight = FontWeight.SemiBold),
            color = AsamTextPrimary,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
    }
}

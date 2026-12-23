package com.example.ui.screens

import androidx.activity.compose.BackHandler
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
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
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.ArrowDownward
import androidx.compose.material.icons.rounded.ArrowUpward
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.ErrorOutline
import androidx.compose.material.icons.rounded.History
import androidx.compose.material.icons.rounded.NetworkCheck
import androidx.compose.material.icons.rounded.Security
import androidx.compose.material.icons.rounded.Shield
import androidx.compose.material.icons.rounded.Speed
import androidx.compose.material.icons.rounded.Stop
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.example.data.Formatters
import com.example.data.NetworkPathType
import com.example.data.SpeedTestPhase
import com.example.data.SpeedTestProfile
import com.example.data.ThroughputSample
import com.example.ui.MainUiState
import com.example.ui.components.AmbientEnergyWaves
import com.example.ui.components.GlassCard
import com.example.ui.components.GlowingGradientButton
import com.example.ui.components.ScreenBackground
import com.example.ui.components.TopBarHeader
import com.example.ui.theme.AsamBorderSubtle
import com.example.ui.theme.AsamCardBg
import com.example.ui.theme.AsamConnected
import com.example.ui.theme.AsamCyanFree
import com.example.ui.theme.AsamDivider
import com.example.ui.theme.AsamError
import com.example.ui.theme.AsamGold
import com.example.ui.theme.AsamPurpleBright
import com.example.ui.theme.AsamPurpleDeep
import com.example.ui.theme.AsamPurpleNeon
import com.example.ui.theme.AsamTextPrimary
import com.example.ui.theme.AsamTextSecondary
import com.example.ui.theme.AsamVioletSecondary
import com.example.ui.theme.JetBrainsMonoFamily
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import kotlin.math.PI
import kotlin.math.cos
import kotlin.math.sin

@Composable
fun DiagnosticsScreen(
    state: MainUiState,
    onBack: () -> Unit,
    onProfileChange: (SpeedTestProfile) -> Unit,
    onStartTest: () -> Unit,
    onStopTest: () -> Unit,
    onCheckHealth: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val strings = state.strings
    val st = state.speedTest
    val isRunning = st.phase == SpeedTestPhase.PROBING_LATENCY ||
        st.phase == SpeedTestPhase.TESTING_DOWNLOAD ||
        st.phase == SpeedTestPhase.TESTING_UPLOAD

    BackHandler { onBack() }

    val pathLabel = when (st.networkPath) {
        NetworkPathType.VPN_TUNNEL -> strings.diagPathVpn
        NetworkPathType.WIFI -> strings.diagPathWifi
        NetworkPathType.CELLULAR -> strings.diagPathCellular
        NetworkPathType.ETHERNET -> strings.diagPathEthernet
        NetworkPathType.OTHER -> strings.diagPathOther
        NetworkPathType.OFFLINE -> strings.diagPathOffline
    }
    val pathAccent = when (st.networkPath) {
        NetworkPathType.VPN_TUNNEL -> AsamConnected
        NetworkPathType.OFFLINE -> AsamError
        else -> AsamCyanFree
    }

    val phaseText = when (st.phase) {
        SpeedTestPhase.IDLE -> strings.diagPhaseIdle
        SpeedTestPhase.PROBING_LATENCY -> strings.diagPhaseLatency
        SpeedTestPhase.TESTING_DOWNLOAD -> strings.diagPhaseDownload
        SpeedTestPhase.TESTING_UPLOAD -> strings.diagPhaseUpload
        SpeedTestPhase.COMPLETED -> strings.diagPhaseDone
        SpeedTestPhase.CANCELLED -> strings.diagPhaseCancelled
        SpeedTestPhase.ERROR -> st.errorMessage ?: strings.diagPhaseError
    }

    val gaugeColor = when (st.phase) {
        SpeedTestPhase.TESTING_DOWNLOAD -> AsamCyanFree
        SpeedTestPhase.TESTING_UPLOAD -> AsamPurpleBright
        SpeedTestPhase.COMPLETED -> AsamConnected
        SpeedTestPhase.ERROR -> AsamError
        else -> AsamPurpleNeon
    }

    ScreenBackground {
        AmbientEnergyWaves(primaryWaveColor = gaugeColor)

        Column(
            modifier = modifier
                .fillMaxSize()
                .widthIn(max = 580.dp)
                .align(Alignment.TopCenter),
        ) {
            TopBarHeader(title = strings.diagTitle, onBack = onBack)

            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 18.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                // Active network path badge (clearly labels VPN Tunnel vs Direct)
                Row(
                    modifier = Modifier
                        .clip(RoundedCornerShape(50))
                        .background(pathAccent.copy(alpha = 0.14f))
                        .border(1.dp, pathAccent.copy(alpha = 0.55f), RoundedCornerShape(50))
                        .padding(horizontal = 14.dp, vertical = 7.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                ) {
                    Icon(
                        imageVector = if (st.isVpnTransportActive) Icons.Rounded.Shield else Icons.Rounded.NetworkCheck,
                        contentDescription = null,
                        tint = pathAccent,
                        modifier = Modifier.size(16.dp),
                    )
                    Text(
                        text = pathLabel,
                        style = MaterialTheme.typography.labelMedium.copy(fontWeight = FontWeight.Bold),
                        color = pathAccent,
                    )
                }

                Spacer(modifier = Modifier.height(6.dp))

                Text(
                    text = strings.diagSafeNote,
                    style = MaterialTheme.typography.bodySmall,
                    color = AsamTextSecondary,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.padding(horizontal = 12.dp),
                )

                Spacer(modifier = Modifier.height(14.dp))

                // Data-saver vs Standard selector
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clip(RoundedCornerShape(14.dp))
                        .background(AsamCardBg.copy(alpha = 0.85f))
                        .border(1.dp, AsamBorderSubtle, RoundedCornerShape(14.dp))
                        .padding(4.dp),
                    horizontalArrangement = Arrangement.spacedBy(4.dp),
                ) {
                    SpeedTestProfile.entries.forEach { profile ->
                        val selected = st.profile == profile
                        Box(
                            modifier = Modifier
                                .weight(1f)
                                .clip(RoundedCornerShape(10.dp))
                                .background(
                                    if (selected) Brush.horizontalGradient(listOf(AsamVioletSecondary, AsamPurpleNeon))
                                    else Brush.horizontalGradient(listOf(Color.Transparent, Color.Transparent)),
                                )
                                .testTag("diag_profile_${profile.name.lowercase()}")
                                .clickable(enabled = !isRunning) { onProfileChange(profile) }
                                .padding(vertical = 9.dp),
                            contentAlignment = Alignment.Center,
                        ) {
                            Text(
                                text = if (strings.isRtl) profile.labelFa else profile.labelEn,
                                style = MaterialTheme.typography.labelMedium.copy(
                                    fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
                                ),
                                color = if (selected) AsamTextPrimary else AsamTextSecondary,
                            )
                        }
                    }
                }

                Spacer(modifier = Modifier.height(14.dp))

                // Futuristic Speedometer Gauge
                SpeedometerGauge(
                    mbps = st.liveGaugeMbps,
                    progress = st.phaseProgress,
                    phaseText = phaseText,
                    accentColor = gaugeColor,
                    isRunning = isRunning,
                    endpointLabel = st.activeEndpointLabel,
                )

                Spacer(modifier = Modifier.height(12.dp))

                // Start / Stop primary button
                if (isRunning) {
                    OutlinedButton(
                        onClick = onStopTest,
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(52.dp)
                            .testTag("diag_stop_button"),
                        shape = RoundedCornerShape(16.dp),
                        border = BorderStroke(1.2.dp, AsamError.copy(alpha = 0.8f)),
                        colors = ButtonDefaults.outlinedButtonColors(
                            containerColor = AsamError.copy(alpha = 0.14f),
                            contentColor = AsamError,
                        ),
                    ) {
                        Icon(imageVector = Icons.Rounded.Stop, contentDescription = null)
                        Spacer(modifier = Modifier.width(8.dp))
                        Text(
                            text = strings.diagStopTest,
                            style = MaterialTheme.typography.titleMedium.copy(fontWeight = FontWeight.Bold),
                        )
                    }
                } else {
                    GlowingGradientButton(
                        text = if (st.phase == SpeedTestPhase.COMPLETED) strings.diagTestAgain else strings.diagStartTest,
                        onClick = onStartTest,
                        gradientColors = listOf(AsamVioletSecondary, AsamPurpleNeon, AsamCyanFree),
                        testTag = "diag_start_button",
                    )
                }

                Spacer(modifier = Modifier.height(16.dp))

                // 3-Metric Result Row: Latency/Jitter, Download, Upload
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(10.dp),
                ) {
                    MetricTile(
                        title = strings.diagLatency,
                        value = if (st.latencyMs != null) "${st.latencyMs}" else "—",
                        unit = "ms",
                        sub = if (st.jitterMs != null) "${strings.diagJitter}: ${st.jitterMs} ms" else null,
                        accent = AsamGold,
                        icon = Icons.Rounded.Speed,
                        modifier = Modifier.weight(1f),
                    )
                    MetricTile(
                        title = strings.diagDownload,
                        value = Formatters.formatMbps(st.downloadMbps),
                        unit = "Mbps",
                        sub = null,
                        accent = AsamCyanFree,
                        icon = Icons.Rounded.ArrowDownward,
                        modifier = Modifier.weight(1f),
                    )
                    MetricTile(
                        title = strings.diagUpload,
                        value = Formatters.formatMbps(st.uploadMbps),
                        unit = "Mbps",
                        sub = null,
                        accent = AsamPurpleBright,
                        icon = Icons.Rounded.ArrowUpward,
                        modifier = Modifier.weight(1f),
                    )
                }

                // Live Throughput Waveform Chart
                if (st.downloadSamples.isNotEmpty() || st.uploadSamples.isNotEmpty()) {
                    Spacer(modifier = Modifier.height(14.dp))
                    GlassCard(
                        modifier = Modifier.fillMaxWidth(),
                        borderColor = AsamBorderSubtle,
                        cornerRadius = 18.dp,
                    ) {
                        Column(modifier = Modifier.padding(14.dp)) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                                    LegendDot(color = AsamCyanFree, label = strings.diagDownload)
                                    LegendDot(color = AsamPurpleBright, label = strings.diagUpload)
                                }
                                Text(
                                    text = "${strings.diagDataUsed}: ${Formatters.formatBytes(st.bytesTransferred, strings.isRtl)}",
                                    style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                                    color = AsamTextSecondary,
                                )
                            }
                            Spacer(modifier = Modifier.height(10.dp))
                            ThroughputSparklineChart(
                                downloadSamples = st.downloadSamples,
                                uploadSamples = st.uploadSamples,
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .height(104.dp),
                            )
                        }
                    }
                }

                Spacer(modifier = Modifier.height(14.dp))

                // Backend & Xray Core Health Checklist Card
                GlassCard(
                    modifier = Modifier.fillMaxWidth(),
                    borderColor = AsamBorderSubtle,
                    cornerRadius = 20.dp,
                ) {
                    Column(modifier = Modifier.padding(16.dp)) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Row(
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(8.dp),
                            ) {
                                Icon(
                                    imageVector = Icons.Rounded.Security,
                                    contentDescription = null,
                                    tint = AsamPurpleBright,
                                    modifier = Modifier.size(20.dp),
                                )
                                Text(
                                    text = strings.diagHealthTitle,
                                    style = MaterialTheme.typography.titleSmall.copy(fontWeight = FontWeight.Bold),
                                    color = AsamTextPrimary,
                                )
                            }
                            Box(
                                modifier = Modifier
                                    .clip(RoundedCornerShape(10.dp))
                                    .background(AsamPurpleDeep.copy(alpha = 0.7f))
                                    .border(1.dp, AsamPurpleNeon.copy(alpha = 0.5f), RoundedCornerShape(10.dp))
                                    .testTag("diag_check_health_button")
                                    .clickable(enabled = !st.backendHealth.checking, onClick = onCheckHealth)
                                    .padding(horizontal = 12.dp, vertical = 6.dp),
                            ) {
                                if (st.backendHealth.checking) {
                                    CircularProgressIndicator(
                                        color = AsamPurpleBright,
                                        strokeWidth = 2.dp,
                                        modifier = Modifier.size(14.dp),
                                    )
                                } else {
                                    Text(
                                        text = strings.diagCheckHealth,
                                        style = MaterialTheme.typography.labelSmall.copy(fontWeight = FontWeight.Bold),
                                        color = AsamTextPrimary,
                                    )
                                }
                            }
                        }

                        Spacer(modifier = Modifier.height(10.dp))
                        HealthStatusRow(
                            label = strings.diagXrayCore,
                            value = if (state.telemetry.engineAvailable) strings.diagEngineReady else strings.diagEngineMissing,
                            ok = state.telemetry.engineAvailable,
                        )
                        HorizontalDivider(color = AsamDivider, modifier = Modifier.padding(vertical = 8.dp))
                        val bh = st.backendHealth
                        HealthStatusRow(
                            label = strings.diagBackendReach,
                            value = when {
                                bh.checking -> "…"
                                !bh.checked -> "—"
                                bh.reachable -> "HTTP ${bh.statusCode ?: ""} • ${bh.rttMs ?: "—"} ms"
                                else -> bh.error ?: "Unreachable"
                            },
                            ok = bh.checked && bh.reachable,
                            neutral = !bh.checked,
                        )
                    }
                }

                // Last recorded test result card
                st.lastResult?.let { last ->
                    Spacer(modifier = Modifier.height(14.dp))
                    GlassCard(
                        modifier = Modifier.fillMaxWidth(),
                        borderColor = AsamBorderSubtle.copy(alpha = 0.6f),
                        cornerRadius = 18.dp,
                    ) {
                        Column(modifier = Modifier.padding(14.dp)) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Row(
                                    verticalAlignment = Alignment.CenterVertically,
                                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                                ) {
                                    Icon(
                                        imageVector = Icons.Rounded.History,
                                        contentDescription = null,
                                        tint = AsamTextSecondary,
                                        modifier = Modifier.size(16.dp),
                                    )
                                    Text(
                                        text = strings.diagLastTest,
                                        style = MaterialTheme.typography.labelMedium,
                                        color = AsamTextSecondary,
                                    )
                                }
                                Text(
                                    text = formatTime(last.timestampMillis),
                                    style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                                    color = AsamTextSecondary,
                                )
                            }
                            Spacer(modifier = Modifier.height(8.dp))
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                            ) {
                                Text(
                                    text = "Ping: ${Formatters.formatPing(last.latencyMs)}",
                                    style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                                    color = AsamGold,
                                )
                                Text(
                                    text = "↓ ${Formatters.formatMbps(last.downloadMbps)} Mbps",
                                    style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                                    color = AsamCyanFree,
                                )
                                Text(
                                    text = "↑ ${Formatters.formatMbps(last.uploadMbps)} Mbps",
                                    style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                                    color = AsamPurpleBright,
                                )
                            }
                        }
                    }
                }

                Spacer(modifier = Modifier.height(26.dp))
            }
        }
    }
}

@Composable
private fun SpeedometerGauge(
    mbps: Double,
    progress: Float,
    phaseText: String,
    accentColor: Color,
    isRunning: Boolean,
    endpointLabel: String,
) {
    val maxScale = when {
        mbps > 200 -> 500.0
        mbps > 100 -> 250.0
        else -> 120.0
    }
    val targetFraction = (mbps / maxScale).toFloat().coerceIn(0f, 1f)
    val animatedFraction by animateFloatAsState(
        targetValue = if (isRunning) maxOf(targetFraction, progress * 0.15f) else targetFraction,
        animationSpec = tween(260),
        label = "gauge_sweep",
    )

    Box(
        modifier = Modifier.size(230.dp),
        contentAlignment = Alignment.Center,
    ) {
        Canvas(modifier = Modifier.fillMaxSize()) {
            val strokeW = 14.dp.toPx()
            val inset = strokeW + 8.dp.toPx()
            val arcSize = Size(size.width - inset * 2, size.height - inset * 2)
            val topLeft = Offset(inset, inset)
            val startAngle = 140f
            val totalSweep = 260f

            // Background glow
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(accentColor.copy(alpha = 0.22f), Color.Transparent),
                ),
                radius = size.minDimension * 0.45f,
            )

            // Tick marks around outer perimeter
            val center = Offset(size.width / 2f, size.height / 2f)
            val tickRadius = size.minDimension / 2f - 4.dp.toPx()
            for (i in 0..20) {
                val deg = startAngle + (totalSweep / 20f) * i
                val rad = deg * (PI / 180.0)
                val inner = if (i % 5 == 0) tickRadius - 10.dp.toPx() else tickRadius - 5.dp.toPx()
                val start = Offset(
                    center.x + (cos(rad) * inner).toFloat(),
                    center.y + (sin(rad) * inner).toFloat(),
                )
                val end = Offset(
                    center.x + (cos(rad) * tickRadius).toFloat(),
                    center.y + (sin(rad) * tickRadius).toFloat(),
                )
                drawLine(
                    color = if (i / 20f <= animatedFraction) accentColor else Color.White.copy(alpha = 0.2f),
                    start = start,
                    end = end,
                    strokeWidth = if (i % 5 == 0) 2.5.dp.toPx() else 1.5.dp.toPx(),
                    cap = StrokeCap.Round,
                )
            }

            // Track arc
            drawArc(
                color = Color.White.copy(alpha = 0.12f),
                startAngle = startAngle,
                sweepAngle = totalSweep,
                useCenter = false,
                topLeft = topLeft,
                size = arcSize,
                style = Stroke(width = strokeW, cap = StrokeCap.Round),
            )

            // Active sweep arc
            drawArc(
                brush = Brush.sweepGradient(
                    colors = listOf(AsamVioletSecondary, accentColor, Color.White.copy(alpha = 0.9f), accentColor),
                ),
                startAngle = startAngle,
                sweepAngle = totalSweep * animatedFraction,
                useCenter = false,
                topLeft = topLeft,
                size = arcSize,
                style = Stroke(width = strokeW, cap = StrokeCap.Round),
            )
        }

        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            modifier = Modifier.padding(horizontal = 24.dp),
        ) {
            Text(
                text = if (mbps > 0.0) String.format(Locale.US, "%.1f", mbps) else "0.0",
                style = MaterialTheme.typography.displayLarge.copy(
                    fontFamily = JetBrainsMonoFamily,
                    fontSize = 38.sp,
                    fontWeight = FontWeight.Bold,
                ),
                color = AsamTextPrimary,
            )
            Text(
                text = "Mbps",
                style = MaterialTheme.typography.labelMedium.copy(fontFamily = JetBrainsMonoFamily),
                color = accentColor,
            )
            Spacer(modifier = Modifier.height(8.dp))
            Text(
                text = phaseText,
                style = MaterialTheme.typography.labelSmall.copy(fontWeight = FontWeight.SemiBold),
                color = AsamTextSecondary,
                textAlign = TextAlign.Center,
                maxLines = 2,
            )
            if (endpointLabel != "—") {
                Text(
                    text = endpointLabel,
                    style = MaterialTheme.typography.labelSmall.copy(
                        fontFamily = JetBrainsMonoFamily,
                        fontSize = 9.5.sp,
                    ),
                    color = AsamTextSecondary.copy(alpha = 0.65f),
                )
            }
        }
    }
}

@Composable
private fun MetricTile(
    title: String,
    value: String,
    unit: String,
    sub: String?,
    accent: Color,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    modifier: Modifier = Modifier,
) {
    GlassCard(
        modifier = modifier,
        borderColor = accent.copy(alpha = 0.35f),
        cornerRadius = 16.dp,
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 10.dp, vertical = 12.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Icon(imageVector = icon, contentDescription = null, tint = accent, modifier = Modifier.size(18.dp))
            Spacer(modifier = Modifier.height(4.dp))
            Text(text = title, style = MaterialTheme.typography.labelSmall, color = AsamTextSecondary)
            Spacer(modifier = Modifier.height(2.dp))
            Text(
                text = value,
                style = MaterialTheme.typography.titleMedium.copy(
                    fontFamily = JetBrainsMonoFamily,
                    fontWeight = FontWeight.Bold,
                ),
                color = AsamTextPrimary,
            )
            Text(
                text = unit,
                style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily, fontSize = 10.sp),
                color = accent,
            )
            if (sub != null) {
                Spacer(modifier = Modifier.height(2.dp))
                Text(
                    text = sub,
                    style = MaterialTheme.typography.labelSmall.copy(fontSize = 9.sp),
                    color = AsamTextSecondary,
                    maxLines = 1,
                )
            }
        }
    }
}

@Composable
private fun ThroughputSparklineChart(
    downloadSamples: List<ThroughputSample>,
    uploadSamples: List<ThroughputSample>,
    modifier: Modifier = Modifier,
) {
    Canvas(modifier = modifier) {
        val w = size.width
        val h = size.height
        val maxVal = maxOf(
            downloadSamples.maxOfOrNull { it.mbps } ?: 1.0,
            uploadSamples.maxOfOrNull { it.mbps } ?: 1.0,
            5.0,
        )

        // Subtle horizontal gridlines
        for (i in 0..2) {
            val y = h * (i / 2f)
            drawLine(
                color = Color.White.copy(alpha = 0.08f),
                start = Offset(0f, y),
                end = Offset(w, y),
                strokeWidth = 1.dp.toPx(),
            )
        }

        fun drawCurve(samples: List<ThroughputSample>, color: Color) {
            if (samples.size < 2) return
            val path = Path()
            val fillPath = Path()
            samples.forEachIndexed { idx, sample ->
                val x = (idx.toFloat() / (samples.size - 1).coerceAtLeast(1)) * w
                val y = h - ((sample.mbps / maxVal).toFloat().coerceIn(0f, 1f) * (h * 0.9f))
                if (idx == 0) {
                    path.moveTo(x, y)
                    fillPath.moveTo(x, h)
                    fillPath.lineTo(x, y)
                } else {
                    path.lineTo(x, y)
                    fillPath.lineTo(x, y)
                }
            }
            fillPath.lineTo(w, h)
            fillPath.close()

            drawPath(
                path = fillPath,
                brush = Brush.verticalGradient(listOf(color.copy(alpha = 0.28f), Color.Transparent)),
            )
            drawPath(
                path = path,
                color = color,
                style = Stroke(width = 2.5.dp.toPx(), cap = StrokeCap.Round),
            )
        }

        drawCurve(downloadSamples, AsamCyanFree)
        drawCurve(uploadSamples, AsamPurpleBright)
    }
}

@Composable
private fun LegendDot(color: Color, label: String) {
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(5.dp)) {
        Box(
            modifier = Modifier
                .size(8.dp)
                .clip(CircleShape)
                .background(color),
        )
        Text(text = label, style = MaterialTheme.typography.labelSmall, color = AsamTextSecondary)
    }
}

@Composable
private fun HealthStatusRow(
    label: String,
    value: String,
    ok: Boolean,
    neutral: Boolean = false,
) {
    Row(
        modifier = Modifier.fillMaxWidth(),
        horizontalArrangement = Arrangement.SpaceBetween,
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(text = label, style = MaterialTheme.typography.bodySmall, color = AsamTextSecondary)
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(6.dp),
        ) {
            if (!neutral) {
                Icon(
                    imageVector = if (ok) Icons.Rounded.CheckCircle else Icons.Rounded.ErrorOutline,
                    contentDescription = null,
                    tint = if (ok) AsamConnected else AsamGold,
                    modifier = Modifier.size(16.dp),
                )
            }
            Text(
                text = value,
                style = MaterialTheme.typography.labelSmall.copy(
                    fontFamily = JetBrainsMonoFamily,
                    fontWeight = FontWeight.SemiBold,
                ),
                color = when {
                    neutral -> AsamTextSecondary
                    ok -> AsamConnected
                    else -> AsamGold
                },
            )
        }
    }
}

private fun formatTime(millis: Long): String {
    return runCatching {
        SimpleDateFormat("MM/dd HH:mm", Locale.US).format(Date(millis))
    }.getOrDefault("—")
}

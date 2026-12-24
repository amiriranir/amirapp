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
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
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
import androidx.compose.material.icons.rounded.NetworkCheck
import androidx.compose.material.icons.rounded.Shield
import androidx.compose.material.icons.rounded.Speed
import androidx.compose.material.icons.rounded.Stop
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.LayoutDirection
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

                // 3-Metric Result Row: Latency/Jitter, Download, Upload (equal height!)
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(IntrinsicSize.Max),
                    horizontalArrangement = Arrangement.spacedBy(10.dp),
                ) {
                    MetricTile(
                        title = strings.diagLatency,
                        value = if (st.latencyMs != null) "${st.latencyMs}" else "—",
                        unit = "ms",
                        subLabel = if (st.jitterMs != null) strings.diagJitter else null,
                        subValue = if (st.jitterMs != null) "${st.jitterMs} ms" else null,
                        accent = AsamGold,
                        icon = Icons.Rounded.Speed,
                        modifier = Modifier
                            .weight(1f)
                            .fillMaxHeight(),
                    )
                    MetricTile(
                        title = strings.diagDownload,
                        value = Formatters.formatMbps(st.downloadMbps),
                        unit = "Mbps",
                        subLabel = if (strings.isRtl) "دریافت" else "Down",
                        subValue = null,
                        accent = AsamCyanFree,
                        icon = Icons.Rounded.ArrowDownward,
                        modifier = Modifier
                            .weight(1f)
                            .fillMaxHeight(),
                    )
                    MetricTile(
                        title = strings.diagUpload,
                        value = Formatters.formatMbps(st.uploadMbps),
                        unit = "Mbps",
                        subLabel = if (strings.isRtl) "ارسال" else "Up",
                        subValue = null,
                        accent = AsamPurpleBright,
                        icon = Icons.Rounded.ArrowUpward,
                        modifier = Modifier
                            .weight(1f)
                            .fillMaxHeight(),
                    )
                }

                // Live Throughput Waveform Chart
                if (st.downloadSamples.isNotEmpty() || st.uploadSamples.isNotEmpty()) {
                    Spacer(modifier = Modifier.height(14.dp))
                    GlassCard(
                        modifier = Modifier.fillMaxWidth(),
                        borderColor = AsamBorderSubtle.copy(alpha = 0.65f),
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
                                Row(
                                    verticalAlignment = Alignment.CenterVertically,
                                    horizontalArrangement = Arrangement.spacedBy(4.dp),
                                ) {
                                    Text(
                                        text = "${strings.diagDataUsed}:",
                                        style = MaterialTheme.typography.labelSmall,
                                        color = AsamTextSecondary,
                                    )
                                    CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
                                        Text(
                                            text = Formatters.formatBytes(st.bytesTransferred, strings.isRtl),
                                            style = MaterialTheme.typography.labelSmall.copy(
                                                fontFamily = JetBrainsMonoFamily,
                                                fontWeight = FontWeight.Bold,
                                            ),
                                            color = AsamTextPrimary,
                                        )
                                    }
                                }
                            }
                            Spacer(modifier = Modifier.height(12.dp))
                            ThroughputSparklineChart(
                                downloadSamples = st.downloadSamples,
                                uploadSamples = st.uploadSamples,
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .height(112.dp),
                            )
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
        modifier = Modifier.size(238.dp),
        contentAlignment = Alignment.Center,
    ) {
        Canvas(modifier = Modifier.fillMaxSize()) {
            val strokeW = 11.dp.toPx()
            val inset = strokeW + 10.dp.toPx()
            val arcSize = Size(size.width - inset * 2, size.height - inset * 2)
            val topLeft = Offset(inset, inset)
            val startAngle = 140f
            val totalSweep = 260f

            // Background glow
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(accentColor.copy(alpha = 0.24f), Color.Transparent),
                ),
                radius = size.minDimension * 0.44f,
            )

            // Tick marks around outer perimeter
            val center = Offset(size.width / 2f, size.height / 2f)
            val tickRadius = size.minDimension / 2f - 4.dp.toPx()
            for (i in 0..20) {
                val deg = startAngle + (totalSweep / 20f) * i
                val rad = deg * (PI / 180.0)
                val inner = if (i % 5 == 0) tickRadius - 9.dp.toPx() else tickRadius - 5.dp.toPx()
                val start = Offset(
                    center.x + (cos(rad) * inner).toFloat(),
                    center.y + (sin(rad) * inner).toFloat(),
                )
                val end = Offset(
                    center.x + (cos(rad) * tickRadius).toFloat(),
                    center.y + (sin(rad) * tickRadius).toFloat(),
                )
                drawLine(
                    color = if (i / 20f <= animatedFraction) accentColor else Color.White.copy(alpha = 0.22f),
                    start = start,
                    end = end,
                    strokeWidth = if (i % 5 == 0) 2.5.dp.toPx() else 1.4.dp.toPx(),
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

            // Soft outer glow under active sweep
            if (animatedFraction > 0.01f) {
                drawArc(
                    color = accentColor.copy(alpha = 0.3f),
                    startAngle = startAngle,
                    sweepAngle = totalSweep * animatedFraction,
                    useCenter = false,
                    topLeft = topLeft,
                    size = arcSize,
                    style = Stroke(width = strokeW + 7.dp.toPx(), cap = StrokeCap.Round),
                )
                // Active crisp sweep arc
                drawArc(
                    brush = Brush.linearGradient(
                        colors = listOf(AsamVioletSecondary, accentColor, Color.White.copy(alpha = 0.9f)),
                    ),
                    startAngle = startAngle,
                    sweepAngle = totalSweep * animatedFraction,
                    useCenter = false,
                    topLeft = topLeft,
                    size = arcSize,
                    style = Stroke(width = strokeW, cap = StrokeCap.Round),
                )
            }
        }

        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            modifier = Modifier.padding(horizontal = 24.dp),
        ) {
            Text(
                text = if (mbps > 0.0) String.format(Locale.US, "%.1f", mbps) else "0.0",
                style = MaterialTheme.typography.displayLarge.copy(
                    fontFamily = JetBrainsMonoFamily,
                    fontSize = 42.sp,
                    fontWeight = FontWeight.Bold,
                ),
                color = AsamTextPrimary,
            )
            Text(
                text = "Mbps",
                style = MaterialTheme.typography.labelMedium.copy(
                    fontFamily = JetBrainsMonoFamily,
                    fontWeight = FontWeight.Bold,
                ),
                color = accentColor,
            )
            Spacer(modifier = Modifier.height(6.dp))
            Text(
                text = phaseText,
                style = MaterialTheme.typography.labelSmall.copy(fontWeight = FontWeight.Bold),
                color = AsamTextSecondary,
                textAlign = TextAlign.Center,
                maxLines = 2,
            )
            if (endpointLabel != "—") {
                CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
                    Text(
                        text = endpointLabel,
                        style = MaterialTheme.typography.labelSmall.copy(
                            fontFamily = JetBrainsMonoFamily,
                            fontSize = 10.sp,
                        ),
                        color = AsamTextSecondary.copy(alpha = 0.65f),
                    )
                }
            }
        }
    }
}

@Composable
private fun MetricTile(
    title: String,
    value: String,
    unit: String,
    subLabel: String?,
    subValue: String?,
    accent: Color,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    modifier: Modifier = Modifier,
) {
    GlassCard(
        modifier = modifier,
        borderColor = accent.copy(alpha = 0.4f),
        cornerRadius = 18.dp,
    ) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(horizontal = 8.dp, vertical = 14.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.Center,
        ) {
            Icon(imageVector = icon, contentDescription = null, tint = accent, modifier = Modifier.size(20.dp))
            Spacer(modifier = Modifier.height(5.dp))
            Text(
                text = title,
                style = MaterialTheme.typography.labelMedium.copy(fontWeight = FontWeight.Bold),
                color = AsamTextSecondary,
                maxLines = 1,
            )
            Spacer(modifier = Modifier.height(4.dp))
            Text(
                text = value,
                style = MaterialTheme.typography.titleLarge.copy(
                    fontFamily = JetBrainsMonoFamily,
                    fontWeight = FontWeight.Bold,
                    fontSize = 21.sp,
                ),
                color = AsamTextPrimary,
                maxLines = 1,
            )
            Text(
                text = unit,
                style = MaterialTheme.typography.labelSmall.copy(
                    fontFamily = JetBrainsMonoFamily,
                    fontSize = 11.sp,
                    fontWeight = FontWeight.Bold,
                ),
                color = accent,
                maxLines = 1,
            )
            Spacer(modifier = Modifier.height(4.dp))
            if (subLabel != null && subValue != null) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(3.dp),
                ) {
                    Text(
                        text = "$subLabel:",
                        style = MaterialTheme.typography.labelSmall.copy(fontSize = 10.sp),
                        color = AsamTextSecondary,
                        maxLines = 1,
                    )
                    CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
                        Text(
                            text = subValue,
                            style = MaterialTheme.typography.labelSmall.copy(
                                fontFamily = JetBrainsMonoFamily,
                                fontSize = 10.sp,
                                fontWeight = FontWeight.Bold,
                            ),
                            color = AsamTextPrimary,
                            maxLines = 1,
                        )
                    }
                }
            } else {
                Text(
                    text = subLabel ?: "",
                    style = MaterialTheme.typography.labelSmall.copy(fontSize = 10.sp),
                    color = AsamTextSecondary.copy(alpha = 0.72f),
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
        val padTop = 8.dp.toPx()
        val padBottom = 6.dp.toPx()
        val chartH = h - padTop - padBottom
        val maxVal = maxOf(
            downloadSamples.maxOfOrNull { it.mbps } ?: 1.0,
            uploadSamples.maxOfOrNull { it.mbps } ?: 1.0,
            5.0,
        ) * 1.15

        // Subtle dashed horizontal gridlines
        val dash = PathEffect.dashPathEffect(floatArrayOf(8f, 8f), 0f)
        for (i in 0..2) {
            val y = padTop + chartH * (i / 2f)
            drawLine(
                color = Color.White.copy(alpha = 0.1f),
                start = Offset(0f, y),
                end = Offset(w, y),
                strokeWidth = 1.dp.toPx(),
                pathEffect = dash,
            )
        }

        fun drawSmoothCurve(samples: List<ThroughputSample>, color: Color) {
            if (samples.size < 2) return
            val points = samples.mapIndexed { idx, sample ->
                val x = (idx.toFloat() / (samples.size - 1).coerceAtLeast(1)) * w
                val ratio = (sample.mbps / maxVal).toFloat().coerceIn(0f, 1f)
                Offset(x, padTop + chartH - (ratio * chartH))
            }

            val linePath = Path().apply { moveTo(points.first().x, points.first().y) }
            val fillPath = Path().apply {
                moveTo(points.first().x, h - padBottom)
                lineTo(points.first().x, points.first().y)
            }
            for (i in 1 until points.size) {
                val prev = points[i - 1]
                val curr = points[i]
                val midX = (prev.x + curr.x) / 2f
                linePath.cubicTo(midX, prev.y, midX, curr.y, curr.x, curr.y)
                fillPath.cubicTo(midX, prev.y, midX, curr.y, curr.x, curr.y)
            }
            fillPath.lineTo(points.last().x, h - padBottom)
            fillPath.close()

            drawPath(
                path = fillPath,
                brush = Brush.verticalGradient(
                    colors = listOf(color.copy(alpha = 0.30f), Color.Transparent),
                    startY = padTop,
                    endY = h,
                ),
            )
            drawPath(
                path = linePath,
                color = color,
                style = Stroke(width = 2.8.dp.toPx(), cap = StrokeCap.Round),
            )
            // Glowing endpoint dot
            val last = points.last()
            drawCircle(color = color.copy(alpha = 0.35f), radius = 6.dp.toPx(), center = last)
            drawCircle(color = color, radius = 3.2.dp.toPx(), center = last)
        }

        drawSmoothCurve(downloadSamples, AsamCyanFree)
        drawSmoothCurve(uploadSamples, AsamPurpleBright)
    }
}

@Composable
private fun LegendDot(color: Color, label: String) {
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(5.dp)) {
        Box(
            modifier = Modifier
                .size(9.dp)
                .clip(CircleShape)
                .background(color),
        )
        Text(
            text = label,
            style = MaterialTheme.typography.labelSmall.copy(fontWeight = FontWeight.Bold),
            color = AsamTextSecondary,
        )
    }
}

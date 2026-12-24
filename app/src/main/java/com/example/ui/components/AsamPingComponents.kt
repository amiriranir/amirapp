package com.example.ui.components

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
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
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBars
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.outlined.Devices
import androidx.compose.material.icons.outlined.Dns
import androidx.compose.material.icons.outlined.Home
import androidx.compose.material.icons.outlined.Settings
import androidx.compose.material.icons.outlined.WorkspacePremium
import androidx.compose.material.icons.rounded.Devices
import androidx.compose.material.icons.rounded.Dns
import androidx.compose.material.icons.rounded.Home
import androidx.compose.material.icons.rounded.Public
import androidx.compose.material.icons.rounded.Settings
import androidx.compose.material.icons.rounded.WorkspacePremium
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.minimumInteractiveComponentSize
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.example.data.AppRoute
import com.example.data.AppStrings
import com.example.data.CountryHint
import com.example.ui.theme.AsamBgPrimary
import com.example.ui.theme.AsamBgSecondary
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
import kotlin.math.PI
import kotlin.math.sin

/**
 * Stylized neon purple ribbon "A" brand mark matching the AsamPing visual identity.
 */
@Composable
fun AsamPingLogo(modifier: Modifier = Modifier, size: Dp = 44.dp) {
    Canvas(modifier = modifier.size(size)) {
        val w = this.size.width
        val h = this.size.height

        // Subtle purple radial aura behind mark
        drawCircle(
            brush = Brush.radialGradient(
                colors = listOf(AsamPurpleNeon.copy(alpha = 0.42f), Color.Transparent),
                center = Offset(w * 0.5f, h * 0.52f),
                radius = w * 0.55f,
            ),
            radius = w * 0.55f,
            center = Offset(w * 0.5f, h * 0.52f),
        )

        val outerA = Path().apply {
            moveTo(w * 0.50f, h * 0.10f)
            lineTo(w * 0.14f, h * 0.88f)
            lineTo(w * 0.30f, h * 0.88f)
            lineTo(w * 0.50f, h * 0.42f)
            lineTo(w * 0.70f, h * 0.88f)
            lineTo(w * 0.86f, h * 0.88f)
            close()
        }
        drawPath(
            path = outerA,
            brush = Brush.linearGradient(
                colors = listOf(AsamPurpleBright, AsamPurpleNeon, AsamVioletSecondary),
                start = Offset(w * 0.2f, 0f),
                end = Offset(w * 0.85f, h),
            ),
        )

        // Glowing crossbar ribbon sweeping through the A
        val ribbon = Path().apply {
            moveTo(w * 0.18f, h * 0.78f)
            cubicTo(w * 0.38f, h * 0.62f, w * 0.62f, h * 0.54f, w * 0.78f, h * 0.48f)
        }
        drawPath(
            path = ribbon,
            brush = Brush.horizontalGradient(
                colors = listOf(AsamCyanFree, AsamPurpleBright, AsamPurpleNeon),
            ),
            style = Stroke(width = w * 0.11f, cap = StrokeCap.Round, join = StrokeJoin.Round),
        )
        drawPath(
            path = ribbon,
            color = Color.White.copy(alpha = 0.55f),
            style = Stroke(width = w * 0.03f, cap = StrokeCap.Round),
        )
    }
}

/**
 * Animated ambient purple energy wave backdrop matching the reference mobile screens.
 */
@Composable
fun AmbientEnergyWaves(
    modifier: Modifier = Modifier,
    primaryWaveColor: Color = AsamPurpleNeon,
    secondaryWaveColor: Color = AsamVioletSecondary,
) {
    val transition = rememberInfiniteTransition(label = "energy_waves")
    val phase by transition.animateFloat(
        initialValue = 0f,
        targetValue = (2f * PI).toFloat(),
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 7000, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "wave_phase",
    )

    Canvas(modifier = modifier.fillMaxSize()) {
        val w = size.width
        val h = size.height

        // Deep radial atmospheric glow
        drawCircle(
            brush = Brush.radialGradient(
                colors = listOf(primaryWaveColor.copy(alpha = 0.16f), Color.Transparent),
                center = Offset(w * 0.5f, h * 0.58f),
                radius = w * 0.72f,
            ),
            radius = w * 0.72f,
            center = Offset(w * 0.5f, h * 0.58f),
        )

        val wave1 = Path().apply {
            val baseY = h * 0.72f
            moveTo(0f, baseY)
            var x = 0f
            while (x <= w) {
                val y = baseY + sin((x / w * 2.1 * PI) + phase).toFloat() * (h * 0.045f)
                lineTo(x, y)
                x += 20f
            }
            lineTo(w, h)
            lineTo(0f, h)
            close()
        }
        drawPath(
            path = wave1,
            brush = Brush.verticalGradient(
                colors = listOf(primaryWaveColor.copy(alpha = 0.22f), Color.Transparent),
                startY = h * 0.65f,
                endY = h,
            ),
        )

        val waveLine = Path().apply {
            val baseY = h * 0.72f
            moveTo(0f, baseY)
            var x = 0f
            while (x <= w) {
                val y = baseY + sin((x / w * 2.1 * PI) + phase).toFloat() * (h * 0.045f)
                lineTo(x, y)
                x += 18f
            }
        }
        drawPath(
            path = waveLine,
            brush = Brush.horizontalGradient(
                colors = listOf(Color.Transparent, secondaryWaveColor.copy(alpha = 0.55f), AsamPurpleBright.copy(alpha = 0.65f), Color.Transparent),
            ),
            style = Stroke(width = 3.dp.toPx(), cap = StrokeCap.Round),
        )
    }
}

@Composable
fun GlassCard(
    modifier: Modifier = Modifier,
    borderColor: Color = AsamBorderSubtle,
    backgroundColor: Color = AsamCardBg.copy(alpha = 0.86f),
    cornerRadius: Dp = 20.dp,
    onClick: (() -> Unit)? = null,
    content: @Composable () -> Unit,
) {
    val shape = RoundedCornerShape(cornerRadius)
    Surface(
        modifier = modifier
            .clip(shape)
            .then(if (onClick != null) Modifier.clickable(onClick = onClick) else Modifier),
        shape = shape,
        color = backgroundColor,
        border = BorderStroke(1.dp, borderColor),
        tonalElevation = 2.dp,
    ) {
        content()
    }
}

@Composable
fun GlowingGradientButton(
    text: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    enabled: Boolean = true,
    gradientColors: List<Color> = listOf(AsamVioletSecondary, AsamPurpleNeon, AsamPurpleBright),
    height: Dp = 54.dp,
    testTag: String? = null,
) {
    val shape = RoundedCornerShape(16.dp)
    Box(
        modifier = modifier
            .fillMaxWidth()
            .height(height)
            .shadow(
                elevation = if (enabled) 16.dp else 0.dp,
                shape = shape,
                ambientColor = AsamPurpleNeon.copy(alpha = 0.6f),
                spotColor = AsamPurpleNeon.copy(alpha = 0.7f),
            )
            .clip(shape)
            .background(
                if (enabled) {
                    Brush.horizontalGradient(gradientColors)
                } else {
                    Brush.horizontalGradient(listOf(AsamPurpleDeep.copy(alpha = 0.5f), AsamPurpleDeep.copy(alpha = 0.5f)))
                },
            )
            .border(
                width = 1.dp,
                color = if (enabled) Color.White.copy(alpha = 0.28f) else Color.White.copy(alpha = 0.08f),
                shape = shape,
            )
            .then(if (testTag != null) Modifier.testTag(testTag) else Modifier)
            .clickable(enabled = enabled, onClick = onClick),
        contentAlignment = Alignment.Center,
    ) {
        Text(
            text = text,
            style = MaterialTheme.typography.titleMedium.copy(
                fontWeight = FontWeight.Bold,
                color = if (enabled) AsamTextPrimary else AsamTextSecondary,
            ),
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
    }
}

@Composable
fun CrownBadge(modifier: Modifier = Modifier, size: Dp = 44.dp) {
    Box(
        modifier = modifier.size(size),
        contentAlignment = Alignment.Center,
    ) {
        Canvas(modifier = Modifier.fillMaxSize()) {
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(AsamGold.copy(alpha = 0.42f), Color.Transparent),
                ),
            )
        }
        Icon(
            imageVector = Icons.Rounded.WorkspacePremium,
            contentDescription = null,
            tint = AsamGold,
            modifier = Modifier.size(size * 0.68f),
        )
    }
}

@Composable
fun TopBarHeader(
    title: String,
    onBack: (() -> Unit)? = null,
    trailing: (@Composable () -> Unit)? = null,
    modifier: Modifier = Modifier,
) {
    Row(
        modifier = modifier
            .fillMaxWidth()
            .statusBarsPadding()
            .padding(horizontal = 8.dp, vertical = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (onBack != null) {
            IconButton(
                onClick = onBack,
                modifier = Modifier.testTag("top_back_button"),
            ) {
                Icon(
                    imageVector = Icons.AutoMirrored.Rounded.ArrowBack,
                    contentDescription = "Back",
                    tint = AsamTextPrimary,
                    modifier = Modifier.size(24.dp),
                )
            }
        } else {
            Spacer(modifier = Modifier.width(48.dp))
        }

        Text(
            text = title,
            style = MaterialTheme.typography.titleLarge.copy(
                fontWeight = FontWeight.ExtraBold,
                fontSize = 20.sp,
            ),
            color = AsamTextPrimary,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier
                .weight(1f)
                .padding(horizontal = 8.dp),
        )

        if (trailing != null) {
            trailing()
        } else {
            Spacer(modifier = Modifier.width(48.dp))
        }
    }
}

private data class BottomNavTab(
    val route: AppRoute,
    val label: String,
    val selectedIcon: ImageVector,
    val unselectedIcon: ImageVector,
    val tag: String,
)

@Composable
fun AsamPingBottomBar(
    currentRoute: AppRoute,
    strings: AppStrings,
    onSelect: (AppRoute) -> Unit,
    modifier: Modifier = Modifier,
) {
    val tabs = listOf(
        BottomNavTab(AppRoute.HOME, strings.navHome, Icons.Rounded.Home, Icons.Outlined.Home, "nav_home"),
        BottomNavTab(AppRoute.SERVERS, strings.navServers, Icons.Rounded.Dns, Icons.Outlined.Dns, "nav_servers"),
        BottomNavTab(AppRoute.SUBSCRIPTION, strings.navSubscription, Icons.Rounded.WorkspacePremium, Icons.Outlined.WorkspacePremium, "nav_subscription"),
        BottomNavTab(AppRoute.DEVICES, strings.navDevices, Icons.Rounded.Devices, Icons.Outlined.Devices, "nav_devices"),
        BottomNavTab(AppRoute.SETTINGS, strings.navSettings, Icons.Rounded.Settings, Icons.Outlined.Settings, "nav_settings"),
    )

    Surface(
        modifier = modifier.fillMaxWidth(),
        color = AsamBgSecondary.copy(alpha = 0.98f),
        border = BorderStroke(1.dp, AsamBorderSubtle.copy(alpha = 0.55f)),
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .windowInsetsPadding(WindowInsets.navigationBars)
                .padding(horizontal = 6.dp, vertical = 7.dp),
            horizontalArrangement = Arrangement.spacedBy(2.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            tabs.forEach { tab ->
                val selected = currentRoute == tab.route
                val tint by animateColorAsState(
                    targetValue = if (selected) AsamPurpleBright else AsamTextSecondary.copy(alpha = 0.85f),
                    label = "nav_tint",
                )
                Column(
                    modifier = Modifier
                        .weight(1f)
                        .minimumInteractiveComponentSize()
                        .clip(RoundedCornerShape(14.dp))
                        .background(
                            if (selected) {
                                Brush.verticalGradient(
                                    listOf(AsamPurpleNeon.copy(alpha = 0.28f), AsamPurpleDeep.copy(alpha = 0.14f)),
                                )
                            } else {
                                Brush.verticalGradient(listOf(Color.Transparent, Color.Transparent))
                            },
                        )
                        .then(
                            if (selected) Modifier.border(0.8.dp, AsamPurpleBright.copy(alpha = 0.35f), RoundedCornerShape(14.dp))
                            else Modifier,
                        )
                        .testTag(tab.tag)
                        .clickable { onSelect(tab.route) }
                        .padding(vertical = 7.dp, horizontal = 2.dp),
                    horizontalAlignment = Alignment.CenterHorizontally,
                ) {
                    Icon(
                        imageVector = if (selected) tab.selectedIcon else tab.unselectedIcon,
                        contentDescription = tab.label,
                        tint = tint,
                        modifier = Modifier.size(23.dp),
                    )
                    Spacer(modifier = Modifier.height(3.dp))
                    Text(
                        text = tab.label,
                        style = MaterialTheme.typography.labelSmall.copy(
                            fontSize = 11.sp,
                            fontWeight = if (selected) FontWeight.ExtraBold else FontWeight.SemiBold,
                        ),
                        color = tint,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                }
            }
        }
    }
}

/**
 * Clean vector country badge rendered ONLY when the backend server remark explicitly identifies a country.
 * Falls back to a neutral glowing globe icon when unknown — never invents server locations.
 */
@Composable
fun CountryFlagBadge(hint: CountryHint?, size: Dp = 36.dp) {
    if (hint == null) {
        Box(
            modifier = Modifier
                .size(size)
                .clip(CircleShape)
                .background(AsamPurpleDeep.copy(alpha = 0.6f))
                .border(1.dp, AsamPurplePrimary.copy(alpha = 0.5f), CircleShape),
            contentAlignment = Alignment.Center,
        ) {
            Icon(
                imageVector = Icons.Rounded.Public,
                contentDescription = null,
                tint = AsamPurpleBright,
                modifier = Modifier.size(size * 0.58f),
            )
        }
        return
    }

    Canvas(
        modifier = Modifier
            .size(size)
            .clip(CircleShape)
            .border(1.dp, Color.White.copy(alpha = 0.28f), CircleShape),
    ) {
        val w = this.size.width
        val h = this.size.height
        when (hint) {
            CountryHint.TURKEY -> {
                drawRect(Color(0xFFE30A17))
                drawCircle(Color.White, radius = w * 0.20f, center = Offset(w * 0.44f, h * 0.5f))
                drawCircle(Color(0xFFE30A17), radius = w * 0.16f, center = Offset(w * 0.49f, h * 0.5f))
                drawCircle(Color.White, radius = w * 0.06f, center = Offset(w * 0.66f, h * 0.5f))
            }
            CountryHint.GERMANY -> {
                drawRect(Color(0xFF111111), topLeft = Offset.Zero, size = this.size.copy(height = h / 3f))
                drawRect(Color(0xFFDD0000), topLeft = Offset(0f, h / 3f), size = this.size.copy(height = h / 3f))
                drawRect(Color(0xFFFFCE00), topLeft = Offset(0f, h * 2f / 3f), size = this.size.copy(height = h / 3f))
            }
            CountryHint.FRANCE -> {
                drawRect(Color(0xFF0055A4), topLeft = Offset.Zero, size = this.size.copy(width = w / 3f))
                drawRect(Color.White, topLeft = Offset(w / 3f, 0f), size = this.size.copy(width = w / 3f))
                drawRect(Color(0xFFEF4135), topLeft = Offset(w * 2f / 3f, 0f), size = this.size.copy(width = w / 3f))
            }
            CountryHint.NETHERLANDS -> {
                drawRect(Color(0xFFAE1C28), topLeft = Offset.Zero, size = this.size.copy(height = h / 3f))
                drawRect(Color.White, topLeft = Offset(0f, h / 3f), size = this.size.copy(height = h / 3f))
                drawRect(Color(0xFF21468B), topLeft = Offset(0f, h * 2f / 3f), size = this.size.copy(height = h / 3f))
            }
            CountryHint.SINGAPORE -> {
                drawRect(Color(0xFFEF3340), topLeft = Offset.Zero, size = this.size.copy(height = h / 2f))
                drawRect(Color.White, topLeft = Offset(0f, h / 2f), size = this.size.copy(height = h / 2f))
                drawCircle(Color.White, radius = w * 0.14f, center = Offset(w * 0.34f, h * 0.28f))
                drawCircle(Color(0xFFEF3340), radius = w * 0.11f, center = Offset(w * 0.39f, h * 0.28f))
            }
            CountryHint.FINLAND -> {
                drawRect(Color.White)
                drawRect(Color(0xFF003580), topLeft = Offset(0f, h * 0.39f), size = this.size.copy(height = h * 0.22f))
                drawRect(Color(0xFF003580), topLeft = Offset(w * 0.30f, 0f), size = this.size.copy(width = w * 0.22f))
            }
            CountryHint.SWEDEN -> {
                drawRect(Color(0xFF006AA7))
                drawRect(Color(0xFFFECC00), topLeft = Offset(0f, h * 0.40f), size = this.size.copy(height = h * 0.20f))
                drawRect(Color(0xFFFECC00), topLeft = Offset(w * 0.30f, 0f), size = this.size.copy(width = w * 0.20f))
            }
            CountryHint.UAE -> {
                drawRect(Color(0xFF00732F), topLeft = Offset.Zero, size = this.size.copy(height = h / 3f))
                drawRect(Color.White, topLeft = Offset(0f, h / 3f), size = this.size.copy(height = h / 3f))
                drawRect(Color(0xFF000000), topLeft = Offset(0f, h * 2f / 3f), size = this.size.copy(height = h / 3f))
                drawRect(Color(0xFFFF0000), topLeft = Offset.Zero, size = this.size.copy(width = w * 0.28f))
            }
            CountryHint.UK, CountryHint.USA -> {
                drawRect(Color(0xFF012169))
                drawRect(Color.White, topLeft = Offset(0f, h * 0.42f), size = this.size.copy(height = h * 0.16f))
                drawRect(Color(0xFFC8102E), topLeft = Offset(0f, h * 0.45f), size = this.size.copy(height = h * 0.10f))
                drawRect(Color.White, topLeft = Offset(w * 0.42f, 0f), size = this.size.copy(width = w * 0.16f))
                drawRect(Color(0xFFC8102E), topLeft = Offset(w * 0.45f, 0f), size = this.size.copy(width = w * 0.10f))
            }
        }
    }
}

@Composable
fun SignalBars(latencyMs: Int?, reachable: Boolean, modifier: Modifier = Modifier) {
    val activeBars = when {
        !reachable || latencyMs == null -> 0
        latencyMs < 140 -> 4
        latencyMs < 280 -> 3
        latencyMs < 500 -> 2
        else -> 1
    }
    val activeColor = when {
        !reachable || latencyMs == null -> AsamTextSecondary.copy(alpha = 0.28f)
        latencyMs < 200 -> AsamPurpleBright
        latencyMs < 400 -> AsamCyanFree
        else -> AsamGold
    }
    Row(
        modifier = modifier,
        horizontalArrangement = Arrangement.spacedBy(2.5.dp),
        verticalAlignment = Alignment.Bottom,
    ) {
        for (i in 1..4) {
            Box(
                modifier = Modifier
                    .width(4.dp)
                    .height((6 + i * 4).dp)
                    .clip(RoundedCornerShape(2.dp))
                    .background(if (i <= activeBars) activeColor else AsamTextSecondary.copy(alpha = 0.24f)),
            )
        }
    }
}

@Composable
fun ScreenBackground(content: @Composable androidx.compose.foundation.layout.BoxScope.() -> Unit) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(
                Brush.verticalGradient(
                    colors = listOf(AsamBgPrimary, AsamBgSecondary, AsamBgPrimary),
                ),
            ),
        content = content,
    )
}

package com.example.ui.theme

import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Shapes
import androidx.compose.material3.darkColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.unit.dp

private val AsamDarkColorScheme = darkColorScheme(
    primary = AsamPurplePrimary,
    onPrimary = AsamTextPrimary,
    primaryContainer = AsamPurpleDeep,
    onPrimaryContainer = AsamTextPrimary,
    secondary = AsamPurpleNeon,
    onSecondary = AsamTextPrimary,
    secondaryContainer = AsamCardBgElevated,
    onSecondaryContainer = AsamTextPrimary,
    tertiary = AsamCyanFree,
    onTertiary = AsamBgPrimary,
    tertiaryContainer = AsamBlueDark,
    onTertiaryContainer = AsamCyanFree,
    background = AsamBgPrimary,
    onBackground = AsamTextPrimary,
    surface = AsamBgSecondary,
    onSurface = AsamTextPrimary,
    surfaceVariant = AsamCardBg,
    onSurfaceVariant = AsamTextSecondary,
    outline = AsamBorderSubtle,
    outlineVariant = AsamDivider,
    error = AsamError,
    onError = AsamBgPrimary,
)

private val AsamShapes = Shapes(
    small = RoundedCornerShape(12.dp),
    medium = RoundedCornerShape(16.dp),
    large = RoundedCornerShape(22.dp),
    extraLarge = RoundedCornerShape(28.dp),
)

@Composable
fun AsamPingTheme(
    isRtl: Boolean = true,
    content: @Composable () -> Unit,
) {
    val direction = if (isRtl) LayoutDirection.Rtl else LayoutDirection.Ltr
    CompositionLocalProvider(LocalLayoutDirection provides direction) {
        MaterialTheme(
            colorScheme = AsamDarkColorScheme,
            typography = AsamTypography,
            shapes = AsamShapes,
            content = content,
        )
    }
}

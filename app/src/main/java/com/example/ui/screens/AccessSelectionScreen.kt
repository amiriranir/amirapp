package com.example.ui.screens

import androidx.activity.compose.BackHandler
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
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.rounded.Wifi
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.example.ui.MainUiState
import com.example.ui.components.AmbientEnergyWaves
import com.example.ui.components.CrownBadge
import com.example.ui.components.GlassCard
import com.example.ui.components.ScreenBackground
import com.example.ui.components.TopBarHeader
import com.example.ui.theme.AsamBlueDark
import com.example.ui.theme.AsamBorderCyan
import com.example.ui.theme.AsamCyanDeep
import com.example.ui.theme.AsamCyanFree
import com.example.ui.theme.AsamPurpleDeep
import com.example.ui.theme.AsamPurpleNeon
import com.example.ui.theme.AsamPurplePrimary
import com.example.ui.theme.AsamTextPrimary
import com.example.ui.theme.AsamTextSecondary
import com.example.ui.theme.AsamVioletSecondary

@Composable
fun AccessSelectionScreen(
    state: MainUiState,
    onBack: () -> Unit,
    onSelectPremium: () -> Unit,
    onSelectFree: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val strings = state.strings
    BackHandler { onBack() }

    ScreenBackground {
        AmbientEnergyWaves()

        Column(
            modifier = modifier
                .fillMaxSize()
                .widthIn(max = 540.dp)
                .align(Alignment.TopCenter),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            TopBarHeader(
                title = strings.accessTitle,
                onBack = if (state.isAuthenticated) onBack else null,
            )

            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 20.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Spacer(modifier = Modifier.height(34.dp))

                // Premium Subscription Card
                GlassCard(
                    modifier = Modifier
                        .fillMaxWidth()
                        .shadow(
                            elevation = 18.dp,
                            shape = RoundedCornerShape(22.dp),
                            ambientColor = AsamPurpleNeon.copy(alpha = 0.45f),
                            spotColor = AsamPurpleNeon.copy(alpha = 0.55f),
                        )
                        .testTag("access_premium_card"),
                    borderColor = AsamPurpleNeon.copy(alpha = 0.8f),
                    backgroundColor = Color.Transparent,
                    cornerRadius = 22.dp,
                    onClick = onSelectPremium,
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .background(
                                Brush.linearGradient(
                                    colors = listOf(
                                        AsamPurpleDeep.copy(alpha = 0.92f),
                                        AsamVioletSecondary.copy(alpha = 0.82f),
                                        AsamPurplePrimary.copy(alpha = 0.65f),
                                    ),
                                ),
                            )
                            .padding(horizontal = 20.dp, vertical = 26.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        CrownBadge(size = 54.dp)
                        Spacer(modifier = Modifier.width(14.dp))
                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                text = strings.premiumTitle,
                                style = MaterialTheme.typography.titleLarge.copy(fontWeight = FontWeight.Bold),
                                color = AsamTextPrimary,
                            )
                            Spacer(modifier = Modifier.height(4.dp))
                            Text(
                                text = strings.premiumDesc,
                                style = MaterialTheme.typography.bodyMedium,
                                color = AsamTextPrimary.copy(alpha = 0.84f),
                            )
                        }
                        Icon(
                            imageVector = Icons.AutoMirrored.Rounded.KeyboardArrowRight,
                            contentDescription = null,
                            tint = AsamTextPrimary,
                            modifier = Modifier.size(28.dp),
                        )
                    }
                }

                if (!state.isAuthenticated && state.freeStatus.enabled) {
                    Spacer(modifier = Modifier.height(20.dp))

                    // Free Subscription Card (shown only when enabled by admin in free_admin.php)
                    GlassCard(
                        modifier = Modifier
                            .fillMaxWidth()
                            .shadow(
                                elevation = 14.dp,
                                shape = RoundedCornerShape(22.dp),
                                ambientColor = AsamCyanFree.copy(alpha = 0.35f),
                                spotColor = AsamCyanFree.copy(alpha = 0.45f),
                            )
                            .testTag("access_free_card"),
                        borderColor = AsamBorderCyan,
                        backgroundColor = Color.Transparent,
                        cornerRadius = 22.dp,
                        onClick = { if (!state.isLoadingFree) onSelectFree() },
                    ) {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .background(
                                    Brush.linearGradient(
                                        colors = listOf(
                                            AsamBlueDark.copy(alpha = 0.94f),
                                            AsamCyanDeep.copy(alpha = 0.62f),
                                        ),
                                    ),
                                )
                                .padding(horizontal = 20.dp, vertical = 26.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Box(
                                modifier = Modifier
                                    .size(54.dp)
                                    .clip(RoundedCornerShape(16.dp))
                                    .background(AsamCyanFree.copy(alpha = 0.14f)),
                                contentAlignment = Alignment.Center,
                            ) {
                                Icon(
                                    imageVector = Icons.Rounded.Wifi,
                                    contentDescription = null,
                                    tint = AsamCyanFree,
                                    modifier = Modifier.size(34.dp),
                                )
                            }
                            Spacer(modifier = Modifier.width(14.dp))
                            Column(modifier = Modifier.weight(1f)) {
                                Text(
                                    text = state.freeStatus.title.ifBlank { strings.freeTitle },
                                    style = MaterialTheme.typography.titleLarge.copy(fontWeight = FontWeight.Bold),
                                    color = AsamTextPrimary,
                                )
                                Spacer(modifier = Modifier.height(4.dp))
                                Text(
                                    text = if (state.isLoadingFree) {
                                        if (strings.isRtl) "در حال دریافت سرورهای رایگان…" else "Loading free servers…"
                                    } else {
                                        strings.freeDesc
                                    },
                                    style = MaterialTheme.typography.bodyMedium,
                                    color = AsamTextSecondary,
                                )
                            }
                            Icon(
                                imageVector = Icons.AutoMirrored.Rounded.KeyboardArrowRight,
                                contentDescription = null,
                                tint = AsamCyanFree,
                                modifier = Modifier.size(28.dp),
                            )
                        }
                    }

                    Spacer(modifier = Modifier.height(46.dp))

                    Text(
                        text = strings.accessFooter,
                        style = MaterialTheme.typography.bodyMedium,
                        color = AsamTextSecondary,
                        textAlign = TextAlign.Center,
                        modifier = Modifier.padding(horizontal = 16.dp),
                    )
                }

                Spacer(modifier = Modifier.height(24.dp))
            }
        }
    }
}

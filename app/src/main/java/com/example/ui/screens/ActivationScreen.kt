package com.example.ui.screens

import androidx.activity.compose.BackHandler
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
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
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.ContentPaste
import androidx.compose.material.icons.rounded.Key
import androidx.compose.material.icons.rounded.OpenInBrowser
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalClipboardManager
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.example.data.ActivationCodeValidator
import com.example.ui.MainUiState
import com.example.ui.components.AmbientEnergyWaves
import com.example.ui.components.CrownBadge
import com.example.ui.components.GlowingGradientButton
import com.example.ui.components.ScreenBackground
import com.example.ui.components.TopBarHeader
import com.example.ui.theme.AsamCardBg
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
fun ActivationScreen(
    state: MainUiState,
    onBack: () -> Unit,
    onCodeChanged: (String) -> Unit,
    onPasteCode: (String) -> Unit,
    onSubmit: () -> Unit,
    onGetCodeFromWebsite: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val strings = state.strings
    val clipboard = LocalClipboardManager.current
    BackHandler { onBack() }

    val transition = rememberInfiniteTransition(label = "vip_card")
    val tilt by transition.animateFloat(
        initialValue = -5.5f,
        targetValue = -2.5f,
        animationSpec = infiniteRepeatable(
            animation = tween(3200, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "card_tilt",
    )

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
                title = strings.activationTitle,
                onBack = onBack,
            )

            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    .padding(horizontal = 20.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Spacer(modifier = Modifier.height(22.dp))

                // Floating tilted glowing purple VIP membership card
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(178.dp)
                        .padding(horizontal = 14.dp)
                        .rotate(tilt)
                        .shadow(
                            elevation = 24.dp,
                            shape = RoundedCornerShape(22.dp),
                            ambientColor = AsamPurpleNeon.copy(alpha = 0.7f),
                            spotColor = AsamGold.copy(alpha = 0.45f),
                        )
                        .clip(RoundedCornerShape(22.dp))
                        .background(
                            Brush.linearGradient(
                                colors = listOf(
                                    AsamPurpleDeep,
                                    AsamVioletSecondary,
                                    AsamPurpleNeon.copy(alpha = 0.9f),
                                ),
                            ),
                        )
                        .border(
                            width = 1.5.dp,
                            brush = Brush.linearGradient(
                                colors = listOf(AsamGold.copy(alpha = 0.75f), Color.White.copy(alpha = 0.3f), AsamPurpleBright),
                            ),
                            shape = RoundedCornerShape(22.dp),
                        ),
                    contentAlignment = Alignment.Center,
                ) {
                    Column(
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.Center,
                        modifier = Modifier.padding(16.dp),
                    ) {
                        CrownBadge(size = 58.dp)
                        Spacer(modifier = Modifier.height(10.dp))
                        Text(
                            text = if (state.activationInput.isNotEmpty()) {
                                ActivationCodeValidator.formatGrouped(state.activationInput)
                            } else {
                                "XXXX-XXXX-XXXX-XXXX"
                            },
                            style = MaterialTheme.typography.titleMedium.copy(
                                fontFamily = JetBrainsMonoFamily,
                                letterSpacing = 1.4.sp,
                                fontWeight = FontWeight.Bold,
                            ),
                            color = AsamTextPrimary.copy(alpha = if (state.activationInput.isNotEmpty()) 1f else 0.72f),
                        )
                    }
                }

                Spacer(modifier = Modifier.height(34.dp))

                Text(
                    text = strings.activationSubtitle,
                    style = MaterialTheme.typography.bodyMedium,
                    color = AsamTextSecondary,
                    textAlign = TextAlign.Center,
                )

                Spacer(modifier = Modifier.height(14.dp))

                // LTR 16-char Hex Activation Code Input with Key icon & Paste button
                CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
                    OutlinedTextField(
                        value = state.activationInput,
                        onValueChange = onCodeChanged,
                        modifier = Modifier
                            .fillMaxWidth()
                            .testTag("activation_code_input"),
                        singleLine = true,
                        placeholder = {
                            Text(
                                text = "A1B2C3D4E5F60718",
                                style = MaterialTheme.typography.bodyLarge.copy(
                                    fontFamily = JetBrainsMonoFamily,
                                ),
                                color = AsamTextSecondary.copy(alpha = 0.45f),
                            )
                        },
                        textStyle = MaterialTheme.typography.titleMedium.copy(
                            fontFamily = JetBrainsMonoFamily,
                            letterSpacing = 1.2.sp,
                            color = AsamTextPrimary,
                        ),
                        leadingIcon = {
                            Icon(
                                imageVector = Icons.Rounded.Key,
                                contentDescription = null,
                                tint = AsamPurpleBright,
                            )
                        },
                        trailingIcon = {
                            IconButton(
                                onClick = {
                                    val pasted = clipboard.getText()?.text.orEmpty()
                                    onPasteCode(pasted)
                                },
                                modifier = Modifier.testTag("activation_paste_button"),
                            ) {
                                Icon(
                                    imageVector = Icons.Rounded.ContentPaste,
                                    contentDescription = "Paste",
                                    tint = AsamTextSecondary,
                                    modifier = Modifier.size(20.dp),
                                )
                            }
                        },
                        isError = state.activationError != null,
                        keyboardOptions = KeyboardOptions(
                            capitalization = KeyboardCapitalization.Characters,
                            imeAction = ImeAction.Done,
                        ),
                        keyboardActions = KeyboardActions(onDone = { onSubmit() }),
                        shape = RoundedCornerShape(16.dp),
                        colors = OutlinedTextFieldDefaults.colors(
                            focusedBorderColor = AsamPurpleNeon,
                            unfocusedBorderColor = AsamPurplePrimary.copy(alpha = 0.45f),
                            focusedContainerColor = AsamCardBg.copy(alpha = 0.9f),
                            unfocusedContainerColor = AsamCardBg.copy(alpha = 0.78f),
                            errorBorderColor = AsamError,
                            errorContainerColor = AsamCardBg.copy(alpha = 0.9f),
                            cursorColor = AsamPurpleBright,
                        ),
                    )
                }

                // Length counter
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(top = 6.dp, start = 6.dp, end = 6.dp),
                    horizontalArrangement = Arrangement.SpaceBetween,
                ) {
                    Text(
                        text = state.activationError.orEmpty(),
                        style = MaterialTheme.typography.bodySmall,
                        color = AsamError,
                        modifier = Modifier.weight(1f),
                    )
                    Text(
                        text = "${state.activationInput.length}/16",
                        style = MaterialTheme.typography.labelSmall.copy(fontFamily = JetBrainsMonoFamily),
                        color = if (state.activationInput.length == 16) AsamPurpleBright else AsamTextSecondary,
                    )
                }

                Spacer(modifier = Modifier.height(20.dp))

                if (state.isActivating) {
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(54.dp)
                            .clip(RoundedCornerShape(16.dp))
                            .background(AsamPurpleDeep.copy(alpha = 0.7f)),
                        contentAlignment = Alignment.Center,
                    ) {
                        CircularProgressIndicator(
                            color = AsamPurpleBright,
                            strokeWidth = 2.5.dp,
                            modifier = Modifier.size(26.dp),
                        )
                    }
                } else {
                    GlowingGradientButton(
                        text = strings.activationButton,
                        onClick = onSubmit,
                        enabled = state.activationInput.isNotEmpty(),
                        testTag = "activation_submit_button",
                    )
                }

                Spacer(modifier = Modifier.height(18.dp))

                Row(
                    modifier = Modifier
                        .clip(RoundedCornerShape(12.dp))
                        .testTag("activation_website_link")
                        .clickable(onClick = onGetCodeFromWebsite)
                        .padding(horizontal = 12.dp, vertical = 10.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                ) {
                    Icon(
                        imageVector = Icons.Rounded.OpenInBrowser,
                        contentDescription = null,
                        tint = AsamPurpleBright,
                        modifier = Modifier.size(18.dp),
                    )
                    Text(
                        text = strings.activationGetCode,
                        style = MaterialTheme.typography.labelLarge,
                        color = AsamPurpleBright,
                    )
                }

                Spacer(modifier = Modifier.height(24.dp))
            }
        }
    }
}

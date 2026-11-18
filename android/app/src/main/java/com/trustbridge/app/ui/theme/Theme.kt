package com.trustbridge.app.ui.theme

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Shapes
import androidx.compose.material3.Typography
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

// =====================================================================================
// TrustBridge brand: deep navy + blue = trust, teal = "money is safe", green/amber/red for status.
// =====================================================================================
val Navy = Color(0xFF0B1F4B)
val Blue = Color(0xFF1D4ED8)
val BlueLight = Color(0xFF93B4FF)
val Teal = Color(0xFF0E9F9A)
val Success = Color(0xFF15803D)
val Warning = Color(0xFFB45309)
val Danger = Color(0xFFB91C1C)

/** Header gradient used on Login, Home and Deal Created (navy -> blue -> teal). */
val BrandGradient = Brush.linearGradient(listOf(Navy, Blue, Color(0xFF0B8FB3)))

private val LightColors = lightColorScheme(
    primary = Blue,
    onPrimary = Color.White,
    primaryContainer = Color(0xFFDCE6FF),
    onPrimaryContainer = Color(0xFF0B2A80),
    secondary = Teal,
    onSecondary = Color.White,
    secondaryContainer = Color(0xFFD5F5F2),
    onSecondaryContainer = Color(0xFF00413E),
    tertiary = Color(0xFF7C3AED),
    background = Color(0xFFF3F5FA),
    onBackground = Color(0xFF0F172A),
    surface = Color(0xFFF3F5FA),
    onSurface = Color(0xFF0F172A),
    onSurfaceVariant = Color(0xFF5B6478),
    // Cards use surfaceContainerHighest: white cards on the light grey background.
    surfaceContainerLowest = Color.White,
    surfaceContainerLow = Color.White,
    surfaceContainer = Color.White,
    surfaceContainerHigh = Color.White,
    surfaceContainerHighest = Color.White,
    surfaceVariant = Color(0xFFE8ECF4),
    outline = Color(0xFF94A0B8),
    outlineVariant = Color(0xFFE1E6EF),
    error = Danger,
)

private val DarkColors = darkColorScheme(
    primary = BlueLight,
    onPrimary = Color(0xFF0B2A80),
    primaryContainer = Color(0xFF1E3A8A),
    onPrimaryContainer = Color(0xFFDCE6FF),
    secondary = Color(0xFF5EEAD4),
    onSecondary = Color(0xFF00332F),
    secondaryContainer = Color(0xFF0F4C49),
    onSecondaryContainer = Color(0xFFD5F5F2),
    background = Color(0xFF0B1220),
    surface = Color(0xFF0B1220),
    surfaceContainerLowest = Color(0xFF111A2E),
    surfaceContainerLow = Color(0xFF111A2E),
    surfaceContainer = Color(0xFF141E33),
    surfaceContainerHigh = Color(0xFF162138),
    surfaceContainerHighest = Color(0xFF18243C),
    surfaceVariant = Color(0xFF1E2A44),
    outlineVariant = Color(0xFF263350),
    error = Color(0xFFF87171),
)

/** Rounder corners than the Material default: friendlier, more "app-like". */
private val AppShapes = Shapes(
    extraSmall = RoundedCornerShape(8.dp),
    small = RoundedCornerShape(12.dp),
    medium = RoundedCornerShape(18.dp),
    large = RoundedCornerShape(24.dp),
    extraLarge = RoundedCornerShape(32.dp),
)

/** Same font as before (system font), but bolder headings so screens have a clear hierarchy. */
private val AppTypography = Typography().run {
    copy(
        headlineLarge = headlineLarge.copy(fontWeight = FontWeight.Bold),
        headlineMedium = headlineMedium.copy(fontWeight = FontWeight.Bold),
        headlineSmall = headlineSmall.copy(fontWeight = FontWeight.Bold, fontSize = 24.sp),
        titleLarge = titleLarge.copy(fontWeight = FontWeight.Bold),
        titleMedium = titleMedium.copy(fontWeight = FontWeight.SemiBold),
        titleSmall = titleSmall.copy(fontWeight = FontWeight.SemiBold),
        labelLarge = labelLarge.copy(fontWeight = FontWeight.SemiBold),
    )
}

@Composable
fun TrustBridgeTheme(content: @Composable () -> Unit) {
    MaterialTheme(
        colorScheme = if (isSystemInDarkTheme()) DarkColors else LightColors,
        shapes = AppShapes,
        typography = AppTypography,
        content = content,
    )
}

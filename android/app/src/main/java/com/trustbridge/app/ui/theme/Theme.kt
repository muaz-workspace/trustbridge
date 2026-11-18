package com.trustbridge.app.ui.theme

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Shapes
import androidx.compose.material3.Typography
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import com.trustbridge.app.R
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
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
val TealText = Color(0xFF0B7C78)
val Success = Color(0xFF15803D)
val Warning = Color(0xFFB45309)
val Danger = Color(0xFFB91C1C)

/** Teal for text and icons on the current background: darker in light mode, lighter in dark mode. */
@Composable
fun tealText(): Color = if (isSystemInDarkTheme()) Color(0xFF5EEAD4) else TealText

/** Teal for lines, borders and fills on the current background. */
@Composable
fun tealLine(): Color = if (isSystemInDarkTheme()) Color(0xFF2DD4BF) else Teal

/** Green for success text, icons and fills: lighter in dark mode so it stays readable. */
@Composable
fun successColor(): Color = if (isSystemInDarkTheme()) Color(0xFF4ADE80) else Success

/** Amber for warning text, icons and fills: lighter in dark mode so it stays readable. */
@Composable
fun warningColor(): Color = if (isSystemInDarkTheme()) Color(0xFFFBBF24) else Warning

/** Red for error text, icons and fills: lighter in dark mode so it stays readable. */
@Composable
fun dangerColor(): Color = if (isSystemInDarkTheme()) Color(0xFFF87171) else Danger

/** IBM Plex Sans (bundled in res/font, licence in assets/licenses), weights 400/500/600/700. */
val PlexSans = FontFamily(
    Font(R.font.ibm_plex_sans_regular, FontWeight.Normal),
    Font(R.font.ibm_plex_sans_medium, FontWeight.Medium),
    Font(R.font.ibm_plex_sans_semibold, FontWeight.SemiBold),
    Font(R.font.ibm_plex_sans_bold, FontWeight.Bold),
)

/** Header gradient used on Login, Home and Deal Created (navy -> blue -> teal). */
val BrandGradient = Brush.linearGradient(listOf(Navy, Blue, Color(0xFF0B8FB3)))

private val LightColors = lightColorScheme(
    primary = Blue,
    onPrimary = Color.White,
    primaryContainer = Color(0xFFDCE6FF),
    onPrimaryContainer = Color(0xFF0B2A80),
    secondary = Teal,
    onSecondary = Color.White,
    secondaryContainer = Color(0xFFDCE6FF),
    onSecondaryContainer = Color(0xFF0B2A80),
    tertiary = Color(0xFF7C3AED),
    background = Color(0xFFF4F5F7),
    onBackground = Color(0xFF0F172A),
    surface = Color(0xFFF4F5F7),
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
    outlineVariant = Color(0xFFE2E5EB),
    error = Danger,
)

private val DarkColors = darkColorScheme(
    primary = BlueLight,
    onPrimary = Color(0xFF0B2A80),
    primaryContainer = Color(0xFF1E3A8A),
    onPrimaryContainer = Color(0xFFDCE6FF),
    secondary = Color(0xFF5EEAD4),
    onSecondary = Color(0xFF00332F),
    secondaryContainer = Color(0xFF1E3A8A),
    onSecondaryContainer = Color(0xFFDCE6FF),
    background = Color(0xFF0D1117),
    onBackground = Color(0xFFE6EAF2),
    surface = Color(0xFF0D1117),
    onSurface = Color(0xFFE6EAF2),
    surfaceContainerLowest = Color(0xFF161B24),
    surfaceContainerLow = Color(0xFF161B24),
    surfaceContainer = Color(0xFF161B24),
    surfaceContainerHigh = Color(0xFF161B24),
    surfaceContainerHighest = Color(0xFF161B24),
    surfaceVariant = Color(0xFF1C2230),
    onSurfaceVariant = Color(0xFF98A2B3),
    outline = Color(0xFF6B7280),
    outlineVariant = Color(0xFF2A3140),
    error = Color(0xFFF87171),
)

/** Small corners: 6 tags, 8 buttons and fields, 12 cards, 16 dialogs and sheets. */
private val AppShapes = Shapes(
    extraSmall = RoundedCornerShape(6.dp),
    small = RoundedCornerShape(8.dp),
    medium = RoundedCornerShape(12.dp),
    large = RoundedCornerShape(16.dp),
    extraLarge = RoundedCornerShape(16.dp),
)

/** IBM Plex Sans on every text style; headings stay bold so screens have a clear hierarchy. */
private val AppTypography = Typography().run {
    copy(
        displayLarge = displayLarge.copy(fontFamily = PlexSans),
        displayMedium = displayMedium.copy(fontFamily = PlexSans),
        displaySmall = displaySmall.copy(fontFamily = PlexSans),
        headlineLarge = headlineLarge.copy(fontFamily = PlexSans, fontWeight = FontWeight.Bold),
        headlineMedium = headlineMedium.copy(fontFamily = PlexSans, fontWeight = FontWeight.Bold),
        headlineSmall = headlineSmall.copy(fontFamily = PlexSans, fontWeight = FontWeight.Bold, fontSize = 24.sp),
        titleLarge = titleLarge.copy(fontFamily = PlexSans, fontWeight = FontWeight.Bold),
        titleMedium = titleMedium.copy(fontFamily = PlexSans, fontWeight = FontWeight.SemiBold),
        titleSmall = titleSmall.copy(fontFamily = PlexSans, fontWeight = FontWeight.SemiBold),
        bodyLarge = bodyLarge.copy(fontFamily = PlexSans),
        bodyMedium = bodyMedium.copy(fontFamily = PlexSans),
        bodySmall = bodySmall.copy(fontFamily = PlexSans),
        labelLarge = labelLarge.copy(fontFamily = PlexSans, fontWeight = FontWeight.SemiBold),
        labelMedium = labelMedium.copy(fontFamily = PlexSans),
        labelSmall = labelSmall.copy(fontFamily = PlexSans),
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

package com.trustbridge.app.ui.components

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.windowInsetsTopHeight
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.statusBars
import androidx.compose.runtime.getValue
import androidx.compose.ui.draw.alpha
import androidx.compose.foundation.layout.offset
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Check
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.VerifiedUser
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.trustbridge.app.ui.theme.BrandGradient

/**
 * Navy-to-teal header with rounded bottom corners. Draws behind the status bar (edge-to-edge),
 * so put it at the very top of a screen. Text inside should be white.
 */
@Composable
fun GradientHeader(modifier: Modifier = Modifier, bottomPadding: Int = 24, content: @Composable ColumnScope.() -> Unit) {
    LightStatusBarIcons()
    Column(
        modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(bottomStart = 32.dp, bottomEnd = 32.dp))
            .background(BrandGradient)
            .statusBarsPadding()
            .padding(start = 20.dp, end = 20.dp, top = 12.dp, bottom = bottomPadding.dp),
        content = content,
    )
}

/**
 * White clock / battery icons while a screen with a dark header is shown.
 * We count how many such screens are on screen: when you go from Login (dark header) to Home (dark header),
 * Home starts before Login is removed, so a simple "restore when removed" would wrongly switch back.
 */
private var darkHeaderScreens = 0

@Composable
fun LightStatusBarIcons() {
    val view = androidx.compose.ui.platform.LocalView.current
    val activity = androidx.activity.compose.LocalActivity.current
    val darkTheme = androidx.compose.foundation.isSystemInDarkTheme()
    if (view.isInEditMode || activity == null) return
    androidx.compose.runtime.DisposableEffect(Unit) {
        val controller = androidx.core.view.WindowCompat.getInsetsController(activity.window, view)
        darkHeaderScreens++
        controller.isAppearanceLightStatusBars = false // false = white icons
        onDispose {
            darkHeaderScreens--
            // Normal screens: dark icons on the light theme, white icons on the dark theme
            if (darkHeaderScreens == 0) controller.isAppearanceLightStatusBars = !darkTheme
        }
    }
}

/** White shield with a tick on a translucent circle: the app's logo for dark (gradient) backgrounds. */
@Composable
fun BrandLogo(size: Int = 44) {
    Box(
        Modifier.size(size.dp).background(Color.White.copy(alpha = 0.16f), CircleShape),
        contentAlignment = Alignment.Center,
    ) {
        Icon(Icons.Filled.VerifiedUser, contentDescription = null, tint = Color.White, modifier = Modifier.size((size * 0.56f).dp))
    }
}

/** Small rounded label, e.g. "✓ Verified" on the header. */
@Composable
fun Pill(text: String, icon: ImageVector? = null, color: Color = Color.White, background: Color = Color.White.copy(alpha = 0.16f)) {
    Row(
        Modifier.background(background, RoundedCornerShape(50)).padding(horizontal = 10.dp, vertical = 5.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (icon != null) {
            Icon(icon, null, tint = color, modifier = Modifier.size(14.dp))
            Spacer(Modifier.width(4.dp))
        }
        Text(text, color = color, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold)
    }
}

/** A number with a label, on the gradient header (e.g. "RM3,800 · held for you"). */
@Composable
fun HeaderStat(value: String, label: String, modifier: Modifier = Modifier) {
    Column(
        modifier.background(Color.White.copy(alpha = 0.12f), RoundedCornerShape(16.dp)).padding(horizontal = 12.dp, vertical = 10.dp),
        verticalArrangement = Arrangement.spacedBy(2.dp),
    ) {
        Text(value, color = Color.White, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, maxLines = 1)
        Text(label, color = Color.White.copy(alpha = 0.78f), style = MaterialTheme.typography.labelSmall, maxLines = 1)
    }
}

/** Coloured round icon, used in list rows and action tiles. */
@Composable
fun IconBubble(icon: ImageVector, tint: Color, size: Int = 40) {
    Box(Modifier.size(size.dp).background(tint.copy(alpha = 0.12f), CircleShape), contentAlignment = Alignment.Center) {
        Icon(icon, null, tint = tint, modifier = Modifier.size((size * 0.55f).dp))
    }
}

/** "My deals", "Needs your action" ... with an optional count badge. */
@Composable
fun SectionTitle(title: String, count: Int? = null, modifier: Modifier = Modifier) {
    Row(modifier, verticalAlignment = Alignment.CenterVertically) {
        Text(title, style = MaterialTheme.typography.titleLarge)
        if (count != null && count > 0) {
            Spacer(Modifier.width(8.dp))
            Box(
                Modifier.background(MaterialTheme.colorScheme.primary, CircleShape).padding(horizontal = 8.dp, vertical = 2.dp),
                contentAlignment = Alignment.Center,
            ) {
                Text("$count", color = MaterialTheme.colorScheme.onPrimary, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.Bold)
            }
        }
    }
}

/** White back arrow + screen title, for the top of a [GradientHeader]. */
@Composable
fun HeaderBackRow(title: String, onBack: () -> Unit) {
    Row(Modifier.offset(x = (-12).dp), verticalAlignment = Alignment.CenterVertically) {
        androidx.compose.material3.IconButton(onClick = onBack) {
            Icon(androidx.compose.material.icons.Icons.AutoMirrored.Filled.ArrowBack, "Back", tint = Color.White)
        }
        Text(title, color = Color.White, style = MaterialTheme.typography.titleLarge)
    }
}

/** Avatar with a white ring, for the gradient headers (Profile, Trust profile). */
@Composable
fun RingedAvatar(name: String, url: String?, size: Int = 96) {
    Box(Modifier.background(Color.White, CircleShape).padding(3.dp)) {
        Avatar(name, url, size = size)
    }
}

/** Numbered circle for step-by-step forms; shows a tick when [done]. */
@Composable
fun StepBadge(number: Int, done: Boolean) {
    val color = if (done) com.trustbridge.app.ui.theme.Success else MaterialTheme.colorScheme.primary
    Box(Modifier.size(28.dp).background(color, CircleShape), contentAlignment = Alignment.Center) {
        if (done) Icon(androidx.compose.material.icons.Icons.Filled.Check, "Done", tint = Color.White, modifier = Modifier.size(16.dp))
        else Text("$number", color = Color.White, style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.Bold)
    }
}

/**
 * When a screen with a gradient header is scrolled, the header goes up and the white status-bar icons
 * would sit on a light background. This strip behind the status bar fades in once [scroll] has moved.
 * Put it as the LAST child of the screen (so it is drawn on top).
 */
@Composable
fun StatusBarScrim(scroll: androidx.compose.foundation.ScrollState) {
    val alpha by androidx.compose.animation.core.animateFloatAsState(if (scroll.value > 0) 1f else 0f, label = "scrim")
    Box(
        Modifier.fillMaxWidth()
            .windowInsetsTopHeight(WindowInsets.statusBars)
            .alpha(alpha)
            .background(BrandGradient),
    )
}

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
import com.trustbridge.app.ui.theme.Danger
import com.trustbridge.app.ui.theme.Navy
import com.trustbridge.app.ui.theme.Warning
import com.trustbridge.app.ui.theme.tealLine
import com.trustbridge.app.ui.theme.tealText
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.height
import androidx.compose.material3.Surface
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.isSpecified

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

/** "My deals", "Needs your action" ... with an optional count shown as muted text next to it. */
@Composable
fun SectionTitle(title: String, count: Int? = null, modifier: Modifier = Modifier) {
    Row(modifier, verticalAlignment = Alignment.CenterVertically) {
        Text(title, style = MaterialTheme.typography.titleLarge)
        if (count != null && count > 0) {
            Spacer(Modifier.width(8.dp))
            Text("$count", color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.titleMedium)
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
    val color = if (done) com.trustbridge.app.ui.theme.successColor() else MaterialTheme.colorScheme.primary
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

// ---- Flat components of the redesign (Tasks 3-7 use these) ----

/** The app mark: a navy rounded square with a white shield and tick. */
@Composable
fun BrandMark(size: Int = 32) {
    // Navy is almost invisible on the dark page colour, so dark mode uses a lighter navy-blue.
    val tile = if (isSystemInDarkTheme()) Color(0xFF1E3A8A) else Navy
    Box(
        Modifier.size(size.dp).background(tile, RoundedCornerShape(8.dp)),
        contentAlignment = Alignment.Center,
    ) {
        Icon(Icons.Filled.VerifiedUser, contentDescription = null, tint = Color.White, modifier = Modifier.size((size * 0.6f).dp))
    }
}

/** Plain screen title on the page background: optional back arrow, title, optional muted subtitle. */
@Composable
fun ScreenHeader(title: String, onBack: (() -> Unit)? = null, subtitle: String? = null) {
    Row(Modifier.fillMaxWidth().statusBarsPadding().padding(horizontal = 8.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
        if (onBack != null) {
            androidx.compose.material3.IconButton(onClick = onBack) {
                Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back", tint = MaterialTheme.colorScheme.onSurface)
            }
        } else {
            Spacer(Modifier.width(12.dp))
        }
        Column {
            Text(title, style = MaterialTheme.typography.titleLarge, color = MaterialTheme.colorScheme.onSurface)
            if (subtitle != null) {
                Text(subtitle, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
    }
}

/**
 * An amount like "RM 3,800.00". One Text with two styles: "RM" is smaller (72% of the number) and muted,
 * the number uses tabular figures ("tnum") so digits line up in a column. It never wraps.
 */
@Composable
fun MoneyText(
    amount: String,
    style: TextStyle = MaterialTheme.typography.titleMedium,
    color: Color = Color.Unspecified,
) {
    val muted = MaterialTheme.colorScheme.onSurfaceVariant
    val small: TextUnit = if (style.fontSize.isSpecified) style.fontSize * 0.72f else TextUnit.Unspecified
    Text(
        text = buildAnnotatedString {
            withStyle(SpanStyle(fontSize = small, color = muted)) { append("RM ") }
            append(moneyNumber(amount))
        },
        style = style.copy(fontFeatureSettings = "tnum"),
        color = color,
        maxLines = 1,
        softWrap = false,
        overflow = TextOverflow.Clip,
    )
}

/**
 * The money path: one row per stage, label on the left, amount on the right, and a vertical line
 * with a 10dp dot per stage on the far left. Each row draws its own piece of the line with a Canvas:
 * from the top of the row down to its dot (only if it is not the first row) and from its dot down to
 * the bottom of the row (only if it is not the last row). So the line only runs between dots.
 */
@Composable
fun MoneyPath(stages: List<MoneyStage>, modifier: Modifier = Modifier) {
    val teal = tealLine()
    val lineColor = MaterialTheme.colorScheme.outlineVariant
    val hollowColor = MaterialTheme.colorScheme.outline
    val dark = isSystemInDarkTheme()
    val doneColor = if (dark) MaterialTheme.colorScheme.onSurface else Navy
    // Warning / Danger are too dim on the dark page, so dark mode uses brighter versions.
    val actionColor = if (dark) Color(0xFFFBBF24) else Warning
    val problemColor = if (dark) Color(0xFFF87171) else Danger
    Column(modifier) {
        stages.forEachIndexed { index, stage ->
            val first = index == 0
            val last = index == stages.lastIndex
            val dotColor = when (stage.kind) {
                StageKind.HELD -> teal
                StageKind.ACTION -> actionColor
                StageKind.DONE -> doneColor
                StageKind.PROBLEM -> problemColor
                StageKind.TODO -> Color.Transparent
            }
            // The line below a HELD dot is teal; every other piece of line is the neutral outline colour.
            val below = if (stage.kind == StageKind.HELD) teal else lineColor
            val above = if (!first && stages[index - 1].kind == StageKind.HELD) teal else lineColor
            val labelColor = if (stage.kind == StageKind.HELD) tealText() else MaterialTheme.colorScheme.onSurface
            Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min)) {
                Canvas(Modifier.width(10.dp).fillMaxHeight()) {
                    val x = size.width / 2
                    val dotY = 10.dp.toPx() // centre of the dot, level with the first line of the label
                    if (!first) drawLine(above, Offset(x, 0f), Offset(x, dotY), strokeWidth = 1.5.dp.toPx())
                    if (!last) drawLine(below, Offset(x, dotY), Offset(x, size.height), strokeWidth = 1.5.dp.toPx())
                    if (stage.kind == StageKind.TODO) {
                        drawCircle(hollowColor, radius = 4.25.dp.toPx(), center = Offset(x, dotY), style = Stroke(1.5.dp.toPx()))
                    } else {
                        drawCircle(dotColor, radius = 5.dp.toPx(), center = Offset(x, dotY))
                    }
                }
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f).padding(bottom = if (last) 0.dp else 16.dp)) {
                    Text(stage.label, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium, color = labelColor)
                    if (stage.note != null) {
                        Text(stage.note, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
                Spacer(Modifier.width(12.dp))
                MoneyText(stage.amount, style = MaterialTheme.typography.titleMedium)
            }
        }
    }
}

/** Small status label: 6dp corners, 12% tint of [color] behind coloured text, no dot. */
@Composable
fun StatusTag(text: String, color: Color) {
    Text(
        text,
        color = color,
        style = MaterialTheme.typography.labelMedium,
        fontWeight = FontWeight.SemiBold,
        maxLines = 1,
        modifier = Modifier.background(color.copy(alpha = 0.12f), RoundedCornerShape(6.dp)).padding(horizontal = 8.dp, vertical = 3.dp),
    )
}

/** Flat card: surface colour, 1dp outline, 12dp corners, no shadow. */
@Composable
fun OutlinedCard(modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) {
    Surface(
        modifier = modifier,
        shape = RoundedCornerShape(12.dp),
        color = MaterialTheme.colorScheme.surfaceContainerHighest,
        border = BorderStroke(1.dp, MaterialTheme.colorScheme.outlineVariant),
        shadowElevation = 0.dp,
        tonalElevation = 0.dp,
    ) {
        Column(content = content)
    }
}

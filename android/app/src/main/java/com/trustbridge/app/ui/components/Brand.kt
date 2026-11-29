package com.trustbridge.app.ui.components

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.runtime.getValue
import androidx.compose.ui.draw.alpha
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Check
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.VerifiedUser
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.trustbridge.app.ui.theme.dangerColor
import com.trustbridge.app.ui.theme.Navy
import com.trustbridge.app.ui.theme.successColor
import com.trustbridge.app.ui.theme.warningColor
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

/** Numbered circle for step-by-step forms; shows a tick when [done]. */
@Composable
fun StepBadge(number: Int, done: Boolean) {
    val color = if (done) successColor() else MaterialTheme.colorScheme.primary
    Box(Modifier.size(28.dp).background(color, CircleShape), contentAlignment = Alignment.Center) {
        // Dark tick on the green fill, onPrimary number on the blue fill: both stay readable in dark mode.
        if (done) Icon(Icons.Filled.Check, "Done", tint = MaterialTheme.colorScheme.surface, modifier = Modifier.size(16.dp))
        else Text("$number", color = MaterialTheme.colorScheme.onPrimary, style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.Bold)
    }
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
/**
 * Top of the full-page screens without a top bar (Login, Register, How TrustBridge works):
 * a Back button (or the same space when there is nowhere to go back to), then the logo and name.
 */
@Composable
fun BrandHeader(onBack: (() -> Unit)?) {
    if (onBack != null) {
        IconButton(onClick = onBack, modifier = Modifier.offset(x = (-12).dp)) {
            Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back", tint = MaterialTheme.colorScheme.onSurface)
        }
    } else {
        Spacer(Modifier.height(24.dp))
    }
    // Navy on the light page, onSurface on the dark page
    Row(verticalAlignment = Alignment.CenterVertically) {
        BrandMark(40)
        Spacer(Modifier.width(12.dp))
        Text(
            "TrustBridge",
            style = MaterialTheme.typography.titleLarge,
            color = if (isSystemInDarkTheme()) MaterialTheme.colorScheme.onSurface else Navy,
        )
    }
}

@Composable
fun ScreenHeader(title: String, onBack: (() -> Unit)? = null, subtitle: String? = null) {
    Row(Modifier.fillMaxWidth().statusBarsPadding().padding(horizontal = 8.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
        if (onBack != null) {
            IconButton(onClick = onBack) {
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
    val doneColor = if (isSystemInDarkTheme()) MaterialTheme.colorScheme.onSurface else Navy
    // The helpers pick brighter amber / red in dark mode.
    val actionColor = warningColor()
    val problemColor = dangerColor()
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
                if (stage.amount != null) {
                    Spacer(Modifier.width(12.dp))
                    MoneyText(stage.amount, style = MaterialTheme.typography.titleMedium)
                }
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

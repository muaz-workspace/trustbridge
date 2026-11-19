package com.trustbridge.app.ui.auth

import androidx.compose.foundation.Canvas
import androidx.compose.material3.MaterialTheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.DrawScope
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import com.trustbridge.app.ui.theme.tealLine

/**
 * Flat pictures for the Login banner, drawn with Canvas (no image files). They use the theme colours,
 * so they follow dark mode by themselves. Every shape is placed on a 100 x 100 grid, scaled to the size given.
 * Teal is used only where the picture means "money held" or "verified" (same rule as the rest of the app).
 */
@Composable
fun BannerArt(slide: Int, description: String, modifier: Modifier = Modifier) {
    val colors = ArtColors(
        paper = MaterialTheme.colorScheme.surface,
        ink = MaterialTheme.colorScheme.primary,
        soft = MaterialTheme.colorScheme.primary.copy(alpha = 0.18f),
        teal = tealLine(),
    )
    Canvas(modifier.semantics { contentDescription = description }) {
        when (slide) {
            0 -> moneyHeld(colors)
            1 -> verifiedCard(colors)
            2 -> refundParcel(colors)
            else -> fairScale(colors)
        }
    }
}

private class ArtColors(val paper: Color, val ink: Color, val soft: Color, val teal: Color)

// ---- helpers: grid units (0-100) -> pixels ----
private fun DrawScope.u(v: Float) = v * size.minDimension / 100f
private fun DrawScope.p(x: Float, y: Float) = Offset(u(x), u(y))
private fun DrawScope.box(x1: Float, y1: Float, x2: Float, y2: Float) = Size(u(x2 - x1), u(y2 - y1))
private fun DrawScope.line(width: Float) = Stroke(u(width), cap = StrokeCap.Round, join = StrokeJoin.Round)

private fun DrawScope.card(x1: Float, y1: Float, x2: Float, y2: Float, radius: Float, fill: Color, outline: Color) {
    drawRoundRect(fill, p(x1, y1), box(x1, y1, x2, y2), CornerRadius(u(radius)))
    drawRoundRect(outline, p(x1, y1), box(x1, y1, x2, y2), CornerRadius(u(radius)), style = line(2.5f))
}

/** Slide 1: a phone with a lock on the screen and a stack of coins (the money is held). */
private fun DrawScope.moneyHeld(c: ArtColors) {
    card(20f, 6f, 62f, 94f, 7f, c.paper, c.ink)
    drawLine(c.ink, p(36f, 13f), p(46f, 13f), u(2.5f), cap = StrokeCap.Round)                  // speaker
    drawArc(c.teal, 180f, 180f, false, p(33f, 32f), box(33f, 32f, 49f, 52f), style = line(4f)) // shackle
    drawRoundRect(c.teal, p(29f, 42f), box(29f, 42f, 53f, 64f), CornerRadius(u(3f)))           // lock body
    drawCircle(c.paper, u(2.8f), p(41f, 51f))                                                    // keyhole
    drawLine(c.paper, p(41f, 51f), p(41f, 57f), u(2.2f), cap = StrokeCap.Round)
    for ((i, y) in listOf(80f, 72f, 64f).withIndex()) {                                          // coins, bottom first
        drawOval(c.teal, p(56f, y), box(56f, y, 90f, y + 12f))
        drawOval(c.paper, p(56f, y), box(56f, y, 90f, y + 12f), style = Stroke(u(1.8f)))
        if (i == 2) drawOval(c.paper, p(65f, y + 3.5f), box(65f, y + 3.5f, 81f, y + 8.5f), style = Stroke(u(1.4f)))
    }
}

/** Slide 2: an IC card with a face and text lines, and a round tick badge (the user is verified). */
private fun DrawScope.verifiedCard(c: ArtColors) {
    card(6f, 20f, 86f, 76f, 7f, c.paper, c.ink)
    drawCircle(c.soft, u(11f), p(27f, 47f))                                                       // photo
    drawCircle(c.ink, u(4.5f), p(27f, 43f))                                                       // head
    drawArc(c.ink, 180f, 180f, true, p(18f, 49f), box(18f, 49f, 36f, 63f))                        // shoulders
    for ((y, end) in listOf(38f to 76f, 48f to 70f, 58f to 62f)) {                                // text lines
        drawRoundRect(c.ink.copy(alpha = 0.35f), p(45f, y), box(45f, y, end, y + 4.5f), CornerRadius(u(2.2f)))
    }
    drawCircle(c.teal, u(14f), p(80f, 74f))                                                       // badge
    drawCircle(c.paper, u(14f), p(80f, 74f), style = Stroke(u(3f)))
    val tick = Path().apply { moveTo(u(73f), u(74.5f)); lineTo(u(78.5f), u(80f)); lineTo(u(88f), u(68.5f)) }
    drawPath(tick, c.paper, style = line(4f))
}

/** Slide 3: a parcel with a round arrow going back (not shipped -> the money goes back to the buyer). */
private fun DrawScope.refundParcel(c: ArtColors) {
    val top = Path().apply { moveTo(u(14f), u(48f)); lineTo(u(24f), u(36f)); lineTo(u(66f), u(36f)); lineTo(u(56f), u(48f)); close() }
    drawPath(top, c.paper)
    drawPath(top, c.ink, style = line(2.5f))
    val side = Path().apply { moveTo(u(56f), u(48f)); lineTo(u(66f), u(36f)); lineTo(u(66f), u(80f)); lineTo(u(56f), u(92f)); close() }
    drawPath(side, c.soft)
    drawPath(side, c.ink, style = line(2.5f))
    card(14f, 48f, 56f, 92f, 1.5f, c.paper, c.ink)                                                // front
    drawRect(c.ink.copy(alpha = 0.35f), p(31f, 48f), box(31f, 48f, 39f, 92f))                    // tape
    // Round arrow (centre 76,26, radius 17): from the left, over the top, round to the bottom.
    drawArc(c.ink, 180f, 270f, false, p(59f, 9f), box(59f, 9f, 93f, 43f), style = line(4.5f))
    val head = Path().apply { moveTo(u(68f), u(43f)); lineTo(u(78f), u(36f)); lineTo(u(78f), u(50f)); close() }
    drawPath(head, c.ink)
}

/** Slide 4: a balance scale (an admin weighs both sides' evidence). */
private fun DrawScope.fairScale(c: ArtColors) {
    drawRoundRect(c.ink, p(30f, 84f), box(30f, 84f, 70f, 92f), CornerRadius(u(3f)))              // base
    drawRect(c.ink, p(47.5f, 22f), box(47.5f, 22f, 52.5f, 86f))                                   // post
    drawRoundRect(c.ink, p(12f, 24f), box(12f, 24f, 88f, 29f), CornerRadius(u(2.5f)))             // beam
    drawCircle(c.ink, u(5f), p(50f, 20f))                                                         // top knob
    for (x in listOf(22f, 78f)) {
        drawLine(c.ink, p(x, 29f), p(x - 11f, 58f), u(1.8f))                                      // strings
        drawLine(c.ink, p(x, 29f), p(x + 11f, 58f), u(1.8f))
        drawArc(c.paper, 0f, 180f, false, p(x - 14f, 46f), box(x - 14f, 46f, x + 14f, 70f))      // pan
        drawArc(c.ink, 0f, 180f, false, p(x - 14f, 46f), box(x - 14f, 46f, x + 14f, 70f), style = line(2.5f))
        drawLine(c.ink, p(x - 14f, 58f), p(x + 14f, 58f), u(2.5f), cap = StrokeCap.Round)
    }
}

package com.trustbridge.app.ui.deals

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.PriorityHigh
import androidx.compose.material.icons.filled.Timer
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.produceState
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.theme.dangerColor
import com.trustbridge.app.ui.theme.tealLine
import com.trustbridge.app.ui.theme.warningColor
import kotlinx.coroutines.delay
import java.time.Duration
import java.time.Instant
import java.time.OffsetDateTime

// =====================================================================================
// Logic (plain Kotlin, unit-tested in DealProgressTest)
// =====================================================================================

enum class StepState { DONE, CURRENT, TODO, PROBLEM, STOPPED }

data class ProgressStep(val label: String, val state: StepState)

private val STEP_LABELS = listOf("Created", "Joined", "Paid", "Shipped", "Completed")

/**
 * The 5 steps of a normal deal, coloured by how far this deal got.
 * DISPUTED: the last step becomes a red "Disputed". RETURN_REQUESTED / RETURN_SHIPPED: a red "Item returning".
 * REFUNDED / CANCELLED: the steps stop where the deal stopped, followed by "Refunded" / "Cancelled".
 */
fun progressSteps(deal: DealDto): List<ProgressStep> {
    // How many steps are finished
    val done = when (deal.status) {
        "PENDING_ACCEPTANCE" -> 1
        "AWAITING_PAYMENT", "PAYMENT_PENDING" -> 2
        "FUNDS_HELD" -> 3
        "SHIPPED", "DISPUTED", "RETURN_REQUESTED", "RETURN_SHIPPED" -> 4
        "COMPLETED" -> 5
        // Ended early: use the timestamps to see how far it got
        else -> when {
            deal.shippedAt != null -> 4
            deal.paidAt != null -> 3
            deal.acceptedAt != null -> 2
            else -> 1
        }
    }

    return when (deal.status) {
        "REFUNDED", "CANCELLED" ->
            STEP_LABELS.take(done).map { ProgressStep(it, StepState.DONE) } +
                ProgressStep(if (deal.status == "REFUNDED") "Refunded" else "Cancelled", StepState.STOPPED)
        "DISPUTED" ->
            STEP_LABELS.take(done).map { ProgressStep(it, StepState.DONE) } + ProgressStep("Disputed", StepState.PROBLEM)
        "RETURN_REQUESTED", "RETURN_SHIPPED" ->
            STEP_LABELS.take(done).map { ProgressStep(it, StepState.DONE) } + ProgressStep("Item returning", StepState.PROBLEM)
        else -> STEP_LABELS.mapIndexed { i, label ->
            ProgressStep(label, if (i < done) StepState.DONE else if (i == done) StepState.CURRENT else StepState.TODO)
        }
    }
}

/** The deadline running right now: from [start] to [end]. */
data class Deadline(val title: String, val explanation: String, val start: Instant?, val end: Instant)

fun parseInstant(iso: String?): Instant? = iso?.let { runCatching { OffsetDateTime.parse(it).toInstant() }.getOrNull() }

/**
 * FUNDS_HELD: seller must ship (else auto-refund). SHIPPED: buyer's inspection (else auto-release).
 * RETURN_REQUESTED: buyer must send the item back (else auto-release). RETURN_SHIPPED: seller checks it (else auto-refund).
 */
fun currentDeadline(deal: DealDto): Deadline? {
    val seller = deal.myRole == "seller"
    return when (deal.status) {
        "FUNDS_HELD" -> parseInstant(deal.shipBy)?.let { end ->
            Deadline(
                title = if (seller) "Time left to ship" else "Seller must ship within",
                explanation = if (seller) "If you do not ship in time, the buyer is refunded automatically."
                else "If the seller does not ship in time, you get a full refund automatically.",
                start = parseInstant(deal.paidAt), end = end,
            )
        }
        "SHIPPED" -> parseInstant(deal.autoReleaseAt)?.let { end ->
            Deadline(
                title = if (seller) "Payment released to you in" else "Time left to check the item",
                explanation = if (seller) "Unless the buyer reports a problem first."
                else "After this the money goes to the seller automatically and you can no longer report a problem.",
                start = parseInstant(deal.shippedAt), end = end,
            )
        }
        "RETURN_REQUESTED" -> parseInstant(deal.returnDueAt)?.let { end ->
            Deadline(
                title = if (seller) "Buyer must send it back within" else "Time left to send it back",
                explanation = if (seller) "If the buyer does not send the item back in time, the payment is released to you."
                else "Send the item back in time to get your refund. Otherwise the payment is released to the seller.",
                start = parseInstant(deal.dispute?.decidedAt), end = end,
            )
        }
        "RETURN_SHIPPED" -> parseInstant(deal.returnCheckEndsAt)?.let { end ->
            Deadline(
                title = if (seller) "Time left to check the returned item" else "Seller checks the item within",
                explanation = if (seller) "Confirm it came back, or report a problem. If you do neither, the buyer is refunded automatically."
                else "If the seller does not report a problem in time, you are refunded automatically.",
                start = parseInstant(deal.dispute?.returnParcel?.shippedAt), end = end,
            )
        }
        else -> null
    }
}

/** "2 days 5 hours", "5 hours 12 min", "12 min", or "any moment now" once it has passed. */
fun formatRemaining(left: Duration): String {
    if (left.isNegative || left.isZero) return "any moment now" // the scheduler runs every 15 minutes
    val days = left.toDays()
    val hours = left.toHours() % 24
    val minutes = maxOf(1, left.toMinutes() % 60)
    fun plural(n: Long, word: String) = "$n $word${if (n == 1L) "" else "s"}"
    return when {
        days > 0 -> plural(days, "day") + if (hours > 0) " " + plural(hours, "hour") else ""
        hours > 0 -> plural(hours, "hour") + " $minutes min"
        else -> "$minutes min"
    }
}

/** How much of the deadline has passed, 0.0 to 1.0. Kept for the unit tests and for a future progress bar; no screen draws it now. */
fun elapsedFraction(deadline: Deadline, now: Instant): Float {
    val start = deadline.start ?: return 0f
    val total = Duration.between(start, deadline.end).toMillis().toFloat()
    if (total <= 0f) return 1f
    return (Duration.between(start, now).toMillis() / total).coerceIn(0f, 1f)
}

/** The current time, updated every 30 seconds so countdowns move while the screen is open. */
@Composable
fun rememberNow(): Instant {
    val now by produceState(Instant.now()) {
        while (true) { delay(30_000); value = Instant.now() }
    }
    return now
}

// =====================================================================================
// UI
// =====================================================================================

/** Deal Detail: step tracker (Created > Joined > Paid > Shipped > Completed) + one countdown line. */
@Composable
fun DealProgressCard(deal: DealDto) {
    OutlinedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
            StepTracker(progressSteps(deal), moneyHeld = deal.status in listOf("FUNDS_HELD", "SHIPPED", "DISPUTED", "RETURN_REQUESTED", "RETURN_SHIPPED"))
            currentDeadline(deal)?.let { DeadlineCountdown(it) }
        }
    }
}

/** Colour of one step: teal from "Paid" onward (money is with Stripe), blue before that, red for a problem. */
@Composable
private fun stepColor(index: Int, state: StepState, moneyHeld: Boolean): Color = when {
    state == StepState.PROBLEM -> dangerColor()
    state == StepState.TODO || state == StepState.STOPPED -> MaterialTheme.colorScheme.outline
    index >= 2 && (state == StepState.DONE || moneyHeld) -> tealLine()
    else -> MaterialTheme.colorScheme.primary
}

/** The path: dots joined by a 2dp line, label under each dot. */
@Composable
private fun StepTracker(steps: List<ProgressStep>, moneyHeld: Boolean) {
    val emptyLine = MaterialTheme.colorScheme.outlineVariant
    Row(Modifier.fillMaxWidth()) {
        steps.forEachIndexed { i, step ->
            val color = stepColor(i, step.state, moneyHeld)
            Column(Modifier.weight(1f), horizontalAlignment = Alignment.CenterHorizontally) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    // Line to the previous step (coloured once this step is reached)
                    Box(Modifier.weight(1f).height(2.dp).background(
                        when { i == 0 -> Color.Transparent; step.state == StepState.TODO || step.state == StepState.STOPPED -> emptyLine; else -> color },
                    ))
                    StepDot(i + 1, step.state, color)
                    // Line to the next step
                    Box(Modifier.weight(1f).height(2.dp).background(
                        when { i == steps.lastIndex -> Color.Transparent; steps[i + 1].state == StepState.TODO || steps[i + 1].state == StepState.STOPPED -> emptyLine; else -> stepColor(i + 1, steps[i + 1].state, moneyHeld) },
                    ))
                }
                Text(
                    step.label,
                    style = MaterialTheme.typography.labelSmall,
                    maxLines = 1,
                    softWrap = false,
                    textAlign = TextAlign.Center,
                    fontWeight = if (step.state == StepState.CURRENT || step.state == StepState.PROBLEM) FontWeight.Bold else FontWeight.Normal,
                    color = when (step.state) {
                        StepState.TODO, StepState.STOPPED -> MaterialTheme.colorScheme.onSurfaceVariant
                        StepState.PROBLEM -> dangerColor()
                        else -> MaterialTheme.colorScheme.onSurface
                    },
                    modifier = Modifier.padding(top = 4.dp),
                )
            }
        }
    }
}

/** One dot: filled with a tick (done), red with "!" (problem), ring with number (current), hollow grey (todo), hollow dashed (stopped). */
@Composable
private fun StepDot(number: Int, state: StepState, color: Color) {
    val base = Modifier.size(24.dp)
    when (state) {
        StepState.DONE -> Box(base.background(color, CircleShape), contentAlignment = Alignment.Center) {
            Icon(Icons.Filled.Check, "Done", tint = MaterialTheme.colorScheme.surface, modifier = Modifier.size(15.dp))
        }
        StepState.PROBLEM -> Box(base.background(color, CircleShape), contentAlignment = Alignment.Center) {
            Icon(Icons.Filled.PriorityHigh, "Problem", tint = Color.White, modifier = Modifier.size(15.dp))
        }
        StepState.STOPPED -> Box(
            base.drawBehind {
                drawCircle(color, style = Stroke(1.5.dp.toPx(), pathEffect = PathEffect.dashPathEffect(floatArrayOf(6f, 5f))))
            },
            contentAlignment = Alignment.Center,
        ) {
            Icon(Icons.Filled.Close, "Stopped", tint = color, modifier = Modifier.size(14.dp))
        }
        StepState.CURRENT -> Box(base.border(2.5.dp, color, CircleShape), contentAlignment = Alignment.Center) {
            Text("$number", style = MaterialTheme.typography.labelMedium, color = color, fontWeight = FontWeight.Bold)
        }
        StepState.TODO -> Box(base.border(1.5.dp, color, CircleShape), contentAlignment = Alignment.Center) {
            Text("$number", style = MaterialTheme.typography.labelMedium, color = color)
        }
    }
}

/** One line under the tracker: "Time left to ship: 4 days 2 hours". Amber when under 24 hours. */
@Composable
private fun DeadlineCountdown(deadline: Deadline) {
    val now = rememberNow()
    val left = Duration.between(now, deadline.end)
    val urgent = left.toHours() < 24
    Row(verticalAlignment = Alignment.CenterVertically) {
        Icon(Icons.Filled.Timer, null, tint = if (urgent) warningColor() else MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.size(18.dp))
        Text("  ${deadline.title}: ", style = MaterialTheme.typography.bodyMedium)
        Text(
            formatRemaining(left), style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Bold,
            color = if (urgent) warningColor() else MaterialTheme.colorScheme.onSurface,
        )
    }
}

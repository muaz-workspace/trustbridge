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
import androidx.compose.material3.Card
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.produceState
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.ui.theme.Danger
import com.trustbridge.app.ui.theme.Warning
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
 * DISPUTED: the last step becomes a red "Disputed".
 * REFUNDED / CANCELLED: the steps stop where the deal stopped, followed by "Refunded" / "Cancelled".
 */
fun progressSteps(deal: DealDto): List<ProgressStep> {
    // How many steps are finished
    val done = when (deal.status) {
        "PENDING_ACCEPTANCE" -> 1
        "AWAITING_PAYMENT", "PAYMENT_PENDING" -> 2
        "FUNDS_HELD" -> 3
        "SHIPPED", "DISPUTED" -> 4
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
        else -> STEP_LABELS.mapIndexed { i, label ->
            ProgressStep(label, if (i < done) StepState.DONE else if (i == done) StepState.CURRENT else StepState.TODO)
        }
    }
}

/** The deadline running right now: from [start] to [end]. */
data class Deadline(val title: String, val explanation: String, val start: Instant?, val end: Instant)

fun parseInstant(iso: String?): Instant? = iso?.let { runCatching { OffsetDateTime.parse(it).toInstant() }.getOrNull() }

/** FUNDS_HELD: seller must ship (else auto-refund). SHIPPED: buyer's inspection (else auto-release). */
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

/** How much of the deadline has passed, 0.0 to 1.0 (for the progress bar). */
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

/** Deal Detail: step tracker (Created → Joined → Paid → Shipped → Completed) + live countdown. */
@Composable
fun DealProgressCard(deal: DealDto) {
    Card(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
            StepTracker(progressSteps(deal))
            currentDeadline(deal)?.let { DeadlineCountdown(it) }
        }
    }
}

@Composable
private fun StepTracker(steps: List<ProgressStep>) {
    val reachedLine = MaterialTheme.colorScheme.primary
    val emptyLine = MaterialTheme.colorScheme.outlineVariant
    Row(Modifier.fillMaxWidth()) {
        steps.forEachIndexed { i, step ->
            Column(Modifier.weight(1f), horizontalAlignment = Alignment.CenterHorizontally) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    // Line to the previous step (coloured once this step is reached)
                    Box(Modifier.weight(1f).height(2.dp).background(
                        when { i == 0 -> Color.Transparent; step.state == StepState.TODO -> emptyLine; else -> reachedLine },
                    ))
                    StepDot(i + 1, step.state)
                    // Line to the next step
                    Box(Modifier.weight(1f).height(2.dp).background(
                        when { i == steps.lastIndex -> Color.Transparent; steps[i + 1].state == StepState.TODO -> emptyLine; else -> reachedLine },
                    ))
                }
                Text(
                    step.label,
                    style = MaterialTheme.typography.labelSmall,
                    textAlign = TextAlign.Center,
                    fontWeight = if (step.state == StepState.CURRENT || step.state == StepState.PROBLEM) FontWeight.Bold else FontWeight.Normal,
                    color = when (step.state) {
                        StepState.TODO -> MaterialTheme.colorScheme.onSurfaceVariant
                        StepState.PROBLEM -> Danger
                        else -> MaterialTheme.colorScheme.onSurface
                    },
                    modifier = Modifier.padding(top = 4.dp),
                )
            }
        }
    }
}

@Composable
private fun StepDot(number: Int, state: StepState) {
    val primary = MaterialTheme.colorScheme.primary
    val grey = MaterialTheme.colorScheme.outline
    val base = Modifier.size(26.dp)
    when (state) {
        StepState.DONE -> Box(base.background(primary, CircleShape), contentAlignment = Alignment.Center) {
            Icon(Icons.Filled.Check, "Done", tint = MaterialTheme.colorScheme.onPrimary, modifier = Modifier.size(16.dp))
        }
        StepState.PROBLEM -> Box(base.background(Danger, CircleShape), contentAlignment = Alignment.Center) {
            Icon(Icons.Filled.PriorityHigh, "Problem", tint = Color.White, modifier = Modifier.size(16.dp))
        }
        StepState.STOPPED -> Box(base.background(grey, CircleShape), contentAlignment = Alignment.Center) {
            Icon(Icons.Filled.Close, "Stopped", tint = Color.White, modifier = Modifier.size(16.dp))
        }
        StepState.CURRENT -> Box(base.border(3.dp, primary, CircleShape), contentAlignment = Alignment.Center) {
            Text("$number", style = MaterialTheme.typography.labelMedium, color = primary, fontWeight = FontWeight.Bold)
        }
        StepState.TODO -> Box(base.border(1.5.dp, grey, CircleShape), contentAlignment = Alignment.Center) {
            Text("$number", style = MaterialTheme.typography.labelMedium, color = grey)
        }
    }
}

@Composable
private fun DeadlineCountdown(deadline: Deadline) {
    val now = rememberNow()
    val left = Duration.between(now, deadline.end)
    // Amber when less than a day is left
    val color = if (left.toHours() < 24) Warning else MaterialTheme.colorScheme.primary
    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Filled.Timer, null, tint = color, modifier = Modifier.size(20.dp))
            Text("  ${deadline.title}: ", style = MaterialTheme.typography.bodyMedium)
            Text(formatRemaining(left), style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Bold, color = color)
        }
        LinearProgressIndicator(
            progress = { elapsedFraction(deadline, now) },
            color = color,
            modifier = Modifier.fillMaxWidth(),
        )
        Text(
            "${deadline.explanation} (${formatDateTime(deadline.end.toString())})",
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
    }
}

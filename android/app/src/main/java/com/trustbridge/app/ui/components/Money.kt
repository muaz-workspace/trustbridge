package com.trustbridge.app.ui.components

import com.trustbridge.app.data.api.SummaryDto
import java.math.BigDecimal
import java.text.NumberFormat
import java.util.Locale

/** "3800" -> "3,800.00". Anything that is not a number becomes "0.00". */
fun moneyNumber(amount: String): String =
    NumberFormat.getNumberInstance(Locale.US).apply { minimumFractionDigits = 2; maximumFractionDigits = 2 }
        .format(amount.toBigDecimalOrNull() ?: BigDecimal.ZERO)

/** Where a money stage stands. It decides the dot colour in the money path. */
enum class StageKind { TODO, HELD, ACTION, DONE, PROBLEM }

/** One row of the money path: label, optional amount (null = none shown), and an optional small note under the label. */
data class MoneyStage(val label: String, val amount: String? = null, val kind: StageKind, val note: String? = null)

/** The three stages shown on Home, in the order the money moves. */
fun homeMoneyStages(s: SummaryDto): List<MoneyStage> = listOf(
    MoneyStage("In escrow", s.heldForMyPurchases, StageKind.HELD, "Held by Stripe until you confirm"),
    MoneyStage("Coming to you", s.waitingToBePaidToMe, StageKind.ACTION, "Released, bank transfer pending"),
    MoneyStage("Paid out to you", s.paidOutToMe, StageKind.DONE),
)

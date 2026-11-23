package com.trustbridge.app.ui.home

import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.ui.deals.formatPrice
import com.trustbridge.app.ui.deals.parseInstant
import java.time.Instant

/** One row in "Needs your action" on Home. */
data class ActionItem(val deal: DealDto, val title: String, val button: String, val deadline: Instant?)

/**
 * Deals where the logged-in user has something to do now. Uses `available_actions` from the server,
 * so the app never guesses the rules (the server decides who may pay / ship / confirm ...).
 * Most urgent first: earliest deadline, then items without a deadline, rating requests last.
 * Plain Kotlin, unit-tested in ActionItemsTest.
 */
fun actionItems(deals: List<DealDto>): List<ActionItem> {
    val items = deals.mapNotNull { deal ->
        val other = if (deal.myRole == "buyer") "seller" else "buyer"
        val actions = deal.availableActions
        when {
            "pay" in actions -> ActionItem(
                deal,
                if (deal.status == "PAYMENT_PENDING") "Finish paying ${formatPrice(deal.price)}" else "Pay ${formatPrice(deal.price)} to start the deal",
                "Pay", null,
            )
            "ship" in actions -> ActionItem(deal, "Ship the item", "Ship", parseInstant(deal.shipBy))
            "record_unboxing" in actions -> ActionItem(deal, "Record the unboxing video before opening the parcel", "Record", parseInstant(deal.autoReleaseAt))
            "confirm" in actions -> ActionItem(deal, "Check the item: confirm or report a problem", "Check", parseInstant(deal.autoReleaseAt))
            "respond" in actions -> ActionItem(deal, "The buyer reported a problem. Give your side", "Respond", null)
            "answer_request" in actions -> ActionItem(deal, "The admin needs more evidence from you", "Answer", null)
            "police_upload" in actions -> ActionItem(deal, "The admin needs your police report", "Upload", null)
            "return" in actions -> ActionItem(deal, "Send the item back to get your refund", "Send back", parseInstant(deal.returnDueAt))
            "confirm_return" in actions -> ActionItem(deal, "The buyer sent the item back. Check it", "Check", parseInstant(deal.returnCheckEndsAt))
            "review" in actions -> ActionItem(deal, "Rate the $other", "Rate", null)
            else -> null // nothing for me to do (e.g. waiting for the other person)
        }
    }
    return items.sortedWith(
        compareBy<ActionItem> { if (it.button == "Rate") 1 else 0 }
            .thenBy { it.deadline ?: Instant.MAX },
    )
}

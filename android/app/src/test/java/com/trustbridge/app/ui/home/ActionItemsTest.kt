package com.trustbridge.app.ui.home

import com.trustbridge.app.data.api.DealDto
import org.junit.Assert.assertEquals
import org.junit.Test

/** "Needs your action" on Home. Run: ./gradlew testDebugUnitTest */
class ActionItemsTest {

    private fun deal(id: Long, status: String, actions: List<String>, role: String = "buyer", shipBy: String? = null, autoRelease: String? = null) =
        DealDto(id = id, code = "ABC12$id", title = "Item $id", category = "camera", itemCondition = "good", price = "100.00",
            inspectionDays = 3, status = status, myRole = role, availableActions = actions, shipBy = shipBy, autoReleaseAt = autoRelease)

    @Test fun onlyDealsWithSomethingToDo() {
        val items = actionItems(listOf(
            deal(1, "PENDING_ACCEPTANCE", listOf("cancel")),          // only cancel: not an action to chase
            deal(2, "AWAITING_PAYMENT", listOf("pay", "cancel")),
            deal(3, "AWAITING_PAYMENT", listOf("cancel"), role = "seller"), // seller waits for the buyer
        ))
        assertEquals(listOf(2L), items.map { it.deal.id })
        assertEquals("Pay", items.single().button)
    }

    @Test fun buyerMustRecordTheUnboxingVideoFirst() {
        val item = actionItems(listOf(deal(1, "SHIPPED", listOf("record_unboxing"), autoRelease = "2026-11-25T00:00:00Z"))).single()
        assertEquals("Record", item.button)
        assertEquals(java.time.Instant.parse("2026-11-25T00:00:00Z"), item.deadline)
    }

    @Test fun policeHoldShowsAnUploadItem() =
        assertEquals("Upload", actionItems(listOf(deal(1, "DISPUTED", listOf("police_upload")))).single().button)

    @Test fun adminQuestionShowsAnAnswerItem() =
        assertEquals("Answer", actionItems(listOf(deal(1, "DISPUTED", listOf("answer_request")))).single().button)

    @Test fun refundAfterReturnAsksBuyerThenSeller() {
        val buyer = actionItems(listOf(deal(1, "RETURN_REQUESTED", listOf("return")).copy(returnDueAt = "2026-11-25T00:00:00Z")))
        assertEquals("Send back", buyer.single().button)
        val seller = actionItems(listOf(deal(2, "RETURN_SHIPPED", listOf("confirm_return", "return_problem"), role = "seller")))
        assertEquals("Check", seller.single().button)
    }

    @Test fun mostUrgentFirstAndRatingsLast() {
        val items = actionItems(listOf(
            deal(1, "COMPLETED", listOf("review")),
            deal(2, "SHIPPED", listOf("confirm", "dispute"), autoRelease = "2026-11-25T00:00:00Z"),
            deal(3, "FUNDS_HELD", listOf("ship", "cancel"), role = "seller", shipBy = "2026-11-20T00:00:00Z"),
            deal(4, "DISPUTED", listOf("respond"), role = "seller"),
        ))
        assertEquals(listOf(3L, 2L, 4L, 1L), items.map { it.deal.id })
        assertEquals(listOf("Ship", "Check", "Respond", "Rate"), items.map { it.button })
    }
}

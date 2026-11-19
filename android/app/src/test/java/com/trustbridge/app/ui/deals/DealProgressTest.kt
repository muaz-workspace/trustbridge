package com.trustbridge.app.ui.deals

import com.trustbridge.app.data.api.DealDto
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test
import java.time.Duration
import java.time.Instant

/** Step tracker + countdown on Deal Detail. Run: ./gradlew testDebugUnitTest */
class DealProgressTest {

    private fun deal(status: String, role: String = "buyer", accepted: String? = null, paid: String? = null, shipped: String? = null,
                     shipBy: String? = null, autoRelease: String? = null) = DealDto(
        id = 1, code = "ABC123", title = "Camera", category = "camera", itemCondition = "good", price = "100.00",
        inspectionDays = 3, status = status, myRole = role, acceptedAt = accepted, paidAt = paid, shippedAt = shipped,
        shipBy = shipBy, autoReleaseAt = autoRelease,
    )

    private fun states(d: DealDto) = progressSteps(d).map { it.label to it.state }

    @Test fun waitingForPaymentIsOnPaidStep() {
        assertEquals(
            listOf("Created" to StepState.DONE, "Joined" to StepState.DONE, "Paid" to StepState.CURRENT,
                "Shipped" to StepState.TODO, "Completed" to StepState.TODO),
            states(deal("AWAITING_PAYMENT")),
        )
    }

    @Test fun completedHasAllStepsDone() =
        assertEquals(List(5) { StepState.DONE }, progressSteps(deal("COMPLETED")).map { it.state })

    // Refund after return: still at "Shipped", last step shows the item is going back
    @Test fun returnReplacesLastStep() {
        assertEquals("Item returning" to StepState.PROBLEM, states(deal("RETURN_REQUESTED")).last())
        assertEquals("Item returning" to StepState.PROBLEM, states(deal("RETURN_SHIPPED")).last())
    }

    @Test fun returnRequestedCountsDownForTheBuyerToSendItBack() {
        val d = deal("RETURN_REQUESTED").copy(returnDueAt = "2026-11-25T00:00:00Z")
        assertEquals("Time left to send it back", currentDeadline(d)!!.title)
        assertEquals("Buyer must send it back within", currentDeadline(d.copy(myRole = "seller"))!!.title)
    }

    @Test fun returnShippedCountsDownForTheSellerToCheckIt() {
        val d = deal("RETURN_SHIPPED", role = "seller").copy(returnCheckEndsAt = "2026-11-25T00:00:00Z")
        assertEquals("Time left to check the returned item", currentDeadline(d)!!.title)
    }

    @Test fun disputeReplacesLastStep() =
        assertEquals("Disputed" to StepState.PROBLEM, states(deal("DISPUTED")).last())

    @Test fun refundBeforeShippingStopsAfterPaid() {
        assertEquals(
            listOf("Created" to StepState.DONE, "Joined" to StepState.DONE, "Paid" to StepState.DONE, "Refunded" to StepState.STOPPED),
            states(deal("REFUNDED", accepted = "2026-11-01T00:00:00Z", paid = "2026-11-01T01:00:00Z")),
        )
    }

    @Test fun cancelledBeforeJoiningStopsAfterCreated() =
        assertEquals(listOf("Created" to StepState.DONE, "Cancelled" to StepState.STOPPED), states(deal("CANCELLED")))

    @Test fun deadlineOnlyWhileShippingOrInspecting() {
        assertNull(currentDeadline(deal("AWAITING_PAYMENT")))
        val ship = currentDeadline(deal("FUNDS_HELD", role = "seller", paid = "2026-11-01T00:00:00Z", shipBy = "2026-11-06T00:00:00Z"))!!
        assertEquals("Time left to ship", ship.title)
        val inspect = currentDeadline(deal("SHIPPED", shipped = "2026-11-01T00:00:00Z", autoRelease = "2026-11-04T00:00:00Z"))!!
        assertEquals("Time left to check the item", inspect.title)
        // Half way through the 3-day inspection
        assertEquals(0.5f, elapsedFraction(inspect, Instant.parse("2026-11-02T12:00:00Z")), 0.001f)
    }

    @Test fun remainingTimeText() {
        assertEquals("2 days 5 hours", formatRemaining(Duration.ofHours(53)))
        assertEquals("1 day", formatRemaining(Duration.ofHours(24)))
        assertEquals("3 hours 15 min", formatRemaining(Duration.ofMinutes(195)))
        assertEquals("1 min", formatRemaining(Duration.ofSeconds(20)))
        assertEquals("any moment now", formatRemaining(Duration.ofMinutes(-5)))
    }
}

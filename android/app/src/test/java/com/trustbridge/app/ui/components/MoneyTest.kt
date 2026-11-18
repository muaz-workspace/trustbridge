package com.trustbridge.app.ui.components

import com.trustbridge.app.data.api.SummaryDto
import org.junit.Assert.assertEquals
import org.junit.Test

/** Money formatting and the three Home money stages. Run: ./gradlew testDebugUnitTest */
class MoneyTest {

    @Test fun formatsGrouping() = assertEquals("3,800.00", moneyNumber("3800"))

    @Test fun badInputIsZero() {
        assertEquals("0.00", moneyNumber(""))
        assertEquals("0.00", moneyNumber("abc"))
    }

    @Test fun homeStagesInOrder() {
        val s = SummaryDto(buying = 1, selling = 0, completed = 3, heldForMyPurchases = "3800.00", waitingToBePaidToMe = "0.00", paidOutToMe = "1200.50")
        assertEquals(
            listOf("In escrow" to StageKind.HELD, "Coming to you" to StageKind.ACTION, "Paid out to you" to StageKind.DONE),
            homeMoneyStages(s).map { it.label to it.kind },
        )
        assertEquals("1200.50", homeMoneyStages(s)[2].amount)
    }
}

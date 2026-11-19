package com.trustbridge.app.ui.intro

import com.trustbridge.app.ui.components.StageKind
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class HowItWorksTest {
    @Test
    fun hasTheFiveStepsInOrder() {
        assertEquals(
            listOf("The buyer pays", "Stripe holds the money", "The seller ships", "The buyer checks the item", "The money is released"),
            howItWorksSteps().map { it.label },
        )
    }

    @Test
    fun kindsShowMoneyHeldInTheMiddle() {
        assertEquals(
            listOf(StageKind.TODO, StageKind.HELD, StageKind.HELD, StageKind.HELD, StageKind.DONE),
            howItWorksSteps().map { it.kind },
        )
    }

    @Test
    fun noAmountsAndEveryStepHasANote() {
        assertTrue(howItWorksSteps().all { it.amount == null })
        assertTrue(howItWorksSteps().all { !it.note.isNullOrBlank() })
    }

    @Test
    fun noEmDashInTheText() {
        howItWorksSteps().forEach {
            assertFalse(it.label.contains("—"))
            assertFalse(it.note.orEmpty().contains("—"))
        }
    }
}

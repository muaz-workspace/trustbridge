package com.trustbridge.app.ui.deals

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class PrimaryActionTest {
    @Test
    fun firstMainActionInPriorityOrderWins() {
        assertEquals("confirm", primaryAction(listOf("confirm", "dispute")))
        assertEquals("pay", primaryAction(listOf("cancel", "pay")))
        assertEquals("respond", primaryAction(listOf("review", "respond")))
    }

    @Test
    fun reviewAloneIsPrimary() {
        assertEquals("review", primaryAction(listOf("review")))
    }

    @Test
    fun noMainActionMeansNoFilledButton() {
        assertNull(primaryAction(listOf("dispute", "cancel")))
        assertNull(primaryAction(emptyList()))
    }
}

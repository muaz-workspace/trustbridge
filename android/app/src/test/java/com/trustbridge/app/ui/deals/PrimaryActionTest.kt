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

    // Refund after return: "Item received back" is the filled button, "Problem with the return" stays outlined.
    @Test
    fun returnActionsArePrimaryButNotTheProblemReport() {
        assertEquals("return", primaryAction(listOf("return")))
        assertEquals("confirm_return", primaryAction(listOf("confirm_return", "return_problem")))
        assertNull(primaryAction(listOf("return_problem")))
        assertEquals("answer_request", primaryAction(listOf("answer_request")))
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

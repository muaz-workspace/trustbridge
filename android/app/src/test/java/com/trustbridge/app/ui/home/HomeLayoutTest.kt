package com.trustbridge.app.ui.home

import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class HomeLayoutTest {
    @Test
    fun createIsFilledOnlyWhenNothingWaits() {
        assertTrue(createIsPrimary(0, canTrade = true))
        assertFalse(createIsPrimary(2, canTrade = true))
    }

    @Test
    fun createIsNeverFilledWhenUserCannotTradeYet() {
        // The banner's Verify button is the filled one then.
        assertFalse(createIsPrimary(0, canTrade = false))
        assertFalse(createIsPrimary(2, canTrade = false))
    }
}

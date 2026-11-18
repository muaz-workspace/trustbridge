package com.trustbridge.app.ui.home

import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class HomeLayoutTest {
    @Test
    fun createIsFilledOnlyWhenNothingWaits() {
        assertTrue(createIsPrimary(0))
        assertFalse(createIsPrimary(2))
    }
}

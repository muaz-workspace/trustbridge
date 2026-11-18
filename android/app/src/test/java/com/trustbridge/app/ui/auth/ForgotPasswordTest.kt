package com.trustbridge.app.ui.auth

import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class ForgotPasswordTest {
    @Test
    fun `code must be exactly six digits`() {
        assertTrue(ForgotPasswordViewModel.isSixDigits("012345"))
        assertTrue(ForgotPasswordViewModel.isSixDigits(" 987654 ")) // pasted with spaces
        assertFalse(ForgotPasswordViewModel.isSixDigits("12345"))
        assertFalse(ForgotPasswordViewModel.isSixDigits("1234567"))
        assertFalse(ForgotPasswordViewModel.isSixDigits("12a456"))
        assertFalse(ForgotPasswordViewModel.isSixDigits(""))
    }
}

package com.trustbridge.app.ui.security

import androidx.biometric.BiometricManager
import androidx.biometric.BiometricPrompt
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class MoneyGuardTest {

    @Test
    fun `phone with a lock asks for it`() {
        assertEquals(MoneyGuard.Availability.READY, MoneyGuard.availability(BiometricManager.BIOMETRIC_SUCCESS))
    }

    @Test
    fun `phone without any lock suggests setting one up`() {
        assertEquals(MoneyGuard.Availability.NO_LOCK, MoneyGuard.availability(BiometricManager.BIOMETRIC_ERROR_NONE_ENROLLED))
    }

    @Test
    fun `phone that cannot check falls back to the normal confirm`() {
        listOf(
            BiometricManager.BIOMETRIC_ERROR_NO_HARDWARE,
            BiometricManager.BIOMETRIC_ERROR_HW_UNAVAILABLE,
            BiometricManager.BIOMETRIC_ERROR_SECURITY_UPDATE_REQUIRED,
        ).forEach { assertEquals(MoneyGuard.Availability.UNAVAILABLE, MoneyGuard.availability(it)) }
    }

    @Test
    fun `backing out is silent but lockout is shown`() {
        assertTrue(MoneyGuard.isUserCancel(BiometricPrompt.ERROR_USER_CANCELED))
        assertTrue(MoneyGuard.isUserCancel(BiometricPrompt.ERROR_CANCELED))
        assertFalse(MoneyGuard.isUserCancel(BiometricPrompt.ERROR_LOCKOUT))
        assertFalse(MoneyGuard.isUserCancel(BiometricPrompt.ERROR_LOCKOUT_PERMANENT))
    }
}

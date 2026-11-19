package com.trustbridge.app.ui.components

import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

/** The "Log out?" question shown before logging out. Run: ./gradlew testDebugUnitTest */
class ConfirmLogoutTest {
    @Test fun asksAQuestion() = assertTrue(LogoutText.TITLE.endsWith("?"))

    // The red button says exactly what it does; the other one keeps the user logged in.
    @Test fun buttonsSayWhatTheyDo() {
        assertEquals("Log out", LogoutText.CONFIRM)
        assertEquals("Cancel", LogoutText.CANCEL)
    }

    @Test fun explainsWhatHappensNext() = assertTrue("password" in LogoutText.BODY)
}

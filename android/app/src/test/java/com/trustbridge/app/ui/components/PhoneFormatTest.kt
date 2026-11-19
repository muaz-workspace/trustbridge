package com.trustbridge.app.ui.components

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/** Same rules as the server (App\Support\Phone). Run: ./gradlew testDebugUnitTest */
class PhoneFormatTest {
    @Test fun typedAfterThePrefixOrInFull() {
        listOf("12 345 6789", "0123456789", "012-345 6789", "60123456789", "+60 12-345 6789").forEach {
            assertEquals(it, "+60123456789", PhoneFormat.normalize(it))
        }
        assertEquals("+601123456789", PhoneFormat.normalize("11 2345 6789"))
    }

    @Test fun notAMobileNumber() {
        listOf("12345", "312345678", "", "abc").forEach { assertNull(it, PhoneFormat.normalize(it)) }
    }

    @Test fun prettyAndEditing() {
        assertEquals("+60 12-345 6789", PhoneFormat.pretty("+60123456789"))
        assertEquals("123456789", PhoneFormat.localPart("+60123456789"))
        assertEquals("12345", PhoneFormat.forServer("12345")) // not valid: sent as typed so the server shows the error
    }
}

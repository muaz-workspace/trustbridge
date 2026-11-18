package com.trustbridge.app.ui.location

import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.Duration
import java.time.Instant

/** When the mandatory location screen must run again. Run: ./gradlew testDebugUnitTest */
class LocationGateTest {
    private val now = Instant.parse("2026-11-18T12:00:00Z")

    @Test fun newSessionMustDetect() = assertTrue(LocationSession.needsDetect(last = null, now = now))
    @Test fun justDetectedIsFine() = assertFalse(LocationSession.needsDetect(now.minus(Duration.ofMinutes(5)), now))
    @Test fun afterAnHourDetectAgain() = assertTrue(LocationSession.needsDetect(now.minus(Duration.ofMinutes(60)), now))
}

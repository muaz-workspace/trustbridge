package com.trustbridge.app.ui.location

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.Duration
import java.time.Instant

/** When the background location check must run again, and when a rate-limited check may carry on. Run: ./gradlew testDebugUnitTest */
class LocationGateTest {
    private val now = Instant.parse("2026-11-18T12:00:00Z")

    @Test fun newSessionMustDetect() = assertTrue(LocationSession.needsDetect(last = null, now = now))
    @Test fun justDetectedIsFine() = assertFalse(LocationSession.needsDetect(now.minus(Duration.ofMinutes(5)), now))
    @Test fun afterAnHourDetectAgain() = assertTrue(LocationSession.needsDetect(now.minus(Duration.ofMinutes(60)), now))

    // An emulator at its default US location: testers get a tip on how to set a Malaysian location (debug builds only).
    @Test fun outsideMalaysiaGetsTheEmulatorTipInDebugBuilds() {
        assertTrue(LocationSession.explain("Your location is not in Malaysia.", debug = true)!!.contains("Extended controls"))
        assertEquals("Your location is not in Malaysia.", LocationSession.explain("Your location is not in Malaysia.", debug = false))
        assertEquals("Other error", LocationSession.explain("Other error", debug = true))
    }

    // Server said "too many" (429): carry on only if the location it already has is still fresh.
    @Test fun rateLimitedButRecentServerLocationIsFine() =
        assertTrue(LocationSession.serverLocationStillFresh(now.minus(Duration.ofMinutes(10)), now))
    @Test fun rateLimitedWithOldServerLocationBlocks() =
        assertFalse(LocationSession.serverLocationStillFresh(now.minus(Duration.ofMinutes(90)), now))
    @Test fun rateLimitedWithNoServerLocationBlocks() =
        assertFalse(LocationSession.serverLocationStillFresh(null, now))
}

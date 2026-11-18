package com.trustbridge.app.ui.location

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test
import java.time.Duration
import java.time.Instant

/**
 * "detected ... ago" under a person's area. (The area itself is worked out by the server from GPS:
 * see backend AreaResolver + LocationAreaTest.) Run: ./gradlew testDebugUnitTest
 */
class AreaLocatorTest {
    private val now = Instant.parse("2026-11-18T12:00:00Z")
    private fun label(ago: Duration) = AreaLocator.detectedLabel(now.minus(ago), now)

    @Test fun today() = assertEquals("detected today", label(Duration.ofHours(5)))
    @Test fun yesterday() = assertEquals("detected yesterday", label(Duration.ofHours(30)))
    @Test fun days() = assertEquals("detected 12 days ago", label(Duration.ofDays(12)))
    @Test fun oneMonth() = assertEquals("detected 1 month ago", label(Duration.ofDays(40)))
    @Test fun months() = assertEquals("detected 3 months ago", label(Duration.ofDays(95)))
    @Test fun unknown() = assertNull(AreaLocator.detectedLabel(null, now))
}

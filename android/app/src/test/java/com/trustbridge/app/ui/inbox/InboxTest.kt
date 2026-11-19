package com.trustbridge.app.ui.inbox

import com.trustbridge.app.data.api.InboxMessageDto
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/** Where a tapped inbox message goes, and the unread badge text. Run: ./gradlew testDebugUnitTest */
class InboxTest {

    private fun msg(dealId: Long? = null, screen: String? = null) =
        InboxMessageDto(id = 1, title = "t", body = "b", dealId = dealId, screen = screen, read = false, createdAt = "2026-11-19T10:00:00Z")

    @Test fun dealIdOpensDeal() = assertEquals(InboxTarget.Deal(7), inboxTarget(msg(dealId = 7)))

    @Test fun verifyScreenOpensVerify() = assertEquals(InboxTarget.Verify, inboxTarget(msg(screen = "verify")))

    @Test fun nothingOpensHome() = assertEquals(InboxTarget.Home, inboxTarget(msg()))

    @Test fun dealIdWinsOverScreen() = assertEquals(InboxTarget.Deal(7), inboxTarget(msg(dealId = 7, screen = "verify")))

    @Test fun badgeHiddenWhenZero() = assertNull(badgeText(0))

    @Test fun badgeShowsNumber() = assertEquals("3", badgeText(3))

    @Test fun badgeCapsAtNine() {
        assertEquals("9", badgeText(9))
        assertEquals("9+", badgeText(12))
    }
}

package com.trustbridge.app.ui.chat

import com.trustbridge.app.data.api.ChatMessageDto
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

/** Chat helpers. Run: ./gradlew testDebugUnitTest */
class ChatUiTest {
    private fun msg(id: Long) = ChatMessageDto(id = id, from = "other", body = "m$id")

    @Test fun buttonShowsNewMessages() {
        assertEquals("Chat with the seller", chatButtonLabel("seller", 0))
        assertEquals("Chat with the buyer (3 new)", chatButtonLabel("buyer", 3))
    }

    // Polling may return a message that was already added after sending it: show it once, in order.
    @Test fun mergeAddsOnlyNewMessagesInOrder() =
        assertEquals(listOf(1L, 2L, 3L), mergeMessages(listOf(msg(1), msg(3)), listOf(msg(3), msg(2))).map { it.id })

    @Test fun outcomesHaveTheServerWords() {
        assertEquals(listOf("refund", "release", "refund_after_return"), OUTCOMES)
        assertEquals("refund after the item is sent back", outcomeLabel("refund_after_return"))
    }

    @Test fun safetyLineWarnsAboutPayingOutside() = assertTrue("outside the app" in CHAT_SAFETY)
}

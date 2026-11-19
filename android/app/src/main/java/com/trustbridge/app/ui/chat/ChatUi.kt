package com.trustbridge.app.ui.chat

import com.trustbridge.app.data.api.ChatMessageDto

// Plain Kotlin for the chat (unit-tested in ChatUiTest).

/** "Chat with the seller", or "Chat with the seller (3 new)". */
fun chatButtonLabel(otherRole: String, unread: Int): String =
    "Chat with the $otherRole" + if (unread > 0) " ($unread new)" else ""

/** How an agreement outcome is said to the user. Same words as the server (DealAgreement::LABELS). */
fun outcomeLabel(outcome: String): String = when (outcome) {
    "refund" -> "full refund to the buyer"
    "release" -> "release the money to the seller"
    "refund_after_return" -> "refund after the item is sent back"
    else -> outcome
}

val OUTCOMES = listOf("refund", "release", "refund_after_return")

/** New messages from polling are added; ones already shown (same id) are not added twice. */
fun mergeMessages(current: List<ChatMessageDto>, incoming: List<ChatMessageDto>): List<ChatMessageDto> {
    val known = current.map { it.id }.toHashSet()
    return (current + incoming.filter { it.id !in known }).sortedBy { it.id }
}

const val CHAT_SAFETY = "Keep the payment inside TrustBridge. Never share an OTP, your bank PIN or pay outside the app. The admin can read this chat."

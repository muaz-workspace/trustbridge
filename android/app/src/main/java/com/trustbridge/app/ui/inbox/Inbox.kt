package com.trustbridge.app.ui.inbox

import com.trustbridge.app.data.api.InboxMessageDto

/** Where tapping an inbox message takes the user. */
sealed interface InboxTarget {
    data class Deal(val id: Long) : InboxTarget
    data object Verify : InboxTarget
    data object Home : InboxTarget
}

/** A deal id wins, then the verify screen, otherwise Home. */
fun inboxTarget(m: InboxMessageDto): InboxTarget = when {
    m.dealId != null -> InboxTarget.Deal(m.dealId)
    m.screen == "verify" -> InboxTarget.Verify
    else -> InboxTarget.Home
}

/** Text for the unread badge on the bell: hidden for 0, "9+" above 9. */
fun badgeText(unread: Int): String? = when {
    unread <= 0 -> null
    unread > 9 -> "9+"
    else -> unread.toString()
}

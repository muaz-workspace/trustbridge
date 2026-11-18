package com.trustbridge.app.ui.deals

/**
 * Finds the 6-character deal code in anything the user might give us:
 *  - share link   https://trustbridge.motoride.site/join/abc123   (WhatsApp, QR code)
 *  - app link     trustbridge://join/ABC123                       ("Open in TrustBridge" on the web page)
 *  - plain code   ABC123                                          (QR made by someone else, typed text)
 * Returns the code in upper case, or null if there is no valid code.
 * Plain Kotlin (no Android classes), so it is unit-tested in JoinLinksTest.
 */
fun joinCodeFrom(text: String?): String? {
    val value = text?.trim() ?: return null
    // Optional "scheme://host/join/" (or "trustbridge://join/"), then exactly 6 letters/numbers,
    // then optionally "/" and a ?query or #fragment (WhatsApp sometimes adds these).
    val match = Regex("""^(?:[a-zA-Z]+://(?:[^/]+/)?join/)?([A-Za-z0-9]{6})/?(?:[?#].*)?$""").find(value)
    return match?.groupValues?.get(1)?.uppercase()
}

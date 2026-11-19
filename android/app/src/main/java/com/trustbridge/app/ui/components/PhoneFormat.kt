package com.trustbridge.app.ui.components

/**
 * Malaysian mobile numbers, the same rules as the server (backend App\Support\Phone). Plain Kotlin, unit-tested.
 * The phone fields show a fixed "+60" in front, so the user types only "12 345 6789" (a leading 0 is fine too).
 */
object PhoneFormat {
    /** "+60123456789" from what was typed after the +60 prefix (or a full number), or null if it is not a Malaysian mobile. */
    fun normalize(typed: String): String? {
        val digits = typed.filter(Char::isDigit)
        val local = when {
            digits.startsWith("60") -> digits.drop(2)
            digits.startsWith("0") -> digits.drop(1)
            else -> digits
        }
        return if (Regex("^1\\d{8,9}$").matches(local)) "+60$local" else null
    }

    /** "+60 12-345 6789" for showing a saved number. */
    fun pretty(phone: String?): String? {
        val m = phone?.let { Regex("^\\+60(1\\d)(\\d{3,4})(\\d{4})$").find(it) } ?: return phone
        val (a, b, c) = m.destructured
        return "+60 $a-$b $c"
    }

    /** What goes in the field (after the fixed +60) when editing a saved number: "+60123456789" -> "123456789". */
    fun localPart(phone: String?): String = phone?.removePrefix("+60").orEmpty()

    /** Send this to the server: the normalised number, or what was typed (the server then shows the error). */
    fun forServer(typed: String): String = normalize(typed) ?: typed.trim()
}

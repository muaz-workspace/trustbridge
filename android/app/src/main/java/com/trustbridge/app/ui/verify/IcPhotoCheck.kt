package com.trustbridge.app.ui.verify

import kotlin.math.abs

// =====================================================================================
// IC photo check (plain Kotlin, unit-tested in IcPhotoCheckTest).
// The phone reads the text on the IC front photo with ML Kit (IcTextReader.kt), then:
//   1. findIcNumber: looks for a MyKad number (YYMMDD-PB-####) in that text;
//   2. if none is found, PhotoQuality.problem says WHY: too dark, glare, blurry, or just not found.
// It is a hint for the user (fix the photo or the typed number) and for the admin; the server
// compares the numbers itself and the admin still checks the photo by eye.
// =====================================================================================

/** Why the IC number could not be read. [code] is what the server stores (Verification::PHOTO_PROBLEMS). */
enum class IcPhotoProblem(val code: String, val message: String) {
    BLURRY("blurry", "The photo looks blurry. Hold the phone steady, tap the screen to focus, then take it again."),
    DARK("dark", "The photo is too dark. Move to a brighter place or turn on a light, then take it again."),
    GLARE("glare", "There is glare on the card, so the number cannot be read. Tilt the card away from the light, then take it again."),
    NOT_FOUND("not_found", "We could not find the IC number. Make sure it is the FRONT of your MyKad and all 4 corners are in the photo."),
}

/** Result of reading the IC front photo, compared with the number the user typed. */
sealed interface IcPhotoResult {
    data class Match(val number: String) : IcPhotoResult
    data class Mismatch(val number: String) : IcPhotoResult // the photo shows another number
    data class Unreadable(val problem: IcPhotoProblem) : IcPhotoResult
}

object IcNumberReader {
    // OCR often reads these letters instead of digits on a card.
    private val LOOKALIKES = mapOf('O' to '0', 'o' to '0', 'D' to '0', 'Q' to '0', 'I' to '1', 'l' to '1', 'i' to '1', '|' to '1',
        'Z' to '2', 'z' to '2', 'S' to '5', 's' to '5', 'B' to '8', 'G' to '6', 'b' to '6', 'T' to '7')

    private const val D = "[0-9OoDQIli|ZzSsBGbT]"
    // 6 + 2 + 4 characters, with optional spaces / dashes between the groups (MyKad prints 900101-14-5678)
    private val PATTERN = Regex("(?<![0-9])($D{6})\\s*[-–—]?\\s*($D{2})\\s*[-–—]?\\s*($D{4})(?![0-9])")

    /** The first MyKad number in [text] whose first 6 digits are a real date (YYMMDD), as "900101-14-5678", or null. */
    fun findIcNumber(text: String): String? = PATTERN.findAll(text).firstNotNullOfOrNull { m ->
        val (birth, place, serial) = m.destructured.toList().map { group -> group.map { LOOKALIKES[it] ?: it }.joinToString("") }
        if (isDate(birth)) "$birth-$place-$serial" else null
    }

    private fun isDate(yymmdd: String): Boolean {
        val month = yymmdd.substring(2, 4).toInt()
        val day = yymmdd.substring(4, 6).toInt()
        return month in 1..12 && day in 1..31
    }

    /** Compare with the typed number (digits only, so "900101145678" equals "900101-14-5678"). */
    fun compare(read: String?, typed: String, problemIfNone: () -> IcPhotoProblem): IcPhotoResult {
        if (read == null) return IcPhotoResult.Unreadable(problemIfNone())
        return if (read.filter(Char::isDigit) == typed.filter(Char::isDigit)) IcPhotoResult.Match(read) else IcPhotoResult.Mismatch(read)
    }
}

/**
 * Simple photo quality checks on a small grayscale copy of the photo (values 0-255), used only to EXPLAIN a failed read.
 * The limits are rough on purpose: a wrong guess only changes the tip shown, it never blocks anyone.
 */
object PhotoQuality {
    const val DARK_MEAN = 55            // average brightness below this = too dark
    const val GLARE_SHARE = 0.06        // more than 6 % almost-white pixels = glare
    const val BLUR_VARIANCE = 60.0      // edge strength (variance of the Laplacian) below this = blurry

    fun problem(gray: IntArray, width: Int, height: Int): IcPhotoProblem {
        if (gray.isEmpty()) return IcPhotoProblem.NOT_FOUND
        if (gray.average() < DARK_MEAN) return IcPhotoProblem.DARK
        if (gray.count { it >= 250 }.toDouble() / gray.size > GLARE_SHARE) return IcPhotoProblem.GLARE
        if (sharpness(gray, width, height) < BLUR_VARIANCE) return IcPhotoProblem.BLURRY
        return IcPhotoProblem.NOT_FOUND
    }

    /** Variance of the Laplacian: sharp photos have strong edges (high), blurry ones are smooth (low). */
    fun sharpness(gray: IntArray, width: Int, height: Int): Double {
        if (width < 3 || height < 3) return 0.0
        var sum = 0.0
        var sumSq = 0.0
        var n = 0
        for (y in 1 until height - 1) for (x in 1 until width - 1) {
            val i = y * width + x
            val lap = (gray[i - 1] + gray[i + 1] + gray[i - width] + gray[i + width] - 4 * gray[i]).toDouble()
            sum += lap; sumSq += lap * lap; n++
        }
        val mean = sum / n
        return abs(sumSq / n - mean * mean)
    }
}

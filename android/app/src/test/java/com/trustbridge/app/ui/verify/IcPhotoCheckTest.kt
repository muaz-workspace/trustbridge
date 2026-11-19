package com.trustbridge.app.ui.verify

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/** Reading the MyKad number from OCR text, and why a photo could not be read. Run: ./gradlew testDebugUnitTest */
class IcPhotoCheckTest {

    // ---------- Finding the number in the text ML Kit read ----------

    @Test fun findsTheNumberAmongOtherCardText() =
        assertEquals("900101-14-5678", IcNumberReader.findIcNumber("KAD PENGENALAN\nMyKad\n900101-14-5678\nABU BIN ALI\nWARGANEGARA"))

    @Test fun acceptsSpacesOrNoDashes() {
        assertEquals("900101-14-5678", IcNumberReader.findIcNumber("900101 14 5678"))
        assertEquals("900101-14-5678", IcNumberReader.findIcNumber("900101145678"))
    }

    @Test fun fixesLettersOcrConfusesWithDigits() =
        assertEquals("900101-14-5678", IcNumberReader.findIcNumber("9OO1O1-I4-S678"))

    @Test fun ignoresNumbersThatAreNotADate() = assertNull(IcNumberReader.findIcNumber("991399-14-5678"))

    @Test fun ignoresPhoneNumbersAndShortNumbers() {
        assertNull(IcNumberReader.findIcNumber("Tel 012-3456789"))
        assertNull(IcNumberReader.findIcNumber("1234567890123")) // 13 digits: not a MyKad number
    }

    // ---------- Comparing with the typed number ----------

    @Test fun sameDigitsMatchWhateverTheDashes() =
        assertEquals(IcPhotoResult.Match("900101-14-5678"), IcNumberReader.compare("900101-14-5678", "900101145678") { IcPhotoProblem.NOT_FOUND })

    @Test fun otherNumberIsAMismatch() =
        assertEquals(IcPhotoResult.Mismatch("880202-10-5555"), IcNumberReader.compare("880202-10-5555", "900101-14-5678") { IcPhotoProblem.NOT_FOUND })

    @Test fun nothingReadGivesTheReason() =
        assertEquals(IcPhotoResult.Unreadable(IcPhotoProblem.BLURRY), IcNumberReader.compare(null, "900101-14-5678") { IcPhotoProblem.BLURRY })

    // ---------- Why the photo could not be read ----------

    private val w = 40
    private val h = 30
    private fun image(pixel: (x: Int, y: Int) -> Int) = IntArray(w * h) { i -> pixel(i % w, i / w) }

    @Test fun darkPhoto() = assertEquals(IcPhotoProblem.DARK, PhotoQuality.problem(image { _, _ -> 20 }, w, h))

    @Test fun glareOnTheCard() =
        assertEquals(IcPhotoProblem.GLARE, PhotoQuality.problem(image { x, _ -> if (x < 8) 255 else 120 }, w, h))

    @Test fun smoothPhotoIsBlurry() =
        assertEquals(IcPhotoProblem.BLURRY, PhotoQuality.problem(image { x, _ -> 100 + x }, w, h)) // gentle gradient, no edges

    @Test fun sharpPhotoWithoutANumberIsNotFound() =
        assertEquals(IcPhotoProblem.NOT_FOUND, PhotoQuality.problem(image { x, y -> if ((x + y) % 2 == 0) 60 else 200 }, w, h))

    @Test fun everyProblemHasAServerCodeAndATip() {
        assertEquals(listOf("blurry", "dark", "glare", "not_found"), IcPhotoProblem.entries.map { it.code }) // = Verification::PHOTO_PROBLEMS
        IcPhotoProblem.entries.forEach { assert(it.message.endsWith(".")) }
    }
}

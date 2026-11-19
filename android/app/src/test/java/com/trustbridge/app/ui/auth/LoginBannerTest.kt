package com.trustbridge.app.ui.auth

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/** The sliding banner on the Login page. Run: ./gradlew testDebugUnitTest */
class LoginBannerTest {
    private val slides = loginBannerSlides()

    // LoginBanner draws one icon per message, so the list must stay at four.
    @Test fun hasFourSlides() = assertEquals(4, slides.size)

    @Test fun everySlideHasTitleAndNote() =
        assertTrue(slides.all { it.title.isNotBlank() && it.note.isNotBlank() })

    // Only real rules of the system, no invented numbers of users or reviews.
    @Test fun noInventedFigures() =
        assertFalse(slides.any { Regex("""\d{2,}|%|users trust|reviews""").containsMatchIn(it.title + it.note) })

    // Short enough to fit the fixed-height banner on a small phone.
    @Test fun textsAreShort() =
        assertTrue(slides.all { it.title.length <= 30 && it.note.length <= 80 })

    @Test fun slidesChangeEveryFewSeconds() = assertTrue(BANNER_SECONDS in 3..6)

    // Every message has its own photo behind it, all different.
    @Test fun onePhotoPerSlide() {
        assertEquals(slides.size, bannerPhotos.size)
        assertEquals(bannerPhotos.size, bannerPhotos.toSet().size)
    }
}

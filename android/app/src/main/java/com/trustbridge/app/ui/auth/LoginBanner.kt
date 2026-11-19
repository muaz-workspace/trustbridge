package com.trustbridge.app.ui.auth

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.interaction.collectIsDraggedAsState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import com.trustbridge.app.R
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.delay

/** One message of the login banner. Every message is a real rule of the system, nothing invented. */
data class BannerSlide(val title: String, val note: String)

/** Plain Kotlin, unit-tested in LoginBannerTest. Same order as [bannerPhotos]. */
fun loginBannerSlides(): List<BannerSlide> = listOf(
    BannerSlide("Stripe holds the money", "The seller is paid only after the buyer confirms the item."),
    BannerSlide("Every user is verified", "MyKad photos and a face video, checked by an admin."),
    BannerSlide("Not shipped? Full refund", "If the seller does not ship within 5 days, the buyer gets the money back."),
    BannerSlide("Problems are judged fairly", "An admin checks both sides' evidence, then refunds or releases."),
)

/**
 * One real photo behind each message (res/drawable-nodpi/banner_*.webp, cropped to the banner shape).
 * Free photos from Unsplash (Unsplash License, no brand logos); photographers are listed in android/README.md.
 */
internal val bannerPhotos = listOf(R.drawable.banner_pay, R.drawable.banner_verified, R.drawable.banner_parcel, R.drawable.banner_fair)

/** How long each message stays before the banner slides to the next one. */
const val BANNER_SECONDS = 4L

/** Rectangle on the Login page with a photo behind each message; slides to the next one by itself, and can be swiped. */
@Composable
fun LoginBanner() {
    val slides = loginBannerSlides()
    val pager = rememberPagerState { slides.size }
    val dragged by pager.interactionSource.collectIsDraggedAsState()

    // Next message every few seconds; waits while the user is swiping, then starts counting again.
    LaunchedEffect(dragged) {
        if (dragged) return@LaunchedEffect
        while (true) {
            delay(BANNER_SECONDS * 1000)
            pager.animateScrollToPage((pager.currentPage + 1) % slides.size)
        }
    }

    Box(
        Modifier.fillMaxWidth().height(152.dp)
            .clip(MaterialTheme.shapes.medium)
            .background(Color.Black),
    ) {
        HorizontalPager(pager, Modifier.fillMaxSize()) { page ->
            Box(Modifier.fillMaxSize()) {
                Image(painterResource(bannerPhotos[page]), contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize())
                // Flat dark layer (no gradient) so the white text is readable on any photo, light or dark mode.
                Box(Modifier.fillMaxSize().background(Color.Black.copy(alpha = 0.55f)))
                Column(
                    Modifier.align(Alignment.BottomStart).padding(start = 16.dp, end = 16.dp, bottom = 34.dp),
                ) {
                    Text(slides[page].title, style = MaterialTheme.typography.titleMedium, color = Color.White)
                    Text(slides[page].note, style = MaterialTheme.typography.bodyMedium, color = Color.White.copy(alpha = 0.9f))
                }
            }
        }
        // Dots: which message is showing
        Row(Modifier.align(Alignment.BottomCenter).padding(bottom = 10.dp), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            repeat(slides.size) { i ->
                val current = i == pager.currentPage
                Box(
                    Modifier.size(if (current) 8.dp else 6.dp).background(
                        if (current) Color.White else Color.White.copy(alpha = 0.45f),
                        CircleShape,
                    ),
                )
            }
        }
    }
}

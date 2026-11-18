package com.trustbridge.app.ui.deals

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.ui.text.style.TextOverflow
import com.trustbridge.app.ui.components.MoneyText
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import coil3.compose.AsyncImage
import com.trustbridge.app.data.api.DealDto
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Category
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Search
import androidx.compose.material.icons.filled.Star

/** Big item photo you can swipe through, with dots showing which photo is visible. */
@Composable
fun PhotoPager(deal: DealDto) {
    val shape = RoundedCornerShape(12.dp)
    if (deal.photos.isEmpty()) {
        // No photos: large category icon instead
        Box(
            Modifier.fillMaxWidth().height(180.dp).clip(shape).background(MaterialTheme.colorScheme.primaryContainer),
            contentAlignment = Alignment.Center,
        ) {
            Icon(categoryIcon(deal.category), null, tint = MaterialTheme.colorScheme.primary, modifier = Modifier.size(72.dp))
        }
        return
    }

    val pager = rememberPagerState { deal.photos.size }
    Box(Modifier.fillMaxWidth().height(280.dp).clip(shape)) {
        HorizontalPager(pager, Modifier.fillMaxSize()) { page ->
            AsyncImage(deal.photos[page].url, "${deal.title}, photo ${page + 1}", contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize())
        }
        if (deal.photos.size > 1) {
            Row(
                Modifier.align(Alignment.BottomCenter).padding(12.dp)
                    .background(Color.Black.copy(alpha = 0.35f), RoundedCornerShape(50)).padding(horizontal = 8.dp, vertical = 5.dp),
                horizontalArrangement = Arrangement.spacedBy(5.dp),
            ) {
                repeat(deal.photos.size) { i ->
                    Box(Modifier.size(if (i == pager.currentPage) 8.dp else 6.dp).background(Color.White.copy(alpha = if (i == pager.currentPage) 1f else 0.5f), CircleShape))
                }
            }
        }
    }
}

/** Title, price, status and the key terms as small chips. */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun DealSummaryCard(deal: DealDto) {
    // Plain block on the page background (no card): title, price, status tag, terms.
    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Text(deal.title, style = MaterialTheme.typography.headlineSmall, maxLines = 2, overflow = TextOverflow.Ellipsis)
        MoneyText(deal.price, style = MaterialTheme.typography.headlineMedium)
        StatusChip(deal.status)
        FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            deal.myRole?.let { TermChip(Icons.Filled.Person, if (it == "buyer") "You're buying" else "You're selling") }
            TermChip(Icons.Filled.Category, categoryLabel(deal.category))
            TermChip(Icons.Filled.Star, conditionLabel(deal.itemCondition))
            TermChip(Icons.Filled.Search, "${deal.inspectionDays}-day inspection")
        }
        deal.description?.takeIf { it.isNotBlank() }?.let {
            Text(it, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun TermChip(icon: ImageVector, text: String) {
    Row(
        Modifier.background(MaterialTheme.colorScheme.surfaceVariant, RoundedCornerShape(6.dp)).padding(horizontal = 10.dp, vertical = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(icon, null, tint = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.size(14.dp))
        Text(" $text", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurface)
    }
}

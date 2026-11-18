package com.trustbridge.app.ui.deals

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.filled.Inventory2
import androidx.compose.material.icons.filled.Place
import androidx.compose.material.icons.filled.Laptop
import androidx.compose.material.icons.filled.PhoneAndroid
import androidx.compose.material.icons.filled.PhotoCamera
import androidx.compose.material.icons.filled.Watch
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.material.icons.filled.Verified
import androidx.compose.material.icons.filled.WarningAmber
import androidx.compose.material3.Card
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import coil3.compose.AsyncImage
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.data.api.PartyDto
import com.trustbridge.app.ui.theme.Blue
import com.trustbridge.app.ui.theme.Danger
import com.trustbridge.app.ui.theme.Success
import com.trustbridge.app.ui.theme.Warning
import java.text.NumberFormat
import java.util.Locale

/** Options must match the backend (DealController::CATEGORIES / CONDITIONS). */
val CATEGORIES = listOf("camera" to "Camera", "laptop" to "Laptop", "phone" to "Phone", "watch" to "Watch", "other" to "Other")
val CONDITIONS = listOf("new" to "New", "like_new" to "Like new", "good" to "Good", "fair" to "Fair")

fun categoryLabel(code: String) = CATEGORIES.firstOrNull { it.first == code }?.second ?: code
fun conditionLabel(code: String) = CONDITIONS.firstOrNull { it.first == code }?.second ?: code

/** "4500.00" -> "RM4,500.00" */
fun formatPrice(price: String): String =
    "RM" + NumberFormat.getNumberInstance(Locale.US).apply { minimumFractionDigits = 2; maximumFractionDigits = 2 }
        .format(price.toBigDecimalOrNull() ?: java.math.BigDecimal.ZERO)

/** "2026-11-17T13:32:55.000000Z" -> "17 Nov 2026, 9:32 PM" in the phone's time zone. */
fun formatDateTime(iso: String?): String {
    if (iso == null) return "-"
    return runCatching {
        java.time.OffsetDateTime.parse(iso)
            .atZoneSameInstant(java.time.ZoneId.systemDefault())
            .format(java.time.format.DateTimeFormatter.ofPattern("d MMM yyyy, h:mm a", Locale.ENGLISH))
    }.getOrDefault(iso)
}

/** Friendly words + colour for each deal status. */
fun statusLabel(status: String): Pair<String, Color> = when (status) {
    "PENDING_ACCEPTANCE" -> "Waiting for other party" to Color(0xFF6B7280)
    "AWAITING_PAYMENT" -> "Waiting for payment" to Warning
    "PAYMENT_PENDING" -> "Payment in progress" to Warning
    "FUNDS_HELD" -> "Funds held" to Blue
    "SHIPPED" -> "Shipped" to Blue
    "COMPLETED" -> "Completed" to Success
    "DISPUTED" -> "Disputed" to Danger
    "REFUNDED" -> "Refunded" to Color(0xFF6B7280)
    "CANCELLED" -> "Cancelled" to Color(0xFF6B7280)
    else -> status to Color(0xFF6B7280)
}

/** "● Shipped" in the status colour on a light background of the same colour. */
@Composable
fun StatusChip(status: String) {
    val (label, color) = statusLabel(status)
    Row(
        Modifier.background(color.copy(alpha = 0.12f), RoundedCornerShape(50)).padding(horizontal = 10.dp, vertical = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.size(6.dp).background(color, androidx.compose.foundation.shape.CircleShape))
        Spacer(Modifier.width(6.dp))
        Text(label, color = color, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold)
    }
}

/** Icon for each category (shown when a deal has no photo). */
fun categoryIcon(code: String): ImageVector = when (code) {
    "camera" -> Icons.Filled.PhotoCamera
    "laptop" -> Icons.Filled.Laptop
    "phone" -> Icons.Filled.PhoneAndroid
    "watch" -> Icons.Filled.Watch
    else -> Icons.Filled.Inventory2
}

/** Item photo (or the category icon on a soft blue tile when the deal has no photos). */
@Composable
fun DealThumbnail(deal: DealDto, size: Int = 64) {
    val url = deal.photos.firstOrNull()?.url
    Box(
        Modifier.size(size.dp).clip(RoundedCornerShape(14.dp)).background(MaterialTheme.colorScheme.primaryContainer),
        contentAlignment = Alignment.Center,
    ) {
        if (url != null) {
            AsyncImage(model = url, contentDescription = deal.title, contentScale = ContentScale.Crop, modifier = Modifier.size(size.dp))
        } else {
            Icon(categoryIcon(deal.category), null, tint = MaterialTheme.colorScheme.primary, modifier = Modifier.size((size * 0.45f).dp))
        }
    }
}

/** One row in "My deals": photo, title, "Buying · BQFU48", status, and the price on the right. */
@Composable
fun DealCard(deal: DealDto, onClick: () -> Unit) {
    Card(onClick = onClick, modifier = Modifier.fillMaxWidth()) {
        Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
            DealThumbnail(deal)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(deal.title, style = MaterialTheme.typography.titleMedium, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(
                    "${when (deal.myRole) { "buyer" -> "Buying"; "seller" -> "Selling"; else -> "Viewing" }} · ${deal.code}",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                StatusChip(deal.status)
            }
            Spacer(Modifier.width(8.dp))
            Text(formatPrice(deal.price), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.primary)
        }
    }
}

/** "★ 4.8 (12)" from past deals, or "New" for someone nobody has rated yet. */
@Composable
fun RatingBadge(rating: com.trustbridge.app.data.api.RatingDto) {
    val average = rating.average
    Text(
        if (average == null) "New" else "★ %.1f (%d)".format(average, rating.count),
        style = MaterialTheme.typography.labelMedium,
        color = if (average == null) MaterialTheme.colorScheme.onSurfaceVariant else Warning,
        fontWeight = FontWeight.SemiBold,
    )
}

/** "Ali Seller ✓ Verified" or a red "Flagged by admin" warning (DESIGN.md section 6). */
@Composable
fun PartyLine(label: String, party: PartyDto, onClick: ((Long) -> Unit)? = null) {
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Row(
            verticalAlignment = Alignment.CenterVertically,
            modifier = if (onClick != null) Modifier.clickable { onClick(party.id) } else Modifier,
        ) {
            com.trustbridge.app.ui.components.Avatar(party.name, party.avatarUrl, size = 32)
            Spacer(Modifier.width(8.dp))
            Text("$label: ", style = MaterialTheme.typography.bodyMedium)
            Text(party.name, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold)
            if (party.isVerified) {
                Spacer(Modifier.width(6.dp))
                Icon(Icons.Filled.Verified, null, tint = Success, modifier = Modifier.size(18.dp))
                Text(" Verified", color = Success, style = MaterialTheme.typography.labelMedium)
            }
            Spacer(Modifier.width(8.dp))
            RatingBadge(party.rating)
            if (onClick != null) {
                Spacer(Modifier.weight(1f))
                Icon(Icons.AutoMirrored.Filled.KeyboardArrowRight, "View profile")
            }
        }
        party.area?.let { area ->
            Row(Modifier.padding(start = 40.dp), verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Filled.Place, null, tint = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.size(14.dp))
                Spacer(Modifier.width(4.dp))
                // "Kajang, Selangor · GPS, detected 2 days ago" (from the phone's GPS, cannot be typed)
                val detected = com.trustbridge.app.ui.location.AreaLocator.detectedLabel(parseInstant(party.areaUpdatedAt))
                Text(
                    listOfNotNull(area, detected?.let { "GPS, $it" }).joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
        if (party.isFlagged) {
            Row(
                Modifier.fillMaxWidth().background(Danger.copy(alpha = 0.1f), RoundedCornerShape(8.dp)).padding(10.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Icon(Icons.Filled.WarningAmber, null, tint = Danger)
                Spacer(Modifier.width(8.dp))
                Text(
                    "Flagged by admin. This user was reported for suspicious behaviour. Trade with extra care.",
                    color = Danger, style = MaterialTheme.typography.bodySmall,
                )
            }
        }
    }
}

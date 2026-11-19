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
import com.trustbridge.app.ui.components.MoneyText
import com.trustbridge.app.ui.components.StatusTag
import com.trustbridge.app.ui.components.moneyNumber
import com.trustbridge.app.ui.theme.Blue
import com.trustbridge.app.ui.theme.Danger
import com.trustbridge.app.ui.theme.Success
import com.trustbridge.app.ui.theme.Warning
import com.trustbridge.app.ui.theme.dangerColor
import com.trustbridge.app.ui.theme.successColor
import com.trustbridge.app.ui.theme.warningColor
import com.trustbridge.app.ui.theme.tealText
import java.util.Locale

/** Options must match the backend (DealController::CATEGORIES / CONDITIONS). */
val CATEGORIES = listOf("camera" to "Camera", "laptop" to "Laptop", "phone" to "Phone", "watch" to "Watch", "other" to "Other")
val CONDITIONS = listOf("new" to "New", "like_new" to "Like new", "good" to "Good", "fair" to "Fair")

fun categoryLabel(code: String) = CATEGORIES.firstOrNull { it.first == code }?.second ?: code
fun conditionLabel(code: String) = CONDITIONS.firstOrNull { it.first == code }?.second ?: code

/** "4500.00" -> "RM4,500.00" */
fun formatPrice(price: String): String = "RM " + moneyNumber(price)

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
    "RETURN_REQUESTED" -> "Item to send back" to Warning
    "RETURN_SHIPPED" -> "Item on its way back" to Warning
    "REFUNDED" -> "Refunded" to Color(0xFF6B7280)
    "CANCELLED" -> "Cancelled" to Color(0xFF6B7280)
    else -> status to Color(0xFF6B7280)
}

/** The status colour, brighter in dark mode so the tag text stays readable on the dark card. */
@Composable
fun statusColor(status: String): Color {
    val light = statusLabel(status).second
    if (!androidx.compose.foundation.isSystemInDarkTheme()) return light
    return when (light) {
        Blue -> Color(0xFF93B4FF)
        Success -> successColor()
        Warning -> warningColor()
        Danger -> dangerColor()
        else -> Color(0xFF98A2B3)
    }
}

/** Status label in the status colour on a light tint of the same colour. */
@Composable
fun StatusChip(status: String) {
    StatusTag(statusLabel(status).first, statusColor(status))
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
fun DealThumbnail(deal: DealDto, size: Int = 48, corner: Int = 8) {
    val url = deal.photos.firstOrNull()?.url
    Box(
        Modifier.size(size.dp).clip(RoundedCornerShape(corner.dp)).background(MaterialTheme.colorScheme.primaryContainer),
        contentAlignment = Alignment.Center,
    ) {
        if (url != null) {
            AsyncImage(model = url, contentDescription = deal.title, contentScale = ContentScale.Crop, modifier = Modifier.size(size.dp))
        } else {
            Icon(categoryIcon(deal.category), null, tint = MaterialTheme.colorScheme.primary, modifier = Modifier.size((size * 0.45f).dp))
        }
    }
}

/**
 * One flat row in "My deals": 48dp photo, title, status tag with "Buying · BQFU48", price on the right.
 * No card of its own: the caller puts rows inside one OutlinedCard with dividers.
 */
@Composable
fun DealCard(deal: DealDto, onClick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().clickable(onClick = onClick).padding(12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        DealThumbnail(deal, size = 48, corner = 8)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text(deal.title, style = MaterialTheme.typography.titleSmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(
                "${when (deal.myRole) { "buyer" -> "Buying"; "seller" -> "Selling"; else -> "Viewing" }} · ${deal.code}",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
            )
            StatusChip(deal.status)
        }
        Spacer(Modifier.width(8.dp))
        MoneyText(deal.price, style = MaterialTheme.typography.titleSmall)
    }
}

/** "★ 4.8 (12)" from past deals, or "New" for someone nobody has rated yet. */
@Composable
fun RatingBadge(rating: com.trustbridge.app.data.api.RatingDto) {
    val average = rating.average
    Text(
        if (average == null) "New" else "★ %.1f (%d)".format(average, rating.count),
        style = MaterialTheme.typography.labelMedium,
        maxLines = 1,
        color = MaterialTheme.colorScheme.onSurfaceVariant,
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
            // Name and rating take the remaining width; the rating sits on its own line so it never wraps
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text("$label: ", style = MaterialTheme.typography.bodyMedium)
                    Text(party.name, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                    if (party.isVerified) {
                        Spacer(Modifier.width(6.dp))
                        Icon(Icons.Filled.Verified, null, tint = tealText(), modifier = Modifier.size(18.dp))
                        Text(" Verified", color = tealText(), style = MaterialTheme.typography.labelMedium, maxLines = 1)
                    }
                }
                RatingBadge(party.rating)
            }
            if (onClick != null) {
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
                Icon(Icons.Filled.WarningAmber, null, tint = dangerColor())
                Spacer(Modifier.width(8.dp))
                Text(
                    "Flagged by admin. This user was reported for suspicious behaviour. Trade with extra care.",
                    color = dangerColor(), style = MaterialTheme.typography.bodySmall,
                )
            }
        }
    }
}

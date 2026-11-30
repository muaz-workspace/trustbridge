package com.trustbridge.app.ui.deals

import android.content.ClipData
import android.content.Intent
import android.net.Uri
import android.widget.Toast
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
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.Download
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.ClipEntry
import androidx.compose.ui.platform.LocalClipboard
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.unit.dp
import coil3.compose.AsyncImage
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.data.api.DisputeDto
import com.trustbridge.app.data.api.SellerPayoutDto
import com.trustbridge.app.data.api.ShipmentDto
import com.trustbridge.app.data.api.TimelineDto
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.QrCode
import com.trustbridge.app.ui.components.downloadAndOpenPdf
import com.trustbridge.app.ui.location.rememberShareArea
import com.trustbridge.app.ui.theme.dangerColor
import com.trustbridge.app.ui.theme.successColor
import com.trustbridge.app.ui.theme.warningColor
import kotlinx.coroutines.launch

// Deal Detail: the information cards under the action panel, one composable per card.
// They only show data; every action goes through DealDetailViewModel.

/** Still waiting for the other person: share link, share buttons and an optional QR code. */
@Composable
internal fun InviteCard(deal: DealDto) {
    var showQr by remember { mutableStateOf(false) }
    OutlinedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text("Invite the ${deal.openRole}", style = MaterialTheme.typography.titleMedium)
            if (showQr) deal.shareUrl?.let { QrCode(it, sizeDp = 180) }
            ShareDealButtons(deal)
            if (deal.shareUrl != null) TextButton(shape = MaterialTheme.shapes.small, onClick = { showQr = !showQr }) { Text(if (showQr) "Hide QR code" else "Show QR code") }
        }
    }
}

/** Seller and buyer (tap to open their trust profile), plus "Detect" if my own area is not shared yet. */
@Composable
internal fun PeopleCard(deal: DealDto, onPartyClick: (Long) -> Unit, onSharePosition: (latitude: Double, longitude: Double) -> Unit) {
    OutlinedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            deal.seller?.let { PartyLine(if (deal.myRole == "seller") "Seller (you)" else "Seller", it, onClick = onPartyClick) }
                ?: Text("Seller: waiting for someone to join")
            deal.buyer?.let { PartyLine(if (deal.myRole == "buyer") "Buyer (you)" else "Buyer", it, onClick = onPartyClick) }
                ?: Text("Buyer: waiting for someone to join")

            // My own area is not shared yet: offer it here, where it matters
            val me = if (deal.myRole == "seller") deal.seller else deal.buyer
            if (me != null && me.area == null && !deal.isFinalStatus()) {
                val shareArea = rememberShareArea(onPosition = onSharePosition)
                Row(
                    Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.secondaryContainer, RoundedCornerShape(8.dp)).padding(start = 12.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text(
                        "Show the other person your town and state, detected by GPS.",
                        style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSecondaryContainer,
                        modifier = Modifier.weight(1f),
                    )
                    TextButton(shape = MaterialTheme.shapes.small, onClick = shareArea.start, enabled = !shareArea.busy) { Text(if (shareArea.busy) "Detecting…" else "Detect") }
                }
            }
        }
    }
}

/** Courier, tracking, serial no., proof photo and the buyer's unboxing video. */
@Composable
internal fun ShippingSection(s: ShipmentDto, inspectionEndsAt: String?) {
    InfoSection("Shipping") {
        TrackingRow(s.courier, s.trackingNumber, s.trackingUrl)
        s.serialNumber?.let { Text("Serial no. / IMEI: $it", style = MaterialTheme.typography.bodyMedium) }
        Text("Shipped ${formatDateTime(s.shippedAt)}", style = MaterialTheme.typography.bodySmall)
        inspectionEndsAt?.let { Text("Buyer can report a problem until ${formatDateTime(it)}", style = MaterialTheme.typography.bodySmall) }
        s.proofPhotoUrl?.let { AsyncImage(it, "Shipping proof", contentScale = ContentScale.Crop, modifier = Modifier.size(120.dp).clip(RoundedCornerShape(10.dp))) }
        // Buyer's unboxing video (the seller gets the link only once there is a dispute)
        Text(
            s.unboxingUploadedAt?.let { "Unboxing video recorded ${formatDateTime(it)}" } ?: "Unboxing video: not recorded yet",
            style = MaterialTheme.typography.bodySmall,
        )
        s.unboxingVideoUrl?.let { url ->
            val context = LocalContext.current
            OutlinedButton(shape = MaterialTheme.shapes.small, onClick = {
                // Opens the phone's video player; the signed link works without the login token.
                // Some phones have no app for a video link: fall back to the browser, then say so.
                val uri = Uri.parse(url)
                runCatching { context.startActivity(Intent(Intent.ACTION_VIEW).setDataAndType(uri, "video/mp4")) }
                    .recoverCatching { context.startActivity(Intent(Intent.ACTION_VIEW, uri)) }
                    .onFailure { Toast.makeText(context, "No app on this phone can play the video.", Toast.LENGTH_LONG).show() }
            }) { Text("Watch unboxing video") }
        }
    }
}

/** The dispute: reason, both sides' evidence, admin decision, returned parcel, police hold, admin questions. */
@Composable
internal fun DisputeSection(d: DisputeDto) {
    InfoSection("Dispute (${d.status})") {
        Text("Reason: ${d.reason.replace('_', ' ')}", fontWeight = FontWeight.SemiBold)
        Text(d.description)
        d.sellerResponse?.let { Text("Seller's response: $it") }
        if (d.evidence.isNotEmpty()) {
            LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                items(d.evidence, key = { it.id }) { ev ->
                    Column(horizontalAlignment = Alignment.CenterHorizontally) {
                        AsyncImage(ev.url, "Evidence from ${ev.from}", contentScale = ContentScale.Crop, modifier = Modifier.size(96.dp).clip(RoundedCornerShape(10.dp)))
                        Text("from ${ev.from}", style = MaterialTheme.typography.labelSmall)
                    }
                }
            }
        }
        if (d.decision != null) {
            Text(
                when (d.decision) {
                    "refund" -> "Admin decision: full refund to the buyer"
                    "refund_after_return" -> "Admin decision: refund after the item is sent back"
                    else -> "Admin decision: money released to the seller"
                },
                color = if (d.decision == "release") successColor() else warningColor(), fontWeight = FontWeight.SemiBold,
            )
            d.decisionReason?.let { Text("Reason: $it") }
        }
        d.returnParcel?.let { back ->
            Text("Item sent back", fontWeight = FontWeight.SemiBold)
            TrackingRow(back.courier, back.trackingNumber, back.trackingUrl)
            Text("Sent back ${formatDateTime(back.shippedAt)}", style = MaterialTheme.typography.bodySmall)
            back.proofPhotoUrl?.let { AsyncImage(it, "Return parcel", contentScale = ContentScale.Crop, modifier = Modifier.size(120.dp).clip(RoundedCornerShape(10.dp))) }
        }
        d.returnProblem?.let { Text("Seller: problem with the returned item: $it", color = dangerColor()) }
        d.policeHold?.let { hold ->
            Text("On police hold since ${formatDateTime(hold.since)}: the money stays held until the admin decides.", fontWeight = FontWeight.SemiBold)
            hold.uploads.forEach { u ->
                Text("${if (u.mine) "You" else "The ${u.from}"} uploaded the police ${u.kind} (${u.reportNumber})", style = MaterialTheme.typography.bodySmall)
            }
        }
        d.requests.filter { it.answer != null }.forEach { q ->
            Text("Admin asked: ${q.question}", style = MaterialTheme.typography.bodySmall)
            Text("Your answer: ${q.answer}")
        }
    }
}

/** After COMPLETED: whether TrustBridge has sent the money to the seller's bank yet. */
@Composable
internal fun SellerPayoutSection(p: SellerPayoutDto) {
    InfoSection("Seller payout") {
        Text(
            if (p.status == "paid") "TrustBridge has paid the seller (${formatDateTime(p.paidAt)})."
            else "TrustBridge will transfer the money to the seller's bank account.",
        )
        p.reference?.let { Text("Bank reference: $it", style = MaterialTheme.typography.bodySmall) }
    }
}

/**
 * Downloads a PDF from a signed link and opens it (receipt, police report pack).
 * [onError] gets the message when the download fails.
 */
@Composable
internal fun PdfDownloadButton(url: String, fileName: String, label: String, onError: (String) -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var downloading by remember { mutableStateOf(false) }
    OutlinedButton(
        shape = MaterialTheme.shapes.small,
        onClick = {
            downloading = true
            scope.launch {
                downloadAndOpenPdf(context, url, fileName)?.let(onError)
                downloading = false
            }
        },
        enabled = !downloading,
        modifier = Modifier.fillMaxWidth(),
    ) {
        Icon(Icons.Filled.Download, null); Spacer(Modifier.width(8.dp))
        Text(if (downloading) "Downloading..." else label)
    }
}

/**
 * Disputed / refunded deals: proof of what happened, to take to the police. No IC or bank details of the
 * other person (PDPA): the police ask TrustBridge for those officially, quoting the case reference in the PDF.
 */
@Composable
internal fun ReportPackSection(deal: DealDto, url: String, onError: (String) -> Unit) {
    InfoSection("Report to the police") {
        Text(
            "Think you were scammed? Download this case file and take it to the police (or the CCID). " +
                "It shows the deal, the timeline and the case reference TB-CASE-${deal.code}. " +
                "The police can then ask TrustBridge for the other person's verified identity.",
            style = MaterialTheme.typography.bodyMedium,
        )
        PdfDownloadButton(url, "TrustBridge-report-pack-${deal.code}.pdf", "Download report pack (PDF)", onError)
    }
}

/** The ratings both parties gave each other for this deal (shown once at least one exists). */
@Composable
internal fun RatingsSection(deal: DealDto) {
    val reviews = deal.reviews ?: return
    if (reviews.mine == null && reviews.theirs == null) return
    val other = if (deal.myRole == "buyer") "seller" else "buyer"
    InfoSection("Ratings") {
        reviews.mine?.let { Text("You rated the $other ${stars(it.rating)}" + (it.comment?.let { c -> ": \"$c\"" } ?: "")) }
        reviews.theirs?.let { Text("The $other rated you ${stars(it.rating)}" + (it.comment?.let { c -> ": \"$c\"" } ?: "")) }
    }
}

/** Every status change of the deal: who, when, and the note (the server's transaction_events). */
@Composable
internal fun HistorySection(timeline: List<TimelineDto>) {
    InfoSection("History") {
        timeline.forEach { e ->
            Row(verticalAlignment = Alignment.Top) {
                Box(Modifier.padding(top = 6.dp).size(10.dp).background(statusColor(e.toStatus), CircleShape))
                Spacer(Modifier.width(10.dp))
                Column {
                    Text(statusLabel(e.toStatus).first, fontWeight = FontWeight.SemiBold)
                    Text("${e.actor} · ${formatDateTime(e.at)}", style = MaterialTheme.typography.bodySmall)
                    e.note?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                }
            }
        }
    }
}

/** A titled flat card (Shipping, Dispute, Seller payout, Ratings, History). */
@Composable
private fun InfoSection(title: String, content: @Composable () -> Unit) {
    OutlinedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(title, style = MaterialTheme.typography.titleMedium)
            content()
        }
    }
}

/** "Pos Laju" on one line, the full tracking number under it (wraps, never cut). Tap the number to track, or copy it. */
@Composable
private fun TrackingRow(courier: String, number: String, url: String?) {
    val context = LocalContext.current
    val clipboard = LocalClipboard.current
    val scope = rememberCoroutineScope()
    Column {
        Text("$courier · tracking number", style = MaterialTheme.typography.bodyMedium)
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(
                number,
                color = MaterialTheme.colorScheme.primary,
                fontWeight = FontWeight.SemiBold,
                textDecoration = TextDecoration.Underline,
                modifier = (if (url != null) Modifier.clickable { openInBrowserTab(context, url) } else Modifier).weight(1f),
            )
            IconButton(onClick = {
                scope.launch { clipboard.setClipEntry(ClipEntry(ClipData.newPlainText("Tracking number", number))) }
                Toast.makeText(context, "Tracking number copied", Toast.LENGTH_SHORT).show()
            }) { Icon(Icons.Filled.ContentCopy, "Copy tracking number", modifier = Modifier.size(18.dp)) }
        }
    }
}

private fun stars(rating: Int) = "★".repeat(rating) + "☆".repeat(5 - rating)

private fun DealDto.isFinalStatus() = status in listOf("COMPLETED", "REFUNDED", "CANCELLED")

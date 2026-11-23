package com.trustbridge.app.ui.deals

import androidx.compose.ui.platform.ClipEntry
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.platform.LocalClipboard
import androidx.compose.ui.platform.LocalContext
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.Download
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Star
import androidx.compose.material.icons.filled.StarBorder
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LifecycleResumeEffect
import androidx.lifecycle.viewModelScope
import coil3.compose.AsyncImage
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.theme.dangerColor
import com.trustbridge.app.ui.theme.successColor
import com.trustbridge.app.ui.theme.warningColor
import kotlinx.coroutines.launch

class DealDetailViewModel(
    private val deals: DealRepository,
    val dealId: Long,
    private val profile: com.trustbridge.app.data.ProfileRepository? = null,
) : ViewModel() {
    var deal by mutableStateOf<DealDto?>(null)
    var loading by mutableStateOf(false)
    var busy by mutableStateOf(false)       // an action (pay / cancel) is running
    var error by mutableStateOf<String?>(null)

    fun load() {
        loading = true
        viewModelScope.launch {
            when (val r = deals.deal(dealId)) {
                is ApiResult.Success -> { deal = r.data; error = null }
                is ApiResult.Error -> error = r.message
            }
            loading = false
        }
    }

    /** Asks the server for a Stripe Checkout page. The deal is NOT paid yet after this. */
    fun pay(onCheckoutUrl: (String) -> Unit) {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.pay(dealId)) {
                is ApiResult.Success -> { deal = r.data.deal; onCheckoutUrl(r.data.checkoutUrl) }
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    /** A12: buyer confirms the item is OK. The money is released (seller payout becomes pending). */
    fun confirm() {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.confirm(dealId)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    /** Dispute: propose how to settle it, or answer the other party's proposal (accept / decline / withdraw). */
    fun proposeAgreement(outcome: String, note: String) {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.proposeAgreement(dealId, outcome, note)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    fun answerAgreement(agreementId: Long, answer: String) {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.answerAgreement(agreementId, answer)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    /** Refund after return: seller confirms the item came back. The buyer is refunded. */
    fun confirmReturn() {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.confirmReturn(dealId)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    /** Rate the other party after the deal ended (once). */
    fun review(rating: Int, comment: String) {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.review(dealId, rating, comment)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    /** "Detect my location" from the People card; reload so my line shows it. */
    fun shareArea(latitude: Double, longitude: Double) = viewModelScope.launch {
        when (val r = profile?.setArea(latitude, longitude)) {
            is ApiResult.Success -> load()
            is ApiResult.Error -> error = r.fieldErrors["latitude"] ?: r.message
            null -> Unit
        }
    }

    fun cancel(reason: String) {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.cancel(dealId, reason)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }
}

/** A9 Deal Detail: everything about one deal + the action(s) the current user can take now. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DealDetailScreen(
    vm: DealDetailViewModel,
    onPay: (checkoutUrl: String) -> Unit,
    onShip: () -> Unit,
    onDispute: () -> Unit,
    onRespond: (disputeId: Long) -> Unit,
    onPartyClick: (userId: Long) -> Unit,
    onBack: () -> Unit,
    onSendBack: () -> Unit = {},      // refund after return: buyer sends the item back
    onAnswer: (requestId: Long, question: String) -> Unit = { _, _ -> }, // answer an admin question
    onPoliceUpload: (disputeId: Long, kind: String) -> Unit = { _, _ -> }, // police hold: report, then result
    onChat: () -> Unit = {},                                                // chat with the other party
    onRequestDetails: (otherRole: String) -> Unit = {},                     // ask the admin for the other party's details
    onReturnProblem: () -> Unit = {}, // refund after return: seller reports the returned item is not right
    onRecordUnboxing: () -> Unit = {}, // buyer records the unboxing video (needed before confirm / dispute)
) {
    // Reload every time the screen is shown again (e.g. after coming back from the Stripe page).
    LifecycleResumeEffect(Unit) {
        vm.load()
        onPauseOrDispose { }
    }
    var cancelDialog by remember { mutableStateOf(false) }
    var confirmDialog by remember { mutableStateOf(false) }
    var returnDialog by remember { mutableStateOf(false) } // seller: "item received back?"
    // Fingerprint / phone PIN before paying or releasing money (MoneyGuard.kt)
    val guard = com.trustbridge.app.ui.security.rememberMoneyGuard()
    var reviewDialog by remember { mutableStateOf(false) }

    Scaffold(topBar = {
        // Plain bar in the page colour (no tint, no shadow)
        TopAppBar(
            colors = TopAppBarDefaults.topAppBarColors(containerColor = MaterialTheme.colorScheme.background, scrolledContainerColor = MaterialTheme.colorScheme.background),
            title = { Text(vm.deal?.let { "Deal ${it.code}" } ?: "Deal") },
            navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back") } },
            actions = { IconButton(onClick = vm::load) { Icon(Icons.Filled.Refresh, "Refresh") } },
        )
    }, containerColor = MaterialTheme.colorScheme.background) { padding ->
        val deal = vm.deal
        if (deal == null) {
            Box(Modifier.padding(padding).fillMaxSize(), contentAlignment = Alignment.Center) {
                if (vm.error != null) ErrorText(vm.error) else CircularProgressIndicator()
            }
            return@Scaffold
        }

        Column(
            Modifier.padding(padding).fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            // ---- Item: swipeable photos + title / price card (DealHero.kt) ----
            PhotoPager(deal)
            DealSummaryCard(deal)

            // ---- Progress tracker + countdown (DealProgress.kt) ----
            DealProgressCard(deal)

            // ---- What happens now + the action buttons ----
            ActionPanel(
                deal, vm,
                onPay = {
                    guard("Confirm payment", "Pay ${formatPrice(deal.price)} for ${deal.title}") { vm.pay(onPay) }
                },
                onCancel = { cancelDialog = true },
                onShip = onShip,
                onConfirm = { confirmDialog = true },
                onDispute = onDispute,
                onRespond = { deal.dispute?.let { onRespond(it.id) } },
                onReview = { reviewDialog = true },
                onSendBack = onSendBack,
                onAnswer = {
                    deal.dispute?.requests?.firstOrNull { it.answeredAt == null }?.let { q -> onAnswer(q.id, q.question) }
                },
                onConfirmReturn = { returnDialog = true },
                onPoliceUpload = { deal.dispute?.let { d -> onPoliceUpload(d.id, policeUploadKind(d)) } },
                onReturnProblem = onReturnProblem,
                onRecordUnboxing = onRecordUnboxing,
            )

            // ---- Chat with the other party (+ agreement during a dispute) ----
            if (deal.chatOpen) {
                OutlinedButton(shape = MaterialTheme.shapes.small, onClick = onChat, modifier = Modifier.fillMaxWidth()) {
                    Text(com.trustbridge.app.ui.chat.chatButtonLabel(if (deal.myRole == "seller") "buyer" else "seller", deal.chatUnread))
                }
            }
            if (deal.status == "DISPUTED" && deal.dispute?.status == "open") AgreementCard(deal, vm)
            // After payment, either side can ask the admin for the other's details (name + phone, later IC with a police report)
            if (deal.chatOpen && deal.paidAt != null) {
                val otherRole = if (deal.myRole == "seller") "buyer" else "seller"
                TextButton(shape = MaterialTheme.shapes.small, onClick = { onRequestDetails(otherRole) }, modifier = Modifier.fillMaxWidth()) {
                    Text("Request the $otherRole's details")
                }
            }

            // ---- Invite (still waiting for the other person to join) ----
            if (deal.status == "PENDING_ACCEPTANCE" && deal.openRole != null) {
                var showQr by remember { mutableStateOf(false) }
                OutlinedCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Text("Invite the ${deal.openRole}", style = MaterialTheme.typography.titleMedium)
                        if (showQr) deal.shareUrl?.let { com.trustbridge.app.ui.components.QrCode(it, sizeDp = 180) }
                        ShareDealButtons(deal)
                        if (deal.shareUrl != null) TextButton(shape = MaterialTheme.shapes.small, onClick = { showQr = !showQr }) { Text(if (showQr) "Hide QR code" else "Show QR code") }
                    }
                }
            }

            // ---- People ----
            OutlinedCard(Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    deal.seller?.let { PartyLine(if (deal.myRole == "seller") "Seller (you)" else "Seller", it, onClick = onPartyClick) }
                        ?: Text("Seller: waiting for someone to join")
                    deal.buyer?.let { PartyLine(if (deal.myRole == "buyer") "Buyer (you)" else "Buyer", it, onClick = onPartyClick) }
                        ?: Text("Buyer: waiting for someone to join")

                    // My own area is not shared yet: offer it here, where it matters
                    val me = if (deal.myRole == "seller") deal.seller else deal.buyer
                    if (me != null && me.area == null && !deal.isFinalStatus()) {
                        val shareArea = com.trustbridge.app.ui.location.rememberShareArea(onPosition = vm::shareArea)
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

            deal.shipment?.let { s ->
                InfoSection("Shipping") {
                    TrackingRow(s.courier, s.trackingNumber, s.trackingUrl)
                    s.serialNumber?.let { Text("Serial no. / IMEI: $it", style = MaterialTheme.typography.bodyMedium) }
                    Text("Shipped ${formatDateTime(s.shippedAt)}", style = MaterialTheme.typography.bodySmall)
                    deal.inspectionEndsAt?.let { Text("Buyer can report a problem until ${formatDateTime(it)}", style = MaterialTheme.typography.bodySmall) }
                    s.proofPhotoUrl?.let { AsyncImage(it, "Shipping proof", contentScale = ContentScale.Crop, modifier = Modifier.size(120.dp).clip(RoundedCornerShape(10.dp))) }
                    // Buyer's unboxing video (the seller gets the link only once there is a dispute)
                    Text(
                        s.unboxingUploadedAt?.let { "Unboxing video recorded ${formatDateTime(it)}" } ?: "Unboxing video: not recorded yet",
                        style = MaterialTheme.typography.bodySmall,
                    )
                    s.unboxingVideoUrl?.let { url ->
                        val context = androidx.compose.ui.platform.LocalContext.current
                        OutlinedButton(shape = MaterialTheme.shapes.small, onClick = {
                            // Opens the phone's video player; the signed link works without the login token.
                            runCatching {
                                context.startActivity(android.content.Intent(android.content.Intent.ACTION_VIEW).setDataAndType(android.net.Uri.parse(url), "video/mp4"))
                            }
                        }) { Text("Watch unboxing video") }
                    }
                }
            }

            deal.dispute?.let { d ->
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

            deal.sellerPayout?.let { p ->
                InfoSection("Seller payout") {
                    Text(
                        if (p.status == "paid") "TrustBridge has paid the seller (${formatDateTime(p.paidAt)})."
                        else "TrustBridge will transfer the money to the seller's bank account.",
                    )
                    p.reference?.let { Text("Bank reference: $it", style = MaterialTheme.typography.bodySmall) }
                }
            }

            // ---- Receipt (finished deals) ----
            deal.receiptUrl?.let { url ->
                val ctx = androidx.compose.ui.platform.LocalContext.current
                val scope = androidx.compose.runtime.rememberCoroutineScope()
                var downloading by remember { mutableStateOf(false) }
                OutlinedButton(
                    shape = MaterialTheme.shapes.small,
                    onClick = {
                        downloading = true
                        scope.launch {
                            com.trustbridge.app.ui.components.downloadAndOpenPdf(ctx, url, "TrustBridge-receipt-${deal.code}.pdf")
                                ?.let { vm.error = it }
                            downloading = false
                        }
                    },
                    enabled = !downloading,
                    modifier = Modifier.fillMaxWidth(),
                ) {
                    Icon(Icons.Filled.Download, null); Spacer(Modifier.width(8.dp))
                    Text(if (downloading) "Downloading..." else "Download receipt (PDF)")
                }
            }

            // ---- Police report pack (disputed / refunded deals) ----
            // Proof of what happened, to take to the police. No IC or bank details of the other person (PDPA):
            // the police ask TrustBridge for those officially, quoting the case reference in the PDF.
            deal.reportPackUrl?.let { url ->
                val ctx = androidx.compose.ui.platform.LocalContext.current
                val scope = androidx.compose.runtime.rememberCoroutineScope()
                var downloading by remember { mutableStateOf(false) }
                InfoSection("Report to the police") {
                    Text(
                        "Think you were scammed? Download this case file and take it to the police (or the CCID). " +
                            "It shows the deal, the timeline and the case reference TB-CASE-${deal.code}. " +
                            "The police can then ask TrustBridge for the other person's verified identity.",
                        style = MaterialTheme.typography.bodyMedium,
                    )
                    OutlinedButton(
                        shape = MaterialTheme.shapes.small,
                        onClick = {
                            downloading = true
                            scope.launch {
                                com.trustbridge.app.ui.components.downloadAndOpenPdf(ctx, url, "TrustBridge-report-pack-${deal.code}.pdf")
                                    ?.let { vm.error = it }
                                downloading = false
                            }
                        },
                        enabled = !downloading,
                        modifier = Modifier.fillMaxWidth(),
                    ) {
                        Icon(Icons.Filled.Download, null); Spacer(Modifier.width(8.dp))
                        Text(if (downloading) "Downloading..." else "Download report pack (PDF)")
                    }
                }
            }

            // ---- Ratings for this deal ----
            val reviews = deal.reviews
            if (reviews?.mine != null || reviews?.theirs != null) {
                val other = if (deal.myRole == "buyer") "seller" else "buyer"
                InfoSection("Ratings") {
                    reviews.mine?.let { Text("You rated the $other ${stars(it.rating)}" + (it.comment?.let { c -> ": \"$c\"" } ?: "")) }
                    reviews.theirs?.let { Text("The $other rated you ${stars(it.rating)}" + (it.comment?.let { c -> ": \"$c\"" } ?: "")) }
                }
            }

            // ---- Timeline ----
            if (deal.timeline.isNotEmpty()) {
                InfoSection("History") {
                    deal.timeline.forEach { e ->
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
            Spacer(Modifier.height(8.dp))
        }
    }

    if (reviewDialog) {
        RateDialog(
            otherRole = if (vm.deal?.myRole == "buyer") "seller" else "buyer",
            onDismiss = { reviewDialog = false },
            onSubmit = { rating, comment -> reviewDialog = false; vm.review(rating, comment) },
        )
    }

    if (confirmDialog) {
        AlertDialog(
            onDismissRequest = { confirmDialog = false },
            title = { Text("Item received and OK?") },
            text = {
                Text(
                    "Only confirm after you have checked the item. TrustBridge will release " +
                        "${vm.deal?.let { formatPrice(it.price) } ?: "the money"} to the seller and you can no longer report a problem.",
                )
            },
            confirmButton = {
                TextButton(shape = MaterialTheme.shapes.small, onClick = {
                    confirmDialog = false
                    guard("Release payment", "${vm.deal?.let { formatPrice(it.price) } ?: "The money"} goes to the seller") { vm.confirm() }
                }) { Text("Yes, release payment") }
            },
            dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { confirmDialog = false }) { Text("Not yet") } },
        )
    }

    if (returnDialog) {
        AlertDialog(
            onDismissRequest = { returnDialog = false },
            title = { Text("Item received back?") },
            text = {
                Text(
                    "Only confirm after you have checked it is the same item you sent (and the serial no. / IMEI matches). " +
                        "The buyer will be refunded ${vm.deal?.let { formatPrice(it.price) } ?: "in full"} and this cannot be undone.",
                )
            },
            confirmButton = {
                TextButton(shape = MaterialTheme.shapes.small, onClick = { returnDialog = false; vm.confirmReturn() }) { Text("Yes, refund the buyer") }
            },
            dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { returnDialog = false }) { Text("Not yet") } },
        )
    }

    if (cancelDialog) CancelDialog(vm.deal, onDismiss = { cancelDialog = false }, onConfirm = { reason -> cancelDialog = false; vm.cancel(reason) })
}

/** Tells the user what is happening and shows only the buttons the server says are allowed. */
@Composable
private fun ActionPanel(
    deal: DealDto,
    vm: DealDetailViewModel,
    onPay: () -> Unit,
    onCancel: () -> Unit,
    onShip: () -> Unit,
    onConfirm: () -> Unit,
    onDispute: () -> Unit,
    onRespond: () -> Unit,
    onReview: () -> Unit,
    onSendBack: () -> Unit,
    onAnswer: () -> Unit,
    onPoliceUpload: () -> Unit,
    onConfirmReturn: () -> Unit,
    onReturnProblem: () -> Unit,
    onRecordUnboxing: () -> Unit,
) {
    val seller = deal.myRole == "seller"
    val message = when (deal.status) {
        "PENDING_ACCEPTANCE" -> "Waiting for the other person to join with code ${deal.code}."
        "AWAITING_PAYMENT" -> if (seller) "Waiting for the buyer to pay. Do not ship yet." else "Pay to put the money in TrustBridge's safe-keeping. The seller is only paid after you confirm the item."
        "PAYMENT_PENDING" -> if (seller) "The buyer is paying. Do not ship yet." else "Waiting for Stripe to confirm your payment. If you closed the payment page, tap Pay to open it again."
        "FUNDS_HELD" -> if (seller) "The money is held safely. Ship the item by ${formatDateTime(deal.shipBy)}, otherwise the buyer is refunded automatically."
            else "Your money is held safely. If the seller does not ship by ${formatDateTime(deal.shipBy)}, you get a full refund automatically."
        "SHIPPED" -> if (seller) "Waiting for the buyer. If they do not report a problem, the money is released to you automatically on ${formatDateTime(deal.autoReleaseAt)}."
            else if (deal.shipment?.unboxingUploadedAt == null) "Before you open the parcel, record the unboxing video in the app. You need it to confirm or to report a problem. If you do nothing, the money is released to the seller automatically on ${formatDateTime(deal.autoReleaseAt)}."
            else "Unboxing video recorded. Check the item. Confirm if it is OK, or report a problem. If you do nothing, the money is released to the seller automatically on ${formatDateTime(deal.autoReleaseAt)}."
        "DISPUTED" -> "An admin is reviewing the dispute. The money stays held until they decide."
        "RETURN_REQUESTED" -> if (seller) "The admin decided a refund after return. The buyer must send the item back by ${formatDateTime(deal.returnDueAt)}; if they do not, the payment is released to you."
            else "The admin decided a refund after return. Send the item back by ${formatDateTime(deal.returnDueAt)}. You are refunded when the seller confirms it arrived."
        "RETURN_SHIPPED" -> if (seller) "The buyer sent the item back. When it arrives, check it is the same item. If you do nothing by ${formatDateTime(deal.returnCheckEndsAt)}, the buyer is refunded automatically."
            else "You sent the item back. You are refunded when the seller confirms it arrived, or automatically on ${formatDateTime(deal.returnCheckEndsAt)}."
        "COMPLETED" -> "This deal is completed."
        "REFUNDED" -> "The buyer was refunded in full."
        "CANCELLED" -> "This deal was cancelled. No money was taken."
        else -> deal.status
    }

    OutlinedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(message, style = MaterialTheme.typography.bodyMedium)
            ErrorText(vm.error)

            val actions = deal.availableActions
            // Decided first, as plain data: only this action is filled, the others are outlined.
            val primary = primaryAction(actions)
            if ("pay" in actions) {
                MainAction("pay" == primary, vm.busy, if (deal.status == "PAYMENT_PENDING") "Open payment page again" else "Pay ${formatPrice(deal.price)}", onPay)
            }
            if ("ship" in actions) MainAction("ship" == primary, vm.busy, "Mark as shipped", onShip)
            if ("record_unboxing" in actions) MainAction("record_unboxing" == primary, vm.busy, "Record unboxing video", onRecordUnboxing)
            if ("confirm" in actions) MainAction("confirm" == primary, vm.busy, "Item received and OK", onConfirm)
            if ("dispute" in actions) {
                OutlinedButton(shape = MaterialTheme.shapes.small, onClick = onDispute, enabled = !vm.busy, modifier = Modifier.fillMaxWidth()) { Text("Report a problem", color = dangerColor()) }
                deal.inspectionEndsAt?.let {
                    Text("You can report a problem until ${formatDateTime(it)}.", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
            if ("respond" in actions) MainAction("respond" == primary, vm.busy, "Respond to dispute", onRespond)
            if ("answer_request" in actions) {
                deal.dispute?.requests?.firstOrNull { it.answeredAt == null }?.let { q ->
                    Text("The admin asks you: ${q.question}", fontWeight = FontWeight.SemiBold)
                }
                MainAction("answer_request" == primary, vm.busy, "Answer the admin", onAnswer)
            }
            if ("police_upload" in actions) {
                deal.dispute?.policeHold?.note?.let { Text("The admin asks: $it", fontWeight = FontWeight.SemiBold) }
                val kind = deal.dispute?.let(::policeUploadKind)
                MainAction("police_upload" == primary, vm.busy, if (kind == "result") "Upload the police result" else "Upload your police report", onPoliceUpload)
                deal.reportPackUrl?.let { Text("Tip: download the police report pack below and bring it to the police station.", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
            }
            if ("return" in actions) MainAction("return" == primary, vm.busy, "Send the item back", onSendBack)
            if ("confirm_return" in actions) MainAction("confirm_return" == primary, vm.busy, "Item received back", onConfirmReturn)
            if ("return_problem" in actions) {
                OutlinedButton(shape = MaterialTheme.shapes.small, onClick = onReturnProblem, enabled = !vm.busy, modifier = Modifier.fillMaxWidth()) {
                    Text("Problem with the return", color = dangerColor())
                }
            }
            if ("review" in actions) MainAction("review" == primary, vm.busy, "Rate the ${if (seller) "buyer" else "seller"}", onReview)
            if ("cancel" in actions) {
                OutlinedButton(shape = MaterialTheme.shapes.small, onClick = onCancel, enabled = !vm.busy, modifier = Modifier.fillMaxWidth()) {
                    Text(if (deal.status == "FUNDS_HELD") "Cancel and refund the buyer" else "Cancel deal", color = dangerColor())
                }
            }
        }
    }
}

/**
 * Dispute: tell the admin what you both agreed. One side proposes an outcome, the other accepts or declines.
 * The admin still makes the decision; an accepted agreement just shows "Both parties agreed" on their page.
 */
@Composable
private fun AgreementCard(deal: DealDto, vm: DealDetailViewModel) {
    var proposing by remember { mutableStateOf(false) }
    val a = deal.agreement
    val other = if (deal.myRole == "seller") "buyer" else "seller"
    OutlinedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text("Agree on a solution", style = MaterialTheme.typography.titleSmall)
            when {
                a == null -> {
                    Text("Talked it over in the chat? Propose what you both accept. The admin sees it and makes the final decision.", style = MaterialTheme.typography.bodySmall)
                    OutlinedButton(shape = MaterialTheme.shapes.small, onClick = { proposing = true }, enabled = !vm.busy, modifier = Modifier.fillMaxWidth()) { Text("Propose an agreement") }
                }
                a.status == "accepted" -> Text("You both agreed: ${com.trustbridge.app.ui.chat.outcomeLabel(a.outcome)}. The admin will make the final decision.", color = successColor())
                a.proposedByMe -> {
                    Text("You proposed: ${com.trustbridge.app.ui.chat.outcomeLabel(a.outcome)}. Waiting for the $other.")
                    TextButton(shape = MaterialTheme.shapes.small, onClick = { vm.answerAgreement(a.id, "withdraw") }, enabled = !vm.busy) { Text("Withdraw") }
                }
                else -> {
                    Text("The $other proposes: ${com.trustbridge.app.ui.chat.outcomeLabel(a.outcome)}" + (a.note?.let { " ($it)" } ?: "") + ".", fontWeight = FontWeight.SemiBold)
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedButton(shape = MaterialTheme.shapes.small, onClick = { vm.answerAgreement(a.id, "accept") }, enabled = !vm.busy, modifier = Modifier.weight(1f)) { Text("Accept") }
                        TextButton(shape = MaterialTheme.shapes.small, onClick = { vm.answerAgreement(a.id, "decline") }, enabled = !vm.busy, modifier = Modifier.weight(1f)) { Text("Decline", color = dangerColor()) }
                    }
                }
            }
        }
    }
    if (proposing) {
        var outcome by remember { mutableStateOf("refund_after_return") }
        var note by remember { mutableStateOf("") }
        AlertDialog(
            onDismissRequest = { proposing = false },
            title = { Text("Propose an agreement") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    com.trustbridge.app.ui.chat.OUTCOMES.forEach { o ->
                        com.trustbridge.app.ui.components.ChoiceRow(com.trustbridge.app.ui.chat.outcomeLabel(o).replaceFirstChar { it.uppercase() }, outcome == o) { outcome = o }
                    }
                    androidx.compose.material3.OutlinedTextField(note, { note = it }, label = { Text("Note (optional)") }, modifier = Modifier.fillMaxWidth())
                }
            },
            confirmButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { proposing = false; vm.proposeAgreement(outcome, note) }) { Text("Send proposal") } },
            dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { proposing = false }) { Text("Cancel") } },
        )
    }
}

/** The next thing to do: the first of these actions the deal offers (pay, ship, confirm, respond, review), or null. */
fun primaryAction(actions: List<String>): String? =
    listOf("pay", "ship", "record_unboxing", "confirm", "respond", "answer_request", "police_upload", "return", "confirm_return", "review").firstOrNull { it in actions }

/** Police hold: upload my police report first, then (once I have one) the police result. */
fun policeUploadKind(dispute: com.trustbridge.app.data.api.DisputeDto): String =
    if (dispute.policeHold?.uploads?.any { it.mine && it.kind == "report" } == true) "result" else "report"

/** One main action button: filled when it is the primary action, outlined otherwise. */
@Composable
private fun MainAction(filled: Boolean, busy: Boolean, text: String, onClick: () -> Unit) {
    if (filled) {
        PrimaryButton(text, busy, onClick = onClick)
    } else {
        OutlinedButton(shape = MaterialTheme.shapes.small, onClick = onClick, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(text) }
    }
}

private fun stars(rating: Int) = "★".repeat(rating) + "☆".repeat(5 - rating)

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
                scope.launch {
                    clipboard.setClipEntry(ClipEntry(android.content.ClipData.newPlainText("Tracking number", number)))
                }
                android.widget.Toast.makeText(context, "Tracking number copied", android.widget.Toast.LENGTH_SHORT).show()
            }) { Icon(Icons.Filled.ContentCopy, "Copy tracking number", modifier = Modifier.size(18.dp)) }
        }
    }
}

/** 5 tappable stars + optional comment. */
@Composable
private fun RateDialog(otherRole: String, onDismiss: () -> Unit, onSubmit: (Int, String) -> Unit) {
    var rating by remember { mutableStateOf(0) }
    var comment by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Rate the $otherRole") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Row {
                    (1..5).forEach { n ->
                        IconButton(onClick = { rating = n }) {
                            Icon(
                                if (n <= rating) Icons.Filled.Star else Icons.Filled.StarBorder,
                                contentDescription = "$n star${if (n > 1) "s" else ""}",
                                tint = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.size(36.dp),
                            )
                        }
                    }
                }
                Text("Other people will see your rating when they trade with this $otherRole. You cannot change it later.", style = MaterialTheme.typography.bodySmall)
                OutlinedTextField(comment, { if (it.length <= 500) comment = it }, label = { Text("Comment (optional)") }, modifier = Modifier.fillMaxWidth())
            }
        },
        confirmButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { onSubmit(rating, comment) }, enabled = rating > 0) { Text("Submit") } },
        dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = onDismiss) { Text("Later") } },
    )
}

@Composable
private fun CancelDialog(deal: DealDto?, onDismiss: () -> Unit, onConfirm: (String) -> Unit) {
    var reason by remember { mutableStateOf("") }
    val refund = deal?.status == "FUNDS_HELD"
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (refund) "Cancel and refund?" else "Cancel this deal?") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(if (refund) "The buyer gets the full amount back through Stripe. This cannot be undone." else "No money has been paid. This cannot be undone.")
                OutlinedTextField(reason, { reason = it }, label = { Text("Reason (optional)") }, modifier = Modifier.fillMaxWidth())
            }
        },
        confirmButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { onConfirm(reason) }) { Text(if (refund) "Cancel and refund" else "Cancel deal", color = dangerColor()) } },
        dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = onDismiss) { Text("Keep deal") } },
    )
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

private fun DealDto.isFinalStatus() = status in listOf("COMPLETED", "REFUNDED", "CANCELLED")

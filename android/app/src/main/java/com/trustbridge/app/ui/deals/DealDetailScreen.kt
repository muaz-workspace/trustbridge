package com.trustbridge.app.ui.deals

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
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
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.LifecycleResumeEffect
import com.trustbridge.app.ui.chat.chatButtonLabel
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.security.rememberMoneyGuard

/**
 * A9 Deal Detail: everything about one deal + the action(s) the current user can take now.
 *
 * This file only lays the screen out, top to bottom. The pieces live next to it:
 *   DealDetailViewModel.kt  the logic (load, pay, confirm, cancel...)
 *   DealHero.kt             photos + title / price card
 *   DealProgress.kt         step tracker + countdown
 *   DealActions.kt          "what happens now" + action buttons, dispute agreement card
 *   DealSections.kt         people, shipping, dispute, payout, downloads, ratings, history
 *   DealDialogs.kt          the "are you sure?" dialogs
 */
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
    var reviewDialog by remember { mutableStateOf(false) }
    // Fingerprint / phone PIN before paying or releasing money (MoneyGuard.kt)
    val guard = rememberMoneyGuard()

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
        val otherRole = if (deal.myRole == "seller") "buyer" else "seller"

        Column(
            Modifier.padding(padding).fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            // ---- Item: swipeable photos + title / price card (DealHero.kt) ----
            PhotoPager(deal)
            DealSummaryCard(deal)

            // ---- Progress tracker + countdown (DealProgress.kt) ----
            DealProgressCard(deal)

            // ---- What happens now + the action buttons (DealActions.kt) ----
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
                    Text(chatButtonLabel(otherRole, deal.chatUnread))
                }
            }
            if (deal.status == "DISPUTED" && deal.dispute?.status == "open") AgreementCard(deal, vm)
            // After payment, either side can ask the admin for the other's details (name + phone, later IC with a police report)
            if (deal.chatOpen && deal.paidAt != null) {
                TextButton(shape = MaterialTheme.shapes.small, onClick = { onRequestDetails(otherRole) }, modifier = Modifier.fillMaxWidth()) {
                    Text("Request the $otherRole's details")
                }
            }

            // ---- Information cards (DealSections.kt) ----
            if (deal.status == "PENDING_ACCEPTANCE" && deal.openRole != null) InviteCard(deal)
            PeopleCard(deal, onPartyClick, onSharePosition = vm::shareArea)
            deal.shipment?.let { ShippingSection(it, deal.inspectionEndsAt) }
            deal.dispute?.let { DisputeSection(it) }
            deal.sellerPayout?.let { SellerPayoutSection(it) }
            deal.receiptUrl?.let { url ->
                PdfDownloadButton(url, "TrustBridge-receipt-${deal.code}.pdf", "Download receipt (PDF)", onError = { vm.error = it })
            }
            deal.reportPackUrl?.let { url -> ReportPackSection(deal, url, onError = { vm.error = it }) }
            RatingsSection(deal)
            if (deal.timeline.isNotEmpty()) HistorySection(deal.timeline)
            Spacer(Modifier.height(8.dp))
        }
    }

    // ---- "Are you sure?" dialogs (DealDialogs.kt) ----
    if (reviewDialog) {
        RateDialog(
            otherRole = if (vm.deal?.myRole == "buyer") "seller" else "buyer",
            onDismiss = { reviewDialog = false },
            onSubmit = { rating, comment -> reviewDialog = false; vm.review(rating, comment) },
        )
    }

    if (confirmDialog) {
        ReleaseDialog(vm.deal, onDismiss = { confirmDialog = false }, onConfirm = {
            confirmDialog = false
            guard("Release payment", "${vm.deal?.let { formatPrice(it.price) } ?: "The money"} goes to the seller") { vm.confirm() }
        })
    }

    if (returnDialog) {
        ReturnReceivedDialog(vm.deal, onDismiss = { returnDialog = false }, onConfirm = { returnDialog = false; vm.confirmReturn() })
    }

    if (cancelDialog) CancelDialog(vm.deal, onDismiss = { cancelDialog = false }, onConfirm = { reason -> cancelDialog = false; vm.cancel(reason) })
}

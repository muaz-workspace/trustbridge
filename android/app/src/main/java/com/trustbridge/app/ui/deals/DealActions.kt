package com.trustbridge.app.ui.deals

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.data.api.DisputeDto
import com.trustbridge.app.ui.chat.OUTCOMES
import com.trustbridge.app.ui.chat.outcomeLabel
import com.trustbridge.app.ui.components.ChoiceRow
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.theme.dangerColor
import com.trustbridge.app.ui.theme.successColor

// Deal Detail: the "what happens now" card with the action buttons, and the dispute agreement card.
// Which buttons show is decided by the server (available_actions); this file only draws them.

/** Tells the user what is happening and shows only the buttons the server says are allowed. */
@Composable
internal fun ActionPanel(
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
internal fun AgreementCard(deal: DealDto, vm: DealDetailViewModel) {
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
                a.status == "accepted" -> Text("You both agreed: ${outcomeLabel(a.outcome)}. The admin will make the final decision.", color = successColor())
                a.proposedByMe -> {
                    Text("You proposed: ${outcomeLabel(a.outcome)}. Waiting for the $other.")
                    TextButton(shape = MaterialTheme.shapes.small, onClick = { vm.answerAgreement(a.id, "withdraw") }, enabled = !vm.busy) { Text("Withdraw") }
                }
                else -> {
                    Text("The $other proposes: ${outcomeLabel(a.outcome)}" + (a.note?.let { " ($it)" } ?: "") + ".", fontWeight = FontWeight.SemiBold)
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
                    OUTCOMES.forEach { o ->
                        ChoiceRow(outcomeLabel(o).replaceFirstChar { it.uppercase() }, outcome == o) { outcome = o }
                    }
                    OutlinedTextField(note, { note = it }, label = { Text("Note (optional)") }, modifier = Modifier.fillMaxWidth())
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
fun policeUploadKind(dispute: DisputeDto): String =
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

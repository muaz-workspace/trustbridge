package com.trustbridge.app.ui.deals

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.size
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Star
import androidx.compose.material.icons.filled.StarBorder
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.ui.theme.dangerColor

// Deal Detail: the "are you sure?" dialogs. Each one only asks; the screen runs the action
// (after the fingerprint check for money, see MoneyGuard.kt).

/** Buyer: "Item received and OK?" Confirming releases the money to the seller. */
@Composable
internal fun ReleaseDialog(deal: DealDto?, onDismiss: () -> Unit, onConfirm: () -> Unit) {
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Item received and OK?") },
        text = {
            Text(
                "Only confirm after you have checked the item. TrustBridge will release " +
                    "${deal?.let { formatPrice(it.price) } ?: "the money"} to the seller and you can no longer report a problem.",
            )
        },
        confirmButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = onConfirm) { Text("Yes, release payment") } },
        dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = onDismiss) { Text("Not yet") } },
    )
}

/** Seller, refund after return: "Item received back?" Confirming refunds the buyer. */
@Composable
internal fun ReturnReceivedDialog(deal: DealDto?, onDismiss: () -> Unit, onConfirm: () -> Unit) {
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Item received back?") },
        text = {
            Text(
                "Only confirm after you have checked it is the same item you sent (and the serial no. / IMEI matches). " +
                    "The buyer will be refunded ${deal?.let { formatPrice(it.price) } ?: "in full"} and this cannot be undone.",
            )
        },
        confirmButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = onConfirm) { Text("Yes, refund the buyer") } },
        dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = onDismiss) { Text("Not yet") } },
    )
}

/** 5 tappable stars + optional comment. */
@Composable
internal fun RateDialog(otherRole: String, onDismiss: () -> Unit, onSubmit: (Int, String) -> Unit) {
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

/** Cancel before payment, or (seller, before shipping) cancel and refund the buyer. */
@Composable
internal fun CancelDialog(deal: DealDto?, onDismiss: () -> Unit, onConfirm: (String) -> Unit) {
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

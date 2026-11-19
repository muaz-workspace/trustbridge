package com.trustbridge.app.ui.components

import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import com.trustbridge.app.ui.theme.dangerColor

/** Wording of the "Log out?" question, kept here so it is the same on every screen (and unit-tested). */
object LogoutText {
    const val TITLE = "Log out?"
    const val BODY = "You will need your email and password to log in again on this phone."
    const val CONFIRM = "Log out"
    const val CANCEL = "Cancel"
}

/**
 * Asks before logging out, so a mis-tap does not end the session. Used by Profile and the
 * "Location needed" screen. A quick double tap on "Log out" calls [onConfirm] only once.
 */
@Composable
fun ConfirmLogoutDialog(onConfirm: () -> Unit, onDismiss: () -> Unit) {
    var confirmed by remember { mutableStateOf(false) }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(LogoutText.TITLE) },
        text = { Text(LogoutText.BODY) },
        confirmButton = {
            TextButton(shape = MaterialTheme.shapes.small, onClick = {
                if (!confirmed) { confirmed = true; onConfirm() }
            }) { Text(LogoutText.CONFIRM, color = dangerColor()) }
        },
        dismissButton = {
            TextButton(shape = MaterialTheme.shapes.small, onClick = onDismiss) { Text(LogoutText.CANCEL) }
        },
    )
}

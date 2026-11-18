package com.trustbridge.app.ui.security

import android.content.Intent
import android.os.Build
import android.provider.Settings
import android.widget.Toast
import androidx.activity.compose.LocalActivity
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_WEAK
import androidx.biometric.BiometricManager.Authenticators.DEVICE_CREDENTIAL
import androidx.biometric.BiometricPrompt
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity

/**
 * "Prove it is really you" before an action that moves money:
 *   - Pay for a deal
 *   - Confirm item received (releases the money to the seller)
 *   - Save / change the bank account the payout goes to
 *
 * Uses the phone's own lock: fingerprint or face, or the phone PIN / pattern / password as a backup.
 * The fingerprint never reaches the app or the server: Android only tells us "success" or "failed".
 *
 * Why: if someone borrows or steals an unlocked phone with TrustBridge logged in, they still cannot
 * release the money or change where the payout goes.
 * The server still checks everything (login token, deal state); this is an extra layer on the phone.
 */
object MoneyGuard {

    /** Fingerprint / face (any strength), or the phone PIN / pattern / password. */
    const val AUTHENTICATORS = BIOMETRIC_WEAK or DEVICE_CREDENTIAL

    enum class Availability {
        /** The phone has a lock: ask for it. */
        READY,

        /** No fingerprint and no screen lock set up: suggest setting one up, allow continuing. */
        NO_LOCK,

        /** The phone cannot check (very old / broken hardware): continue with the normal confirm only. */
        UNAVAILABLE,
    }

    /** Turns BiometricManager.canAuthenticate() into what we do. Plain Kotlin, unit-tested in MoneyGuardTest. */
    fun availability(canAuthenticateResult: Int): Availability = when (canAuthenticateResult) {
        BiometricManager.BIOMETRIC_SUCCESS -> Availability.READY
        BiometricManager.BIOMETRIC_ERROR_NONE_ENROLLED -> Availability.NO_LOCK
        else -> Availability.UNAVAILABLE
    }

    /** Errors where the user simply backed out: show nothing. */
    fun isUserCancel(errorCode: Int): Boolean = errorCode in setOf(
        BiometricPrompt.ERROR_USER_CANCELED,
        BiometricPrompt.ERROR_NEGATIVE_BUTTON,
        BiometricPrompt.ERROR_CANCELED,
    )
}

/**
 * Call the returned function from a button: `guard("Release payment", "RM3,800 to Ali") { vm.confirm() }`.
 * [onSuccess] runs only after the fingerprint / PIN is accepted.
 */
fun interface GuardedAction {
    operator fun invoke(title: String, subtitle: String, onSuccess: () -> Unit)
}

@Composable
fun rememberMoneyGuard(): GuardedAction {
    val activity = LocalActivity.current as? FragmentActivity
    var noLockAction by remember { mutableStateOf<(() -> Unit)?>(null) } // waiting for "Continue anyway"

    noLockAction?.let { pending ->
        AlertDialog(
            onDismissRequest = { noLockAction = null },
            title = { Text("Protect your money") },
            text = {
                Text(
                    "This phone has no fingerprint or screen lock, so anyone holding it could do this. " +
                        "Set one up in Settings and TrustBridge will ask for it before every payment.",
                )
            },
            confirmButton = {
                TextButton(shape = MaterialTheme.shapes.small, onClick = {
                    noLockAction = null
                    val settings = if (Build.VERSION.SDK_INT >= 30) Settings.ACTION_BIOMETRIC_ENROLL else Settings.ACTION_SECURITY_SETTINGS
                    runCatching { activity?.startActivity(Intent(settings)) }
                        .onFailure { activity?.startActivity(Intent(Settings.ACTION_SECURITY_SETTINGS)) }
                }) { Text("Open Settings") }
            },
            dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { noLockAction = null; pending() }) { Text("Continue anyway") } },
        )
    }

    return remember(activity) {
        GuardedAction { title, subtitle, onSuccess ->
            if (activity == null) return@GuardedAction onSuccess() // previews only

            val availability = MoneyGuard.availability(
                BiometricManager.from(activity).canAuthenticate(MoneyGuard.AUTHENTICATORS),
            )
            when (availability) {
                MoneyGuard.Availability.UNAVAILABLE -> onSuccess()
                MoneyGuard.Availability.NO_LOCK -> noLockAction = onSuccess
                MoneyGuard.Availability.READY -> {
                    val prompt = BiometricPrompt(
                        activity,
                        ContextCompat.getMainExecutor(activity),
                        object : BiometricPrompt.AuthenticationCallback() {
                            override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) = onSuccess()

                            override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                                if (!MoneyGuard.isUserCancel(errorCode)) {
                                    Toast.makeText(activity, errString, Toast.LENGTH_LONG).show() // e.g. "Too many attempts"
                                }
                            }
                            // onAuthenticationFailed (wrong finger): Android shows "Try again" itself.
                        },
                    )
                    prompt.authenticate(
                        BiometricPrompt.PromptInfo.Builder()
                            .setTitle(title)
                            .setSubtitle(subtitle)
                            .setAllowedAuthenticators(MoneyGuard.AUTHENTICATORS) // no "Cancel" button allowed with PIN backup
                            .setConfirmationRequired(true) // face unlock: still needs a tap, so a glance is not enough
                            .build(),
                    )
                }
            }
        }
    }
}

package com.trustbridge.app.ui.auth

import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.PrimaryButton

/** A3 Forgot password: email -> 6-digit code from the email + new password. */
@Composable
fun ForgotPasswordScreen(vm: ForgotPasswordViewModel, onBack: () -> Unit, onPasswordChanged: (email: String) -> Unit) {
    val errors = vm.form.fieldErrors
    when (vm.step) {
        ForgotPasswordViewModel.Step.EMAIL -> AuthLayout(
            title = "Forgot password",
            subtitle = "We will email you a 6-digit code to set a new password.",
            onBack = onBack,
            showTrustPoints = false,
        ) {
            ErrorText(vm.form.error)
            FormField(
                vm.email, { vm.email = it }, "Email you registered with", errors["email"],
                keyboardType = KeyboardType.Email, imeAction = ImeAction.Done, onDone = vm::sendCode,
            )
            Spacer(Modifier.height(16.dp))
            PrimaryButton("Send code", vm.form.loading, onClick = vm::sendCode)
        }

        ForgotPasswordViewModel.Step.CODE -> AuthLayout(
            title = "Check your email",
            subtitle = "Type the code we sent and choose a new password.",
            onBack = vm::changeEmail,
            showTrustPoints = false,
        ) {
            Text(
                vm.info ?: "If this email has an account, a code is on its way.",
                style = MaterialTheme.typography.bodyMedium,
            )
            Text(vm.email.trim(), style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold)
            Text(
                "The code works for 15 minutes. Never share it with anyone, including a buyer or seller.",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
            Spacer(Modifier.height(8.dp))
            ErrorText(vm.form.error)
            FormField(
                vm.code, { new -> if (new.length <= 6 && new.all(Char::isDigit)) vm.code = new },
                "6-digit code", errors["code"], keyboardType = KeyboardType.NumberPassword,
            )
            FormField(vm.password, { vm.password = it }, "New password (min 8 characters)", errors["password"], isPassword = true)
            FormField(
                vm.confirm, { vm.confirm = it }, "Confirm new password", errors["password_confirmation"],
                isPassword = true, imeAction = ImeAction.Done, onDone = { vm.reset(onPasswordChanged) },
            )
            Spacer(Modifier.height(16.dp))
            PrimaryButton("Change password", vm.form.loading, onClick = { vm.reset(onPasswordChanged) })
            TextButton(shape = MaterialTheme.shapes.small, onClick = vm::sendCode, enabled = vm.resendIn == 0 && !vm.form.loading, modifier = Modifier.fillMaxWidth()) {
                Text(if (vm.resendIn > 0) "Send a new code in ${vm.resendIn}s" else "Didn't get it? Send a new code")
            }
            TextButton(shape = MaterialTheme.shapes.small, onClick = vm::changeEmail, modifier = Modifier.fillMaxWidth()) { Text("Use a different email") }
        }
    }
}

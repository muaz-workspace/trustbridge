package com.trustbridge.app.ui.auth

import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import com.trustbridge.app.ui.theme.Success
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.PrimaryButton

@Composable
fun LoginScreen(vm: LoginViewModel, onLoggedIn: () -> Unit, onRegisterClick: () -> Unit, onForgotClick: () -> Unit) {
    AuthLayout(title = "TrustBridge", subtitle = "Safe payments for second-hand gadgets") {
        Text("Welcome back", style = MaterialTheme.typography.titleLarge)
        Text("Log in to continue your deals.", style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Spacer(Modifier.height(12.dp))
        vm.notice?.let { Text(it, color = Success, style = MaterialTheme.typography.bodyMedium) }
        ErrorText(vm.form.error)
        FormField(vm.email, { vm.email = it }, "Email", vm.form.fieldErrors["email"], keyboardType = KeyboardType.Email)
        FormField(
            vm.password, { vm.password = it }, "Password", vm.form.fieldErrors["password"],
            isPassword = true, imeAction = ImeAction.Done, onDone = { vm.login(onLoggedIn) },
        )
        TextButton(onClick = onForgotClick, modifier = Modifier.align(Alignment.End)) { Text("Forgot password?") }
        PrimaryButton("Log in", vm.form.loading, onClick = { vm.login(onLoggedIn) })
        TextButton(onClick = onRegisterClick, modifier = Modifier.fillMaxWidth()) { Text("No account yet? Register") }
    }
}

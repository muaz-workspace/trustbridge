package com.trustbridge.app.ui.auth

import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.platform.LocalContext
import kotlinx.coroutines.launch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import com.trustbridge.app.ui.theme.successColor
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.PrimaryButton

@Composable
fun LoginScreen(
    vm: LoginViewModel,
    onLoggedIn: () -> Unit,
    onRegisterClick: () -> Unit,
    onForgotClick: () -> Unit,
    onGoogleLoggedIn: (needsPhone: Boolean) -> Unit,
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    AuthLayout(title = null, subtitle = "Safe payments for second-hand gadgets", banner = { LoginBanner() }) {
        Text("Welcome back", style = MaterialTheme.typography.titleLarge)
        Spacer(Modifier.height(12.dp))
        vm.notice?.let { Text(it, color = successColor(), style = MaterialTheme.typography.bodyMedium) }
        ErrorText(vm.form.error)
        FormField(vm.email, { vm.email = it }, "Email", vm.form.fieldErrors["email"], keyboardType = KeyboardType.Email)
        FormField(
            vm.password, { vm.password = it }, "Password", vm.form.fieldErrors["password"],
            isPassword = true, imeAction = ImeAction.Done, onDone = { vm.login(onLoggedIn) },
        )
        TextButton(shape = MaterialTheme.shapes.small, onClick = onForgotClick, modifier = Modifier.align(Alignment.End)) { Text("Forgot password?") }
        PrimaryButton("Log in", vm.form.loading, onClick = { vm.login(onLoggedIn) })
        // "Continue with Google" only when this build has a Web client ID (GoogleSignIn.isConfigured).
        // Outlined, so "Log in" stays the one filled button on the screen.
        if (GoogleSignIn.isConfigured) {
            Row(Modifier.fillMaxWidth().height(40.dp), horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
                HorizontalDivider(Modifier.weight(1f), color = MaterialTheme.colorScheme.outlineVariant)
                Text("or", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                HorizontalDivider(Modifier.weight(1f), color = MaterialTheme.colorScheme.outlineVariant)
            }
            OutlinedButton(
                shape = MaterialTheme.shapes.small,
                enabled = !vm.form.loading,
                onClick = {
                    scope.launch {
                        when (val r = GoogleSignIn.idToken(context)) {
                            is GoogleSignInResult.Token -> vm.loginWithGoogle(r.idToken, onGoogleLoggedIn)
                            is GoogleSignInResult.Failed -> vm.showGoogleProblem(r.message)
                            GoogleSignInResult.Cancelled -> Unit
                        }
                    }
                },
                modifier = Modifier.fillMaxWidth().height(52.dp),
            ) { Text("Continue with Google") }
        }
        TextButton(shape = MaterialTheme.shapes.small, onClick = onRegisterClick, modifier = Modifier.fillMaxWidth()) { Text("No account yet? Register") }
    }
}

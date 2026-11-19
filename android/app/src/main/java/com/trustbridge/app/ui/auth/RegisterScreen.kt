package com.trustbridge.app.ui.auth

import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.height
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.PrimaryButton

@Composable
fun RegisterScreen(vm: RegisterViewModel, onRegistered: () -> Unit, onBack: () -> Unit) {
    AuthLayout(
        title = "Create account",
        subtitle = "It takes a minute. Then verify your IC to start trading.",
        onBack = onBack,
        showTrustPoints = false,
    ) {
        ErrorText(vm.form.error)
        val errors = vm.form.fieldErrors
        FormField(vm.name, { vm.name = it }, "Full name (as on your IC)", errors["name"])
        FormField(vm.email, { vm.email = it }, "Email", errors["email"], keyboardType = KeyboardType.Email)
        FormField(vm.phone, { vm.phone = it }, "Phone (e.g. 12 345 6789)", errors["phone"], keyboardType = KeyboardType.Phone, prefix = "+60 ")
        FormField(vm.password, { vm.password = it }, "Password (min 8 characters)", errors["password"], isPassword = true)
        FormField(
            vm.confirm, { vm.confirm = it }, "Confirm password", errors["password_confirmation"],
            isPassword = true, imeAction = ImeAction.Done, onDone = { vm.register(onRegistered) },
        )
        Spacer(Modifier.height(8.dp))
        Text(
            "After registering you will verify your identity (IC + 15-second face video) before you can trade.",
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
        Spacer(Modifier.height(16.dp))
        PrimaryButton("Create account", vm.form.loading, onClick = { vm.register(onRegistered) })
    }
}

package com.trustbridge.app.ui.profile

import com.trustbridge.app.ui.deals.statusColor
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Lock
import androidx.compose.ui.Alignment
import com.trustbridge.app.ui.components.FormCard
import com.trustbridge.app.ui.components.FormScreen
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.ProfileRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.ui.auth.FormState
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.theme.Success
import kotlinx.coroutines.launch

class ChangePasswordViewModel(private val repo: ProfileRepository) : ViewModel() {
    val form = FormState()
    var current by mutableStateOf("")
    var new by mutableStateOf("")
    var confirm by mutableStateOf("")
    var done by mutableStateOf<String?>(null)

    fun submit() {
        if (new != confirm) { form.fieldErrors = mapOf("password" to "The new passwords do not match."); return }
        form.loading = true; form.error = null
        viewModelScope.launch {
            when (val r = repo.changePassword(current, new, confirm)) {
                is ApiResult.Success -> { done = r.data; current = ""; new = ""; confirm = ""; form.fieldErrors = emptyMap() }
                is ApiResult.Error -> form.showError(r)
            }
            form.loading = false
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ChangePasswordScreen(vm: ChangePasswordViewModel, onBack: () -> Unit) {
    FormScreen(
        title = "Change password",
        intro = "For your safety, all your other phones are logged out after the change.",
        onBack = onBack,
    ) {
        vm.done?.let { message ->
            Row(
                Modifier.fillMaxWidth().background(Success.copy(alpha = 0.10f), RoundedCornerShape(12.dp)).padding(12.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Icon(Icons.Filled.CheckCircle, null, tint = statusColor("COMPLETED"))
                Text("  $message", color = statusColor("COMPLETED"), style = MaterialTheme.typography.titleSmall)
            }
        }
        ErrorText(vm.form.error)
        val e = vm.form.fieldErrors
        FormCard("Your passwords", "Use at least 8 characters. A mix of words and numbers is easier to remember.") {
            FormField(vm.current, { vm.current = it }, "Current password", e["current_password"], isPassword = true)
            FormField(vm.new, { vm.new = it }, "New password (min 8 characters)", e["password"], isPassword = true)
            FormField(vm.confirm, { vm.confirm = it }, "Confirm new password", e["password_confirmation"], isPassword = true, imeAction = ImeAction.Done, onDone = vm::submit)
        }
        PrimaryButton("Change password", vm.form.loading, onClick = vm::submit)
    }
}

package com.trustbridge.app.ui.auth

import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.height
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.ProfileRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.PrimaryButton
import kotlinx.coroutines.launch

/** After "Sign in with Google" made a new account: Google gives no phone number, but every account needs one. */
class AddPhoneViewModel(private val profile: ProfileRepository) : ViewModel() {
    val form = FormState()
    var phone by mutableStateOf("")

    fun save(onSaved: () -> Unit) {
        if (form.loading) return
        form.loading = true
        form.error = null
        viewModelScope.launch {
            when (val result = profile.update(phone, null)) { // PUT /me, the server checks the format
                is ApiResult.Success -> onSaved()
                is ApiResult.Error -> form.showError(result)
            }
            form.loading = false
        }
    }
}

@Composable
fun AddPhoneScreen(vm: AddPhoneViewModel, onSaved: () -> Unit) {
    AuthLayout(
        title = "Add your phone number",
        subtitle = "Every TrustBridge account needs one. Other users never see it; only TrustBridge staff can.",
        showTrustPoints = false,
    ) {
        ErrorText(vm.form.error)
        FormField(
            vm.phone, { vm.phone = it }, "Phone (e.g. 12 345 6789)", vm.form.fieldErrors["phone"],
            keyboardType = KeyboardType.Phone, prefix = "+60 ", imeAction = ImeAction.Done, onDone = { vm.save(onSaved) },
        )
        Spacer(Modifier.height(8.dp))
        PrimaryButton("Continue", vm.form.loading, onClick = { vm.save(onSaved) })
    }
}

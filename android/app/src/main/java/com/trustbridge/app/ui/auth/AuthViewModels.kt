package com.trustbridge.app.ui.auth

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.AuthRepository
import com.trustbridge.app.data.api.ApiResult
import kotlinx.coroutines.launch

/** Common form state: loading spinner, general error, and errors per field from the server. */
open class FormState {
    var loading by mutableStateOf(false)
    var error by mutableStateOf<String?>(null)
    var fieldErrors by mutableStateOf<Map<String, String>>(emptyMap())

    fun showError(result: ApiResult.Error) {
        fieldErrors = result.fieldErrors
        // If the problem is shown under a field, don't repeat it at the top.
        error = if (result.fieldErrors.isEmpty()) result.message else null
    }
}

/** A1 Login */
class LoginViewModel(private val auth: AuthRepository) : ViewModel() {
    val form = FormState()
    var email by mutableStateOf("")
    var password by mutableStateOf("")
    /** Green message, e.g. "Password changed" after Forgot password. */
    var notice by mutableStateOf<String?>(null)

    fun login(onSuccess: () -> Unit) {
        if (form.loading) return
        form.loading = true
        form.error = null
        viewModelScope.launch {
            when (val result = auth.login(email, password)) {
                is ApiResult.Success -> onSuccess()
                is ApiResult.Error -> form.showError(result)
            }
            form.loading = false
        }
    }

    /** "Continue with Google": [onSuccess] gets true when the new account still needs a phone number. */
    fun loginWithGoogle(idToken: String, onSuccess: (needsPhone: Boolean) -> Unit) {
        if (form.loading) return
        form.loading = true
        form.error = null
        viewModelScope.launch {
            when (val result = auth.loginWithGoogle(idToken)) {
                is ApiResult.Success -> onSuccess(result.data)
                // Login has no "id_token" field to show it under, so the message goes at the top of the form.
                is ApiResult.Error -> { form.fieldErrors = emptyMap(); form.error = result.fieldErrors["id_token"] ?: result.message }
            }
            form.loading = false
        }
    }

    /** Google's sheet failed on the phone (not the server): show its message. */
    fun showGoogleProblem(message: String) { form.error = message }
}

/** A2 Register */
class RegisterViewModel(private val auth: AuthRepository) : ViewModel() {
    val form = FormState()
    var name by mutableStateOf("")
    var email by mutableStateOf("")
    var phone by mutableStateOf("")
    var password by mutableStateOf("")
    var confirm by mutableStateOf("")

    fun register(onSuccess: () -> Unit) {
        if (form.loading) return
        // Quick check on the phone; the server checks everything again.
        if (password != confirm) {
            form.fieldErrors = mapOf("password" to "The passwords do not match.")
            return
        }
        form.loading = true
        form.error = null
        viewModelScope.launch {
            when (val result = auth.register(name, email, phone, password, confirm)) {
                is ApiResult.Success -> onSuccess()
                is ApiResult.Error -> form.showError(result)
            }
            form.loading = false
        }
    }
}

/**
 * A3 Forgot password, two steps on one screen:
 *   EMAIL: type the email -> server emails a 6-digit code
 *   CODE:  type the code + new password -> password changed, back to Login
 * "Send a new code" waits [RESEND_SECONDS] (the server also allows only one code per minute).
 */
class ForgotPasswordViewModel(private val auth: AuthRepository) : ViewModel() {
    enum class Step { EMAIL, CODE }

    val form = FormState()
    var step by mutableStateOf(Step.EMAIL)
    var email by mutableStateOf("")
    var code by mutableStateOf("")
    var password by mutableStateOf("")
    var confirm by mutableStateOf("")
    var info by mutableStateOf<String?>(null)
    var resendIn by mutableStateOf(0)
        private set

    fun sendCode() {
        if (form.loading) return
        if (!email.contains('@')) {
            form.fieldErrors = mapOf("email" to "Type the email you registered with.")
            return
        }
        form.loading = true
        form.error = null
        form.fieldErrors = emptyMap()
        viewModelScope.launch {
            when (val result = auth.forgotPassword(email)) {
                is ApiResult.Success -> {
                    info = result.data
                    step = Step.CODE
                    startResendTimer()
                }
                is ApiResult.Error -> form.showError(result)
            }
            form.loading = false
        }
    }

    fun reset(onDone: (email: String) -> Unit) {
        if (form.loading) return
        val problems = buildMap {
            if (!isSixDigits(code)) put("code", "Type the 6 digits from the email.")
            if (password.length < 8) put("password", "At least 8 characters.")
            else if (password != confirm) put("password_confirmation", "The passwords do not match.")
        }
        if (problems.isNotEmpty()) { form.fieldErrors = problems; return }

        form.loading = true
        form.error = null
        form.fieldErrors = emptyMap()
        viewModelScope.launch {
            when (val result = auth.resetPassword(email, code, password, confirm)) {
                is ApiResult.Success -> onDone(email.trim())
                is ApiResult.Error -> form.showError(result)
            }
            form.loading = false
        }
    }

    /** Back to step 1, e.g. typed the wrong email. */
    fun changeEmail() {
        step = Step.EMAIL
        code = ""; form.error = null; form.fieldErrors = emptyMap(); info = null
    }

    private fun startResendTimer() {
        viewModelScope.launch {
            resendIn = RESEND_SECONDS
            while (resendIn > 0) { kotlinx.coroutines.delay(1_000); resendIn-- }
        }
    }

    companion object {
        const val RESEND_SECONDS = 60

        /** Plain Kotlin check, unit-tested. */
        fun isSixDigits(code: String) = code.trim().length == 6 && code.trim().all { it.isDigit() }
    }
}

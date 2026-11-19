package com.trustbridge.app.data

import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.ApiService
import com.trustbridge.app.data.api.ForgotPasswordRequest
import com.trustbridge.app.data.api.GoogleLoginRequest
import com.trustbridge.app.data.api.LoginRequest
import com.trustbridge.app.data.api.ResetPasswordRequest
import com.trustbridge.app.data.api.RegisterRequest
import com.trustbridge.app.data.api.UserDto
import com.trustbridge.app.data.api.safeApiCall
import com.trustbridge.app.push.PushRegistrar

/** Login, register, logout and "who am I". Screens talk to this, not to Retrofit directly. */
class AuthRepository(
    private val api: ApiService,
    private val tokenStore: TokenStore,
    private val push: PushRegistrar,
) {
    /** On app start: logged in? Then also (re-)register this phone for notifications. */
    suspend fun hasSavedSession(): Boolean {
        val loggedIn = tokenStore.load() != null
        if (loggedIn) push.register()
        return loggedIn
    }

    suspend fun login(email: String, password: String): ApiResult<UserDto> {
        val result = safeApiCall { api.login(LoginRequest(email.trim(), password)) }
        if (result is ApiResult.Success) { tokenStore.save(result.data.token); push.register() }
        return result.map { it.user }
    }

    /** "Sign in with Google": send Google's ID token; Success(true) = new account that still needs a phone number. */
    suspend fun loginWithGoogle(idToken: String): ApiResult<Boolean> {
        val result = safeApiCall { api.loginWithGoogle(GoogleLoginRequest(idToken)) }
        if (result is ApiResult.Success) { tokenStore.save(result.data.token); push.register() }
        return result.map { it.needsPhone }
    }

    suspend fun register(name: String, email: String, phone: String, password: String, confirm: String): ApiResult<UserDto> {
        val result = safeApiCall {
            api.register(RegisterRequest(name.trim(), email.trim(), com.trustbridge.app.ui.components.PhoneFormat.forServer(phone), password, confirm))
        }
        if (result is ApiResult.Success) { tokenStore.save(result.data.token); push.register() }
        return result.map { it.user }
    }

    /** Forgot password, step 1: ask the server to email a 6-digit code. */
    suspend fun forgotPassword(email: String): ApiResult<String> =
        safeApiCall { api.forgotPassword(ForgotPasswordRequest(email.trim())).message }

    /** Forgot password, step 2: code + new password. The user then logs in again (all phones are logged out). */
    suspend fun resetPassword(email: String, code: String, password: String, confirm: String): ApiResult<String> =
        safeApiCall { api.resetPassword(ResetPasswordRequest(email.trim(), code.trim(), password, confirm)).message }

    /** Current user. If the token is no longer valid (401), forget it so the app shows Login. */
    suspend fun me(): ApiResult<UserDto> {
        val result = safeApiCall { api.me().data }
        if (result is ApiResult.Error && result.code == 401) tokenStore.clear()
        return result
    }

    suspend fun logout() {
        // Debug builds only: write who asked for the logout (with the call stack) to logcat, tag "TrustBridge".
        if (com.trustbridge.app.BuildConfig.DEBUG) android.util.Log.w("TrustBridge", "logout() called", Throwable("logout caller"))
        push.unregister()            // stop this user's notifications on this phone
        safeApiCall { api.logout() } // even if the server is unreachable, log out on the phone
        tokenStore.clear()
    }
}

private inline fun <T, R> ApiResult<T>.map(transform: (T) -> R): ApiResult<R> = when (this) {
    is ApiResult.Success -> ApiResult.Success(transform(data))
    is ApiResult.Error -> this
}

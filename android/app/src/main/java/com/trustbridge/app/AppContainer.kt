package com.trustbridge.app

import android.content.Context
import com.trustbridge.app.data.AuthRepository
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.PayoutRepository
import com.trustbridge.app.data.ProfileRepository
import com.trustbridge.app.data.TokenStore
import com.trustbridge.app.data.VerificationRepository
import com.trustbridge.app.data.api.ApiClient
import com.trustbridge.app.push.PushRegistrar

/**
 * Creates the shared objects once (simple manual "dependency injection", no extra library).
 * Screens get what they need from here: (application as TrustBridgeApp).container.
 */
class AppContainer(context: Context) {
    val tokenStore = TokenStore(context)
    val api = ApiClient.create(tokenStore)
    val pushRegistrar = PushRegistrar(context, api, tokenStore)
    val authRepository = AuthRepository(api, tokenStore, pushRegistrar)
    val verificationRepository = VerificationRepository(api)
    val dealRepository = DealRepository(api)
    val payoutRepository = PayoutRepository(api)
    val profileRepository = ProfileRepository(api)
}

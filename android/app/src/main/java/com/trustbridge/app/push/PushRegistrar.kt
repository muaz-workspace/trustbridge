package com.trustbridge.app.push

import android.content.Context
import android.util.Log
import com.google.firebase.FirebaseApp
import com.google.firebase.messaging.FirebaseMessaging
import com.trustbridge.app.data.TokenStore
import com.trustbridge.app.data.api.ApiService
import com.trustbridge.app.data.api.DeviceRequest
import com.trustbridge.app.data.api.safeApiCall

/**
 * Tells the backend which phone to send this user's notifications to (the Firebase "token").
 *
 *   1. register()      after login / app start: asks Firebase for this phone's token
 *   2. onToken(token)  Firebase answers in TrustBridgeMessagingService.onRegistered -> we save it on the
 *                      phone and, if someone is logged in, send it to POST /api/devices
 *   3. unregister()    before logout: DELETE /api/devices, so the next person on this phone
 *                      does not get this user's notifications
 *
 * If Firebase is not set up yet (no google-services.json), everything here quietly does nothing.
 */
class PushRegistrar(
    private val context: Context,
    private val api: ApiService,
    private val tokenStore: TokenStore,
) {
    fun isAvailable(): Boolean = FirebaseApp.getApps(context).isNotEmpty()

    /** Step 1. The token arrives later in onToken(). Also re-sends a token we already know. */
    suspend fun register() {
        if (!isAvailable()) return
        tokenStore.pushToken()?.let { sendIfLoggedIn(it) }
        FirebaseMessaging.getInstance().register()
            .addOnSuccessListener { Log.i(TAG, "Firebase register() accepted; token comes in onRegistered") }
            .addOnFailureListener { Log.w(TAG, "Firebase register() failed", it) }
    }

    /** Step 2: called by TrustBridgeMessagingService.onRegistered (also when Firebase rotates the token). */
    suspend fun onToken(token: String) {
        Log.i(TAG, "Got Firebase token (${token.take(8)}...)")
        tokenStore.savePushToken(token)
        sendIfLoggedIn(token)
    }

    /** Step 3: before logging out. */
    suspend fun unregister() {
        val token = tokenStore.pushToken() ?: return
        safeApiCall { api.unregisterDevice(DeviceRequest(token)) }
    }

    private companion object { const val TAG = "Push" }

    private suspend fun sendIfLoggedIn(token: String) {
        if (tokenStore.load() != null) safeApiCall { api.registerDevice(DeviceRequest(token)) }
    }
}

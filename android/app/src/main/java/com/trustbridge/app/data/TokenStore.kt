package com.trustbridge.app.data

import android.content.Context
import androidx.datastore.preferences.core.booleanPreferencesKey
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.runBlocking

private val Context.dataStore by preferencesDataStore(name = "session")

/**
 * Saves the login token on the phone (Jetpack DataStore), so the user stays logged in
 * after closing the app. Only the token is stored, never the password.
 */
class TokenStore(private val context: Context) {

    private val tokenKey = stringPreferencesKey("token")
    private val pushTokenKey = stringPreferencesKey("push_token") // this phone's Firebase token

    private val introSeenKey = booleanPreferencesKey("intro_seen") // per phone: clear() keeps it

    // Kept in memory too, so the network interceptor can read it instantly.
    @Volatile
    private var cached: String? = null

    /** Load the saved token once when the app starts. */
    suspend fun load(): String? {
        cached = context.dataStore.data.map { it[tokenKey] }.first()
        return cached
    }

    fun currentToken(): String? = cached ?: runBlocking { load() }

    suspend fun save(token: String) {
        cached = token
        context.dataStore.edit { it[tokenKey] = token }
    }

    suspend fun savePushToken(token: String) {
        context.dataStore.edit { it[pushTokenKey] = token }
    }

    suspend fun pushToken(): String? = context.dataStore.data.map { it[pushTokenKey] }.first()

    /** Has this phone already shown the "How TrustBridge works" intro? */
    suspend fun introSeen(): Boolean = context.dataStore.data.map { it[introSeenKey] ?: false }.first()

    suspend fun setIntroSeen() {
        context.dataStore.edit { it[introSeenKey] = true }
    }

    suspend fun clear() {
        cached = null
        context.dataStore.edit { it.remove(tokenKey) }
    }
}

package com.trustbridge.app.ui.auth

import android.content.Context
import androidx.credentials.CredentialManager
import androidx.credentials.CustomCredential
import androidx.credentials.GetCredentialRequest
import androidx.credentials.exceptions.GetCredentialCancellationException
import androidx.credentials.exceptions.GetCredentialException
import androidx.credentials.exceptions.NoCredentialException
import com.google.android.libraries.identity.googleid.GetSignInWithGoogleOption
import com.google.android.libraries.identity.googleid.GoogleIdTokenCredential
import com.trustbridge.app.BuildConfig

/** What came back from Google's sign-in sheet. */
sealed interface GoogleSignInResult {
    data class Token(val idToken: String) : GoogleSignInResult
    data object Cancelled : GoogleSignInResult // the user closed the sheet: show nothing
    data class Failed(val message: String) : GoogleSignInResult
}

/**
 * "Sign in with Google" on the phone, with Android's Credential Manager: shows Google's own account
 * sheet and returns an ID token. The app never sees the Google password. The server checks the token
 * (POST /api/auth/google), so a made-up token gets nowhere.
 */
object GoogleSignIn {
    /** The button is shown only when a Web client ID was set at build time (local.properties google.webClientId). */
    val isConfigured: Boolean get() = BuildConfig.GOOGLE_WEB_CLIENT_ID.isNotBlank()

    /** [context] must be the Activity (the sheet is drawn over it). */
    suspend fun idToken(context: Context): GoogleSignInResult {
        val request = GetCredentialRequest.Builder()
            .addCredentialOption(GetSignInWithGoogleOption.Builder(BuildConfig.GOOGLE_WEB_CLIENT_ID).build())
            .build()
        return try {
            val credential = CredentialManager.create(context).getCredential(context, request).credential
            if (credential is CustomCredential && credential.type == GoogleIdTokenCredential.TYPE_GOOGLE_ID_TOKEN_CREDENTIAL) {
                GoogleSignInResult.Token(GoogleIdTokenCredential.createFrom(credential.data).idToken)
            } else {
                GoogleSignInResult.Failed("Google sign-in did not return an account. Please try again.")
            }
        } catch (e: GetCredentialCancellationException) {
            GoogleSignInResult.Cancelled
        } catch (e: NoCredentialException) {
            GoogleSignInResult.Failed("No Google account on this phone. Add one in Settings, or log in with email.")
        } catch (e: GetCredentialException) {
            GoogleSignInResult.Failed("Google sign-in is not available right now. Log in with email instead.")
        }
    }
}

package com.example.core

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import androidx.credentials.ClearCredentialStateRequest
import androidx.credentials.CredentialManager
import androidx.credentials.CustomCredential
import androidx.credentials.GetCredentialRequest
import androidx.credentials.exceptions.GetCredentialCancellationException
import androidx.credentials.exceptions.GetCredentialException
import androidx.credentials.exceptions.NoCredentialException
import com.google.android.libraries.identity.googleid.GetGoogleIdOption
import com.google.android.libraries.identity.googleid.GetSignInWithGoogleOption
import com.google.android.libraries.identity.googleid.GoogleIdTokenCredential

import kotlinx.coroutines.CancellationException

/**
 * Native Google Sign-In helper powered by Jetpack Credential Manager.
 * Uses server-provided google_web_client_id dynamically (zero hardcoded keys).
 */
object GoogleAuthHelper {

    suspend fun signIn(context: Context, webClientId: String): Result<String> {
        val cleanClientId = webClientId.trim()
        if (cleanClientId.isBlank()) {
            return Result.failure(IllegalStateException("Google Sign-In belum dikonfigurasi oleh admin."))
        }
        val uiContext = findActivity(context) ?: context

        return try {
            val credentialManager = CredentialManager.create(uiContext)
            val googleIdOption = GetGoogleIdOption.Builder()
                .setFilterByAuthorizedAccounts(false)
                .setServerClientId(cleanClientId)
                .setAutoSelectEnabled(false)
                .build()
            val req = GetCredentialRequest.Builder()
                .addCredentialOption(googleIdOption)
                .build()
            try {
                val result = credentialManager.getCredential(uiContext, req)
                extractGoogleIdToken(result.credential)
            } catch (ce: CancellationException) {
                throw ce
            } catch (_: NoCredentialException) {
                // Fall back to explicit Sign-In with Google dialog when no One-Tap credential is cached
                try {
                    val signInWithGoogle = GetSignInWithGoogleOption.Builder(cleanClientId).build()
                    val fallbackReq = GetCredentialRequest.Builder()
                        .addCredentialOption(signInWithGoogle)
                        .build()
                    val result = credentialManager.getCredential(uiContext, fallbackReq)
                    extractGoogleIdToken(result.credential)
                } catch (ce: CancellationException) {
                    throw ce
                } catch (_: GetCredentialCancellationException) {
                    Result.failure(IllegalStateException("Login Google dibatalkan."))
                } catch (_: NoCredentialException) {
                    Result.failure(IllegalStateException("Tidak ada akun Google yang tersedia di perangkat ini."))
                } catch (e: GetCredentialException) {
                    Result.failure(IllegalStateException(e.errorMessage?.toString()?.ifBlank { null } ?: "Gagal masuk dengan Google."))
                } catch (_: Throwable) {
                    Result.failure(IllegalStateException("Layanan Google Sign-In tidak tersedia di perangkat ini."))
                }
            }
        } catch (ce: CancellationException) {
            throw ce
        } catch (_: GetCredentialCancellationException) {
            Result.failure(IllegalStateException("Login Google dibatalkan."))
        } catch (e: GetCredentialException) {
            Result.failure(IllegalStateException(e.errorMessage?.toString()?.ifBlank { null } ?: "Gagal masuk dengan Google."))
        } catch (_: Throwable) {
            Result.failure(IllegalStateException("Layanan login Google tidak tersedia di perangkat ini."))
        }
    }

    suspend fun signOut(context: Context) {
        try {
            CredentialManager.create(context).clearCredentialState(ClearCredentialStateRequest())
        } catch (ce: CancellationException) {
            throw ce
        } catch (_: Throwable) {
        }
    }

    private fun extractGoogleIdToken(credential: androidx.credentials.Credential): Result<String> {
        if (credential is CustomCredential &&
            credential.type == GoogleIdTokenCredential.TYPE_GOOGLE_ID_TOKEN_CREDENTIAL
        ) {
            val parsed = runCatching { GoogleIdTokenCredential.createFrom(credential.data) }.getOrNull()
            val idToken = parsed?.idToken?.trim().orEmpty()
            if (idToken.isNotBlank()) {
                return Result.success(idToken)
            }
        }
        return Result.failure(IllegalStateException("Token Google tidak valid."))
    }

    private tailrec fun findActivity(context: Context): Activity? = when (context) {
        is Activity -> context
        is ContextWrapper -> findActivity(context.baseContext)
        else -> null
    }
}

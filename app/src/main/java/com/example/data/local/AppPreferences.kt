package com.example.data.local

import android.content.Context
import androidx.datastore.preferences.core.booleanPreferencesKey
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.map
import java.security.MessageDigest
import java.util.UUID

private val Context.skyzzDataStore by preferencesDataStore(name = "skyzz_pedia_prefs")

data class StoredSession(
    val serverBaseUrl: String = DEFAULT_SERVER_URL,
    val accessToken: String = "",
    val refreshToken: String = "",
    val guestToken: String = "",
    val deviceUuid: String = "",
    val appCacheId: String = "",
    val appPinHash: String = "",
    val trxPinHash: String = "",
    val biometricEnabled: Boolean = false
) {
    companion object {
        const val DEFAULT_SERVER_URL = "https://app.septianfr.web.id/api/v1/"
    }
}

class AppPreferences(private val context: Context) {
    private object Keys {
        val SERVER_URL = stringPreferencesKey("server_base_url")
        val ACCESS_TOKEN = stringPreferencesKey("access_token")
        val REFRESH_TOKEN = stringPreferencesKey("refresh_token")
        val GUEST_TOKEN = stringPreferencesKey("guest_token")
        val DEVICE_UUID = stringPreferencesKey("device_uuid")
        val APP_CACHE_ID = stringPreferencesKey("app_cache_id")
        val APP_PIN_HASH = stringPreferencesKey("app_pin_hash")
        val TRX_PIN_HASH = stringPreferencesKey("trx_pin_hash")
        val BIOMETRIC = booleanPreferencesKey("biometric_enabled")
    }

    val sessionFlow: Flow<StoredSession> = context.skyzzDataStore.data.map { p ->
        StoredSession(
            serverBaseUrl = p[Keys.SERVER_URL] ?: StoredSession.DEFAULT_SERVER_URL,
            accessToken = p[Keys.ACCESS_TOKEN] ?: "",
            refreshToken = p[Keys.REFRESH_TOKEN] ?: "",
            guestToken = p[Keys.GUEST_TOKEN] ?: "",
            deviceUuid = p[Keys.DEVICE_UUID] ?: "",
            appCacheId = p[Keys.APP_CACHE_ID] ?: "",
            appPinHash = p[Keys.APP_PIN_HASH] ?: "",
            trxPinHash = p[Keys.TRX_PIN_HASH] ?: "",
            biometricEnabled = p[Keys.BIOMETRIC] ?: false
        )
    }

    suspend fun ensureDeviceAndGuestIds(): StoredSession {
        val current = sessionFlow.first()
        if (current.deviceUuid.isNotBlank() && current.guestToken.isNotBlank()) return current
        val newUuid = current.deviceUuid.ifBlank { "AND-" + UUID.randomUUID().toString() }
        val newGuest = current.guestToken.ifBlank { "GST-" + UUID.randomUUID().toString().replace("-", "").take(20) }
        context.skyzzDataStore.edit {
            it[Keys.DEVICE_UUID] = newUuid
            it[Keys.GUEST_TOKEN] = newGuest
        }
        return current.copy(deviceUuid = newUuid, guestToken = newGuest)
    }

    suspend fun saveTokens(accessToken: String, refreshToken: String) {
        context.skyzzDataStore.edit {
            it[Keys.ACCESS_TOKEN] = accessToken
            it[Keys.REFRESH_TOKEN] = refreshToken
        }
    }

    suspend fun clearTokens() {
        context.skyzzDataStore.edit {
            it[Keys.ACCESS_TOKEN] = ""
            it[Keys.REFRESH_TOKEN] = ""
        }
    }

    suspend fun saveServerUrl(rawUrl: String) {
        val trimmed = rawUrl.trim().let { u ->
            val withScheme = if (u.startsWith("https://") || u.startsWith("http://")) u else "https://$u"
            if (withScheme.endsWith("/")) withScheme else "$withScheme/"
        }
        context.skyzzDataStore.edit { it[Keys.SERVER_URL] = trimmed }
    }

    suspend fun saveAppCacheId(cacheId: String) {
        context.skyzzDataStore.edit { it[Keys.APP_CACHE_ID] = cacheId }
    }

    suspend fun saveAppPin(pin: String) {
        context.skyzzDataStore.edit { it[Keys.APP_PIN_HASH] = if (pin.isBlank()) "" else sha256("APP:$pin") }
    }

    suspend fun saveTrxPin(pin: String) {
        context.skyzzDataStore.edit { it[Keys.TRX_PIN_HASH] = if (pin.isBlank()) "" else sha256("TRX:$pin") }
    }

    suspend fun setBiometricEnabled(enabled: Boolean) {
        context.skyzzDataStore.edit { it[Keys.BIOMETRIC] = enabled }
    }

    fun verifyAppPin(pin: String, storedHash: String): Boolean =
        storedHash.isNotBlank() && sha256("APP:$pin") == storedHash

    fun verifyTrxPin(pin: String, storedHash: String): Boolean =
        storedHash.isNotBlank() && sha256("TRX:$pin") == storedHash

    private fun sha256(input: String): String {
        val bytes = MessageDigest.getInstance("SHA-256").digest(input.toByteArray())
        return bytes.joinToString("") { "%02x".format(it) }
    }
}

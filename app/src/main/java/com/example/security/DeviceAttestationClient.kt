package com.example.security

import android.content.Context
import android.os.Build
import com.example.BuildConfig
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONArray
import org.json.JSONObject
import java.security.SecureRandom
import java.util.concurrent.TimeUnit

/**
 * Coordinates Challenge-Response + Android Key Attestation + Public Key Registration
 * with /api/v1/security/challenge and /api/v1/device/key/register.
 * Uses a dedicated bootstrap OkHttpClient without RequestSignatureInterceptor to prevent recursion.
 */
class DeviceAttestationClient(
    private val context: Context,
    private val baseHttpClient: OkHttpClient,
    private val keyStoreManager: DeviceKeyStoreManager,
    private val deviceUuidProvider: () -> String,
    private val appMetaHeaderProvider: () -> Map<String, String>
) {
    private val prefs by lazy(LazyThreadSafetyMode.SYNCHRONIZED) {
        context.getSharedPreferences("skyzz_device_key_meta", Context.MODE_PRIVATE)
    }
    private val bootstrapHttpClient: OkHttpClient by lazy(LazyThreadSafetyMode.SYNCHRONIZED) {
        baseHttpClient.newBuilder()
            .connectTimeout(5, TimeUnit.SECONDS)
            .readTimeout(7, TimeUnit.SECONDS)
            .writeTimeout(7, TimeUnit.SECONDS)
            .callTimeout(9, TimeUnit.SECONDS)
            .build()
    }
    private val regLock = Any()
    private val random = SecureRandom()

    @Volatile
    private var lastAttemptAtMs: Long = 0L

    fun isRegisteredLocally(): Boolean {
        if (!keyStoreManager.hasKeyPair()) return false
        val uuid = deviceUuidProvider()
        val identity = runCatching { keyStoreManager.getOrCreateKeyIdentity() }.getOrNull() ?: return false
        val expectedMarker = "$uuid:${identity.keyId}"
        return prefs.getString(PREF_MARKER, "") == expectedMarker
    }

    fun clearRegistrationMarker() {
        prefs.edit().remove(PREF_MARKER).apply()
    }

    fun ensureRegisteredBlocking(): Boolean {
        if (isRegisteredLocally()) return true
        return registerInternal(force = false)
    }

    fun forceRegisterBlocking(): Boolean {
        clearRegistrationMarker()
        return registerInternal(force = true)
    }

    private fun registerInternal(force: Boolean): Boolean = synchronized(regLock) {
        return try {
            if (!force && isRegisteredLocally()) return@synchronized true
            val nowMs = System.currentTimeMillis()
            if (!force && (nowMs - lastAttemptAtMs) < RETRY_COOLDOWN_MS) {
                return@synchronized isRegisteredLocally()
            }
            lastAttemptAtMs = nowMs

            val deviceUuid = deviceUuidProvider().trim()
            if (deviceUuid.isEmpty()) return@synchronized false

            // 1. Obtain single-use key attestation challenge from server
            val preIdentity = runCatching { keyStoreManager.getOrCreateKeyIdentity() }.getOrNull() ?: return@synchronized false
            val challengeReq = buildSignedBootstrapRequest(
                cleanPath = ShieldVault.pathSecurityChallenge(),
                rawQuery = "purpose=key_attest",
                method = "GET",
                jsonBody = null,
                deviceUuid = deviceUuid,
                keyId = preIdentity.keyId
            ) ?: return@synchronized false

            val challenge = runCatching {
                bootstrapHttpClient.newCall(challengeReq).execute().use { resp ->
                    if (!resp.isSuccessful) return@use ""
                    val root = JSONObject(resp.body?.string().orEmpty())
                    root.optJSONObject("data")?.optString("challenge", "").orEmpty().trim()
                }
            }.getOrDefault("")

        if (challenge.isEmpty()) {
            return false
        }

        // 2. Create hardware-attested Keystore ECDSA P-256 keypair bound to server challenge
        val identity = runCatching {
            keyStoreManager.createAttestedKeyIdentity(
                attestationChallenge = challenge.toByteArray(Charsets.UTF_8),
                forceRecreate = true
            )
        }.getOrNull() ?: return false

        // 3. Sign Proof-of-Possession challenge payload with Keystore private key
        val proofPayload = CanonicalPayloadBuilder.buildChallengeProofPayload(challenge, deviceUuid, identity.keyId)
        val challengeSignature = runCatching {
            keyStoreManager.signCanonical(proofPayload.toByteArray(Charsets.UTF_8))
        }.getOrNull() ?: return false

        val regJson = JSONObject().apply {
            put("device_uuid", deviceUuid)
            put("key_id", identity.keyId)
            put("algorithm", "ECDSA_P256_SHA256")
            put("public_key_spki", identity.publicKeySpkiBase64)
            put("challenge", challenge)
            put("challenge_signature", challengeSignature)
            put("hardware_backed", identity.hardwareBacked)
            put("attestation_chain", JSONArray(identity.attestationChainBase64))
            put("app_version", BuildConfig.VERSION_NAME)
            put("package_name", BuildConfig.APPLICATION_ID)
            put("android_sdk", Build.VERSION.SDK_INT)
        }.toString()

        val regPath = ShieldVault.pathDeviceKeyRegister()
        val regReq = buildSignedBootstrapRequest(
            cleanPath = regPath,
            rawQuery = "",
            method = "POST",
            jsonBody = regJson,
            deviceUuid = deviceUuid,
            keyId = identity.keyId
        ) ?: return@synchronized false

        val registered = runCatching {
            bootstrapHttpClient.newCall(regReq).execute().use { resp ->
                if (!resp.isSuccessful) return@use false
                val root = JSONObject(resp.body?.string().orEmpty())
                root.optBoolean("success", false)
            }
        }.getOrDefault(false)

        if (registered) {
            prefs.edit()
                .putString(PREF_MARKER, "$deviceUuid:${identity.keyId}")
                .apply()
        }
        registered
        } catch (_: Throwable) {
            false
        }
    }

    private fun buildSignedBootstrapRequest(
        cleanPath: String,
        rawQuery: String,
        method: String,
        jsonBody: String?,
        deviceUuid: String,
        keyId: String
    ): Request? {
        return runCatching {
            val fullUrl = buildString {
                append(ShieldVault.apiBase())
                append(cleanPath)
                if (rawQuery.isNotEmpty()) append('?').append(rawQuery)
            }
            val ts = (System.currentTimeMillis() / 1000L).toString()
            val nonce = generateNonce()
            val bodyBytes = jsonBody?.toByteArray(Charsets.UTF_8)
            val bodySha = CanonicalPayloadBuilder.computeBodySha256(
                bodyBytes = bodyBytes,
                contentType = if (jsonBody != null) "application/json; charset=utf-8" else null
            )
            val canonical = CanonicalPayloadBuilder.buildCanonicalString(
                method = method,
                cleanApiPath = cleanPath,
                rawQuery = rawQuery,
                timestampSec = ts,
                nonce = nonce,
                deviceUuid = deviceUuid,
                keyId = keyId,
                bodySha256 = bodySha
            )
            val sig = keyStoreManager.signCanonical(canonical.toByteArray(Charsets.UTF_8))

            val builder = Request.Builder().url(fullUrl)
            appMetaHeaderProvider().forEach { (k, v) ->
                builder.header(k, ShieldVault.sanitizeHttpHeaderValue(v))
            }
            builder
                .header("Accept", "application/json")
                .header("X-Device-Uuid", ShieldVault.sanitizeHttpHeaderValue(deviceUuid))
                .header("X-Device-Key-Id", ShieldVault.sanitizeHttpHeaderValue(keyId))
                .header("X-Request-Timestamp", ts)
                .header("X-Request-Nonce", nonce)
                .header("X-Body-Sha256", bodySha)
                .header("X-Request-Signature", ShieldVault.sanitizeHttpHeaderValue(sig))

            if (method.equals("POST", ignoreCase = true)) {
                val body = (jsonBody ?: "{}").toRequestBody("application/json; charset=utf-8".toMediaType())
                builder.post(body)
            } else {
                builder.get()
            }
            builder.build()
        }.getOrNull()
    }

    private fun generateNonce(): String {
        val bytes = ByteArray(12)
        random.nextBytes(bytes)
        return bytes.joinToString("") { "%02x".format(it) }
    }

    companion object {
        private const val PREF_MARKER = "registered_key_marker"
        private const val RETRY_COOLDOWN_MS = 12_000L
    }
}

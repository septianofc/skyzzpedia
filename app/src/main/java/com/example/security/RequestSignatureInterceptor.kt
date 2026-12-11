package com.example.security

import okhttp3.Interceptor
import okhttp3.Request
import okhttp3.Response
import okio.Buffer
import java.security.SecureRandom

/**
 * OkHttp application interceptor that cryptographically signs EVERY GET, POST, PUT, PATCH, DELETE
 * API call against Skyzz Pedia's backend using the hardware-backed ECDSA P-256 Keystore key.
 * Automatically triggers key registration on first launch or HTTP 428 DEVICE_KEY_NOT_REGISTERED.
 */
class RequestSignatureInterceptor(
    private val keyStoreManager: DeviceKeyStoreManager,
    private val attestationClient: DeviceAttestationClient,
    private val deviceUuidProvider: () -> String
) : Interceptor {

    private val random = SecureRandom()

    override fun intercept(chain: Interceptor.Chain): Response {
        val original = chain.request()
        val apiBase = ShieldVault.apiBase()
        val urlStr = original.url.toString()
        if (!urlStr.startsWith(apiBase, ignoreCase = true)) {
            return chain.proceed(original)
        }

        val cleanPath = CanonicalPayloadBuilder.normalizeApiPath(
            rawUrlPath = original.url.encodedPath,
            apiPrefix = ShieldVault.apiPathSegment()
        )
        val rawQuery = original.url.encodedQuery.orEmpty()

        val skipPreRegister = cleanPath == ShieldVault.pathAppHealth() ||
            cleanPath == ShieldVault.pathSecurityChallenge() ||
            cleanPath == ShieldVault.pathDeviceKeyRegister()

        if (!skipPreRegister) {
            runCatching { attestationClient.ensureRegisteredBlocking() }
        }

        val signedRequest = runCatching { signRequest(original, cleanPath, rawQuery) }.getOrDefault(original)
        val response = chain.proceed(signedRequest)

        if (response.code == 428 && !skipPreRegister) {
            val errBody = runCatching { response.peekBody(2048).string() }.getOrDefault("")
            if (errBody.contains("DEVICE_KEY_NOT_REGISTERED", ignoreCase = true) ||
                errBody.contains("DEVICE_KEY_REVOKED", ignoreCase = true)
            ) {
                response.close()
                val reRegistered = runCatching { attestationClient.forceRegisterBlocking() }.getOrDefault(false)
                if (reRegistered) {
                    val resigned = runCatching { signRequest(original, cleanPath, rawQuery) }.getOrDefault(original)
                    return chain.proceed(resigned)
                }
            }
        }
        return response
    }

    private fun signRequest(request: Request, cleanPath: String, rawQuery: String): Request {
        val deviceUuid = deviceUuidProvider().trim()
        val identity = runCatching { keyStoreManager.getOrCreateKeyIdentity() }.getOrNull() ?: return request

        val ts = (System.currentTimeMillis() / 1000L).toString()
        val nonce = generateNonce()
        val reqBody = request.body
        val contentType = reqBody?.contentType()?.toString()

        val bodySha256 = if (reqBody == null) {
            CanonicalPayloadBuilder.EMPTY_BODY_SHA256
        } else if (contentType?.lowercase()?.startsWith("multipart/form-data") == true) {
            CanonicalPayloadBuilder.MULTIPART_BODY_MARKER
        } else {
            runCatching {
                val buf = Buffer()
                reqBody.writeTo(buf)
                CanonicalPayloadBuilder.computeBodySha256(buf.readByteArray(), contentType)
            }.getOrDefault(CanonicalPayloadBuilder.EMPTY_BODY_SHA256)
        }

        val canonical = CanonicalPayloadBuilder.buildCanonicalString(
            method = request.method,
            cleanApiPath = cleanPath,
            rawQuery = rawQuery,
            timestampSec = ts,
            nonce = nonce,
            deviceUuid = deviceUuid,
            keyId = identity.keyId,
            bodySha256 = bodySha256
        )

        val signatureB64 = runCatching {
            keyStoreManager.signCanonical(canonical.toByteArray(Charsets.UTF_8))
        }.getOrNull() ?: return request

        return request.newBuilder()
            .header("X-Device-Uuid", deviceUuid)
            .header("X-Device-Key-Id", identity.keyId)
            .header("X-Request-Timestamp", ts)
            .header("X-Request-Nonce", nonce)
            .header("X-Body-Sha256", bodySha256)
            .header("X-Request-Signature", signatureB64)
            .build()
    }

    private fun generateNonce(): String {
        val bytes = ByteArray(12)
        random.nextBytes(bytes)
        return bytes.joinToString("") { "%02x".format(it) }
    }
}

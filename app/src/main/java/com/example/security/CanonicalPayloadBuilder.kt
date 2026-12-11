package com.example.security

import java.security.MessageDigest

/**
 * Deterministic canonical HTTP request builder shared identically between Android client
 * and PHP backend RequestSignatureVerifier.
 * Pure Kotlin (no android.* dependencies) for deterministic JVM unit testing.
 */
object CanonicalPayloadBuilder {

    const val MULTIPART_BODY_MARKER = "MULTIPART_FORM"
    const val EMPTY_BODY_SHA256 = "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855"

    fun sha256Hex(bytes: ByteArray): String {
        val digest = MessageDigest.getInstance("SHA-256").digest(bytes)
        val hex = CharArray(digest.size * 2)
        val alphabet = "0123456789abcdef"
        for (i in digest.indices) {
            val v = digest[i].toInt() and 0xFF
            hex[i * 2] = alphabet[v ushr 4]
            hex[i * 2 + 1] = alphabet[v and 0x0F]
        }
        return String(hex)
    }

    fun normalizeApiPath(rawUrlPath: String, apiPrefix: String = "/api/v1"): String {
        val cleanPrefix = "/" + apiPrefix.trim('/')
        var path = rawUrlPath.trim()
        if (path.isEmpty()) return "/"
        if (!path.startsWith("/")) path = "/$path"

        val idxPrefix = path.indexOf(cleanPrefix, ignoreCase = true)
        if (idxPrefix >= 0) {
            path = path.substring(idxPrefix + cleanPrefix.length)
        }
        if (path.startsWith("/index.php", ignoreCase = true)) {
            path = path.substring("/index.php".length)
        }
        val trimmed = path.trim('/')
        return if (trimmed.isEmpty()) "/" else "/$trimmed"
    }

    fun computeBodySha256(bodyBytes: ByteArray?, contentType: String?): String {
        val ct = contentType?.trim()?.lowercase().orEmpty()
        if (ct.startsWith("multipart/form-data")) {
            return MULTIPART_BODY_MARKER
        }
        if (bodyBytes == null || bodyBytes.isEmpty()) {
            return EMPTY_BODY_SHA256
        }
        return sha256Hex(bodyBytes)
    }

    fun buildCanonicalString(
        method: String,
        cleanApiPath: String,
        rawQuery: String,
        timestampSec: String,
        nonce: String,
        deviceUuid: String,
        keyId: String,
        bodySha256: String
    ): String {
        val upperMethod = method.trim().uppercase().ifEmpty { "GET" }
        val normalizedPath = cleanApiPath.trim().let {
            if (it.isEmpty()) "/" else if (it.startsWith("/")) it else "/$it"
        }
        val cleanQuery = rawQuery.trim().removePrefix("?")
        return buildString(192) {
            append(upperMethod).append('\n')
            append(normalizedPath).append('\n')
            append(cleanQuery).append('\n')
            append(timestampSec.trim()).append('\n')
            append(nonce.trim()).append('\n')
            append(deviceUuid.trim()).append('\n')
            append(keyId.trim()).append('\n')
            append(bodySha256.trim())
        }
    }

    fun buildChallengeProofPayload(challenge: String, deviceUuid: String, keyId: String): String {
        return "${challenge.trim()}|${deviceUuid.trim()}|${keyId.trim()}"
    }
}

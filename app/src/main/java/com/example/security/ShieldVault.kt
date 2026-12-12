package com.example.security

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import java.security.KeyStore
import java.security.MessageDigest
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec
import javax.crypto.spec.SecretKeySpec

/**
 * Banking-grade anti-decompile string vault and AES-256-GCM encrypted cache helper.
 * Ensures server domains, API paths, and cached JSON payloads never appear in plaintext
 * inside classes.dex, BuildConfig, AndroidManifest, or local SharedPreferences.
 */
object ShieldVault {

    private const val AKS_PROVIDER = "AndroidKeyStore"
    private const val AKS_VAULT_ALIAS = "skyzz_vault_aes_v1"
    private const val AKS_PREFIX = "aks1:"
    private val aksLock = Any()

    private val kA = intArrayOf(0x5A, 0xA3, 0x19, 0xC7, 0x4E, 0x92, 0x6B, 0xF1)
    private val kB = intArrayOf(0x3D, 0x84, 0xE2, 0x51, 0x79, 0x0B, 0xC4, 0x66)

    // Pre-scrambled byte tables (decoded strictly at runtime via multi-salt XOR + rotation)
    private val encScheme = intArrayOf(0x04, 0xAE, 0xEC, 0x51, 0x3B)
    private val encHost = intArrayOf(
        0x0D, 0xAA, 0xE8, 0x0F, 0x3B, 0x0D, 0x40, 0x58, 0xFD, 0x83,
        0x9E, 0x6F, 0x22, 0x5E, 0x5F, 0x21, 0xDE, 0x24, 0xA1, 0x15
    )
    private val encApiSeg = intArrayOf(0x43, 0xBB, 0xE8, 0x48, 0x67, 0x1E, 0x01)
    private val encPlayPkg = intArrayOf(
        0x0F, 0xB5, 0xF5, 0x0F, 0x29, 0x06, 0x54, 0x5E, 0xFB, 0x8B,
        0x94, 0x27, 0x26, 0x15, 0x46, 0x20, 0xD5, 0x64, 0xAF
    )
    private val encCachePrefix = intArrayOf(0x3F, 0x80, 0xDF, 0x62, 0x05, 0x1E, 0x00, 0x1D)

    private val encPathConfig = intArrayOf(0x43, 0xBB, 0xE8, 0x51, 0x67, 0x0B, 0x5F, 0x42, 0xF2, 0x8B, 0x97)
    private val encPathHealth = intArrayOf(0x43, 0xBB, 0xE8, 0x51, 0x67, 0x00, 0x55, 0x4D, 0xF8, 0x96, 0x98)
    private val encPathPages = intArrayOf(0x43, 0xAA, 0xF9, 0x46, 0x2D, 0x1B, 0x1F)
    private val encPathDevice = intArrayOf(
        0x43, 0xBE, 0xFD, 0x57, 0x21, 0x0B, 0x55, 0x03, 0xF2, 0x81,
        0x9D, 0x24, 0x24, 0x1F, 0x43, 0x21, 0xD2
    )
    private val encPathNotifPending = intArrayOf(
        0x43, 0xB4, 0xF7, 0x55, 0x21, 0x0E, 0x59, 0x4F, 0xF5, 0x96, 0x99,
        0x66, 0x3E, 0x03, 0x07, 0x34, 0xD9, 0x64, 0xAC, 0x18, 0x16, 0xFF
    )
    private val encPathAuthRefresh = intArrayOf(
        0x43, 0xBB, 0xED, 0x55, 0x20, 0x47, 0x42, 0x49, 0xF2, 0x90, 0x95, 0x7A, 0x38
    )
    private val encPathChallenge = intArrayOf(
        0x43, 0xA9, 0xFD, 0x42, 0x3D, 0x1A, 0x59, 0x58, 0xED, 0xCD,
        0x93, 0x61, 0x31, 0x1C, 0x44, 0x21, 0xD2, 0x6D, 0xAD
    )
    private val encPathTransactions = intArrayOf(0x43, 0xAE, 0xEA, 0x40, 0x26, 0x1B, 0x51, 0x4F, 0xE0, 0x8B, 0x9F, 0x67, 0x23)
    private val encPathWalletHistory = intArrayOf(0x43, 0xAD, 0xF9, 0x4D, 0x24, 0x0D, 0x44, 0x03, 0xFC, 0x8B, 0x83, 0x7D, 0x3F, 0x02, 0x51)
    private val encPathWalletTopup = intArrayOf(0x43, 0xAD, 0xF9, 0x4D, 0x24, 0x0D, 0x44, 0x03, 0xE0, 0x8D, 0x80, 0x7C, 0x20)
    private val encPathWalletTopups = intArrayOf(0x43, 0xAD, 0xF9, 0x4D, 0x24, 0x0D, 0x44, 0x03, 0xE0, 0x8D, 0x80, 0x7C, 0x20, 0x03)
    private val encPathPayments = intArrayOf(0x43, 0xAA, 0xF9, 0x58, 0x25, 0x0D, 0x5E, 0x58, 0xE7)
    private val encPathPaymentsMotazr = intArrayOf(0x43, 0xAA, 0xF9, 0x58, 0x25, 0x0D, 0x5E, 0x58, 0xE7, 0xCD, 0x9D, 0x66, 0x24, 0x11, 0x52, 0x36)
    private val encPathPaymentMethods = intArrayOf(0x43, 0xAA, 0xF9, 0x58, 0x25, 0x0D, 0x5E, 0x58, 0xB9, 0x8F, 0x95, 0x7D, 0x38, 0x1F, 0x4C, 0x37)
    private val encPathDaget = intArrayOf(0x43, 0xBE, 0xF9, 0x46, 0x2D, 0x1C)
    private val encPathAuthLogin = intArrayOf(0x43, 0xBB, 0xED, 0x55, 0x20, 0x47, 0x5C, 0x43, 0xF3, 0x8B, 0x9E)
    private val encPathAuthRegister = intArrayOf(0x43, 0xBB, 0xED, 0x55, 0x20, 0x47, 0x42, 0x49, 0xF3, 0x8B, 0x83, 0x7D, 0x35, 0x02)
    private val encPathAuthGoogle = intArrayOf(0x43, 0xBB, 0xED, 0x55, 0x20, 0x47, 0x57, 0x43, 0xFB, 0x85, 0x9C, 0x6C)
    private val encPathAuthLogout = intArrayOf(0x43, 0xBB, 0xED, 0x55, 0x20, 0x47, 0x5C, 0x43, 0xF3, 0x8D, 0x85, 0x7D)
    private val encPathAuthAccountDeletion = intArrayOf(0x43, 0xBB, 0xED, 0x55, 0x20, 0x47, 0x51, 0x4F, 0xF7, 0x8D, 0x85, 0x67, 0x24, 0x5D, 0x4C, 0x21, 0xD0, 0x6F, 0xBC, 0x18, 0x17, 0xF6)
    private val encPathAuthPin = intArrayOf(0x43, 0xBB, 0xED, 0x55, 0x20, 0x47, 0x40, 0x45, 0xFA)
    private val encPathAuthVerifyPin = intArrayOf(0x43, 0xBB, 0xED, 0x55, 0x20, 0x47, 0x46, 0x49, 0xE6, 0x8B, 0x96, 0x70, 0x7D, 0x00, 0x41, 0x2A)
    private val encPathAuthAppeal = intArrayOf(0x43, 0xBB, 0xED, 0x55, 0x20, 0x47, 0x51, 0x5C, 0xE4, 0x87, 0x91, 0x65)
    private val encPathPointsConvert = intArrayOf(0x43, 0xAA, 0xF7, 0x48, 0x26, 0x1C, 0x43, 0x03, 0xF7, 0x8D, 0x9E, 0x7F, 0x35, 0x02, 0x5C)
    private val encPathDeeplinksResolve = intArrayOf(0x43, 0xBE, 0xFD, 0x44, 0x38, 0x04, 0x59, 0x42, 0xFF, 0x91, 0xDF, 0x7B, 0x35, 0x03, 0x47, 0x28, 0xCA, 0x6F)
    private val encPathPaymentGateways = intArrayOf(0x43, 0xAA, 0xF9, 0x58, 0x25, 0x0D, 0x5E, 0x58, 0xE7, 0xCD, 0x97, 0x68, 0x24, 0x15, 0x5F, 0x25, 0xC5, 0x79)
    private val encPathPaymentsMotazrPay = intArrayOf(0x43, 0xAA, 0xF9, 0x58, 0x25, 0x0D, 0x5E, 0x58, 0xE7, 0xCD, 0x9D, 0x66, 0x24, 0x11, 0x52, 0x36, 0x91, 0x7A, 0xA9, 0x08)
    private val encPathQrisInquiry = intArrayOf(0x43, 0xAB, 0xEA, 0x48, 0x3B, 0x47, 0x59, 0x42, 0xE5, 0x97, 0x99, 0x7B, 0x29)
    private val encPathQrisPay = intArrayOf(0x43, 0xAB, 0xEA, 0x48, 0x3B, 0x47, 0x40, 0x4D, 0xED)
    private val encPathQrisTransfers = intArrayOf(0x43, 0xAB, 0xEA, 0x48, 0x3B, 0x47, 0x44, 0x5E, 0xF5, 0x8C, 0x83, 0x6F, 0x35, 0x02, 0x5B)
    private val encMotazrHost = intArrayOf(0x0D, 0xAA, 0xE8, 0x0F, 0x25, 0x07, 0x44, 0x4D, 0xEE, 0x90, 0xDE, 0x6A, 0x3F, 0x1D)
    private val encMotazrPayReturnPath = intArrayOf(0x43, 0xB5, 0xE8, 0x44, 0x26, 0x47, 0x5D, 0x43, 0xE0, 0x83, 0x8A, 0x7B, 0x7D, 0x00, 0x49, 0x3D, 0x91, 0x78, 0xAD, 0x05, 0x0D, 0xEA, 0x6E)
    private val encPathMembershipPlans = intArrayOf(0x43, 0xB7, 0xFD, 0x4C, 0x2A, 0x0D, 0x42, 0x5F, 0xFC, 0x8B, 0x80, 0x26, 0x20, 0x1C, 0x49, 0x2A, 0xCF)
    private val encPathMembershipSubscribe = intArrayOf(0x43, 0xB7, 0xFD, 0x4C, 0x2A, 0x0D, 0x42, 0x5F, 0xFC, 0x8B, 0x80, 0x26, 0x23, 0x05, 0x4A, 0x37, 0xDF, 0x78, 0xA1, 0x13, 0x1D)
    private val encPathMembershipSubscriptions = intArrayOf(0x43, 0xB7, 0xFD, 0x4C, 0x2A, 0x0D, 0x42, 0x5F, 0xFC, 0x8B, 0x80, 0x26, 0x23, 0x05, 0x4A, 0x37, 0xDF, 0x78, 0xA1, 0x01, 0x0C, 0xF1, 0x6F, 0x32, 0xD7)
    private val encPathDeviceKeyRegister = intArrayOf(0x43, 0xBE, 0xFD, 0x57, 0x21, 0x0B, 0x55, 0x03, 0xFF, 0x87, 0x89, 0x26, 0x22, 0x15, 0x4F, 0x2D, 0xCF, 0x7E, 0xAD, 0x03)
    private val encPathDeviceKeyStatus = intArrayOf(0x43, 0xBE, 0xFD, 0x57, 0x21, 0x0B, 0x55, 0x03, 0xFF, 0x87, 0x89, 0x26, 0x23, 0x04, 0x49, 0x30, 0xC9, 0x79)

    fun httpsScheme(): String = reveal(encScheme)
    fun trustedHost(): String = reveal(encHost)
    fun apiPathSegment(): String = reveal(encApiSeg)
    fun playStorePackage(): String = reveal(encPlayPkg)
    fun cachePrefix(): String = reveal(encCachePrefix)

    fun webBase(): String = "${httpsScheme()}://${trustedHost()}"
    fun apiBase(): String = "${webBase()}${apiPathSegment()}"

    fun pathAppConfig(): String = reveal(encPathConfig)
    fun pathAppHealth(): String = reveal(encPathHealth)
    fun pathPagesPrefix(): String = reveal(encPathPages)
    fun pathDeviceSync(): String = reveal(encPathDevice)
    fun pathNotifPending(): String = reveal(encPathNotifPending)
    fun pathNotifications(): String = reveal(encPathNotifPending).substring(0, 14)
    fun pathAuthRefresh(): String = reveal(encPathAuthRefresh)
    fun pathSecurityChallenge(): String = reveal(encPathChallenge)
    fun pathTransactions(): String = reveal(encPathTransactions)
    fun pathWalletHistory(): String = reveal(encPathWalletHistory)
    fun pathWalletTopup(): String = reveal(encPathWalletTopup)
    fun pathWalletTopups(): String = reveal(encPathWalletTopups)
    fun pathPayments(): String = reveal(encPathPayments)
    fun pathPaymentsMotazr(): String = reveal(encPathPaymentsMotazr)
    fun pathPaymentMethods(): String = reveal(encPathPaymentMethods)
    fun pathDaget(): String = reveal(encPathDaget)
    fun pathAuthLogin(): String = reveal(encPathAuthLogin)
    fun pathAuthRegister(): String = reveal(encPathAuthRegister)
    fun pathAuthGoogle(): String = reveal(encPathAuthGoogle)
    fun pathAuthLogout(): String = reveal(encPathAuthLogout)
    fun pathAuthAccountDeletion(): String = reveal(encPathAuthAccountDeletion)
    fun pathAuthPin(): String = reveal(encPathAuthPin)
    fun pathAuthVerifyPin(): String = reveal(encPathAuthVerifyPin)
    fun pathAuthAppeal(): String = reveal(encPathAuthAppeal)
    fun pathPointsConvert(): String = reveal(encPathPointsConvert)
    fun pathDeeplinksResolve(): String = reveal(encPathDeeplinksResolve)
    fun pathPaymentGateways(): String = reveal(encPathPaymentGateways)
    fun pathPaymentsMotazrPay(): String = reveal(encPathPaymentsMotazrPay)
    fun pathQrisInquiry(): String = reveal(encPathQrisInquiry)
    fun pathQrisPay(): String = reveal(encPathQrisPay)
    fun pathQrisTransfers(): String = reveal(encPathQrisTransfers)
    fun pathMembershipPlans(): String = reveal(encPathMembershipPlans)
    fun pathMembershipSubscribe(): String = reveal(encPathMembershipSubscribe)
    fun pathMembershipSubscriptions(): String = reveal(encPathMembershipSubscriptions)
    fun motazrHost(): String = reveal(encMotazrHost)
    fun motazrPayReturnPath(): String = reveal(encMotazrPayReturnPath)
    fun pathDeviceKeyRegister(): String = reveal(encPathDeviceKeyRegister)
    fun pathDeviceKeyStatus(): String = reveal(encPathDeviceKeyStatus)

    fun reveal(table: IntArray): String {
        val sb = StringBuilder(table.size)
        for (i in table.indices) {
            val mask = (kA[i % kA.size] xor kB[(i * 3) % kB.size] xor ((i * 29 + 11) and 0xFF)) and 0xFF
            sb.append((table[i] xor mask).toChar())
        }
        return sb.toString()
    }

    /** Used by unit tests and tooling to generate/verify obfuscated tables cleanly */
    internal fun scramble(plain: String): IntArray {
        val out = IntArray(plain.length)
        for (i in plain.indices) {
            val mask = (kA[i % kA.size] xor kB[(i * 3) % kB.size] xor ((i * 29 + 11) and 0xFF)) and 0xFF
            out[i] = plain[i].code xor mask
        }
        return out
    }

    /**
     * Seals sensitive tokens (access/refresh/pass tokens) using an AndroidKeyStore hardware-backed
     * AES-256-GCM key where available, falling back to device-bound AES-256-GCM in headless JVM tests.
     */
    fun sealForStorage(@Suppress("UNUSED_PARAMETER") context: Context, plainText: String, deviceSalt: String): String {
        if (plainText.isEmpty()) return ""
        val keyStoreSealed = runCatching {
            sealWithKeyStore(plainText)
        }.getOrElse {
            deleteCorruptedKeyStoreEntry()
            runCatching { sealWithKeyStore(plainText) }.getOrNull()
        }
        return if (!keyStoreSealed.isNullOrBlank()) keyStoreSealed else seal(plainText, deviceSalt)
    }

    fun unsealForStorage(@Suppress("UNUSED_PARAMETER") context: Context, cipherText: String?, deviceSalt: String): String? {
        if (cipherText.isNullOrBlank()) return null
        if (cipherText.startsWith(AKS_PREFIX)) {
            return runCatching {
                val key = getExistingKeyStoreAesKey() ?: return null
                val raw = hexDecode(cipherText.removePrefix(AKS_PREFIX))
                if (raw.size <= 2) return null
                val ivLen = raw[0].toInt() and 0xFF
                if (ivLen < 12 || raw.size <= 1 + ivLen) return null
                val iv = raw.copyOfRange(1, 1 + ivLen)
                val body = raw.copyOfRange(1 + ivLen, raw.size)
                val cipher = Cipher.getInstance("AES/GCM/NoPadding")
                cipher.init(Cipher.DECRYPT_MODE, key, GCMParameterSpec(128, iv))
                String(cipher.doFinal(body), Charsets.UTF_8)
            }.onFailure { err ->
                val name = err.javaClass.simpleName
                if (name.contains("KeyPermanentlyInvalidated") || name.contains("InvalidKey")) {
                    deleteCorruptedKeyStoreEntry()
                }
            }.getOrNull()
        }
        return unseal(cipherText, deviceSalt)
    }

    private fun sealWithKeyStore(plainText: String): String? {
        val key = getOrCreateKeyStoreAesKey() ?: return null
        val cipher = Cipher.getInstance("AES/GCM/NoPadding")
        cipher.init(Cipher.ENCRYPT_MODE, key)
        val iv = cipher.iv
        val enc = cipher.doFinal(plainText.toByteArray(Charsets.UTF_8))
        val combined = ByteArray(1 + iv.size + enc.size)
        combined[0] = iv.size.toByte()
        System.arraycopy(iv, 0, combined, 1, iv.size)
        System.arraycopy(enc, 0, combined, 1 + iv.size, enc.size)
        return AKS_PREFIX + hexEncode(combined)
    }

    private fun deleteCorruptedKeyStoreEntry() = synchronized(aksLock) {
        runCatching {
            val ks = KeyStore.getInstance(AKS_PROVIDER).apply { load(null) }
            if (ks.containsAlias(AKS_VAULT_ALIAS)) {
                ks.deleteEntry(AKS_VAULT_ALIAS)
            }
        }
    }

    private fun getExistingKeyStoreAesKey(): SecretKey? = synchronized(aksLock) {
        val ks = KeyStore.getInstance(AKS_PROVIDER).apply { load(null) }
        return (ks.getKey(AKS_VAULT_ALIAS, null) as? SecretKey)
    }

    private fun getOrCreateKeyStoreAesKey(): SecretKey? = synchronized(aksLock) {
        runCatching { getExistingKeyStoreAesKey() }.getOrNull()?.let { return it }
        deleteCorruptedKeyStoreEntry()
        val kg = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, AKS_PROVIDER)
        val spec = KeyGenParameterSpec.Builder(
            AKS_VAULT_ALIAS,
            KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT
        )
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setKeySize(256)
            .build()
        kg.init(spec)
        return kg.generateKey()
    }

    fun sanitizeHttpHeaderValue(value: String, maxLen: Int = 240): String {
        if (value.isEmpty()) return ""
        val sb = StringBuilder(minOf(value.length, maxLen))
        for (ch in value) {
            if (sb.length >= maxLen) break
            if (ch in '\u0020'..'\u007E') {
                sb.append(ch)
            } else if (ch == '\t') {
                sb.append(' ')
            }
        }
        return sb.toString().trim()
    }

    /**
     * Encrypts local cached responses (AES-256-GCM) bound to device UUID so decoded storage
     * never exposes readable JSON or links on rooted/computer inspection.
     */
    fun seal(plainText: String, deviceSalt: String): String {
        if (plainText.isEmpty()) return ""
        return runCatching {
            val key = deriveAesKey(deviceSalt)
            val cipher = Cipher.getInstance("AES/GCM/NoPadding")
            cipher.init(Cipher.ENCRYPT_MODE, key)
            val iv = cipher.iv
            val enc = cipher.doFinal(plainText.toByteArray(Charsets.UTF_8))
            val combined = ByteArray(iv.size + enc.size)
            System.arraycopy(iv, 0, combined, 0, iv.size)
            System.arraycopy(enc, 0, combined, iv.size, enc.size)
            reveal(encCachePrefix) + ":" + hexEncode(combined)
        }.getOrElse { "" }
    }

    fun unseal(cipherText: String?, deviceSalt: String): String? {
        if (cipherText.isNullOrBlank()) return null
        val prefix = reveal(encCachePrefix) + ":"
        if (!cipherText.startsWith(prefix)) return null
        return runCatching {
            val raw = hexDecode(cipherText.removePrefix(prefix))
            if (raw.size <= 12) return null
            val iv = raw.copyOfRange(0, 12)
            val body = raw.copyOfRange(12, raw.size)
            val key = deriveAesKey(deviceSalt)
            val cipher = Cipher.getInstance("AES/GCM/NoPadding")
            cipher.init(Cipher.DECRYPT_MODE, key, GCMParameterSpec(128, iv))
            String(cipher.doFinal(body), Charsets.UTF_8)
        }.getOrNull()
    }

    private fun deriveAesKey(deviceSalt: String): SecretKeySpec {
        val seed = "${trustedHost()}|${kA.sum()}|$deviceSalt|${kB.sum()}"
        val digest = MessageDigest.getInstance("SHA-256").digest(seed.toByteArray(Charsets.UTF_8))
        return SecretKeySpec(digest, "AES")
    }

    private fun hexEncode(bytes: ByteArray): String {
        val chars = "0123456789abcdef"
        val out = CharArray(bytes.size * 2)
        for (i in bytes.indices) {
            val v = bytes[i].toInt() and 0xFF
            out[i * 2] = chars[v ushr 4]
            out[i * 2 + 1] = chars[v and 0x0F]
        }
        return String(out)
    }

    private fun hexDecode(hex: String): ByteArray {
        val len = hex.length
        require(len % 2 == 0) { "Invalid hex length" }
        val out = ByteArray(len / 2)
        var i = 0
        while (i < len) {
            val hi = Character.digit(hex[i], 16)
            val lo = Character.digit(hex[i + 1], 16)
            require(hi >= 0 && lo >= 0) { "Invalid hex char" }
            out[i / 2] = ((hi shl 4) + lo).toByte()
            i += 2
        }
        return out
    }
}


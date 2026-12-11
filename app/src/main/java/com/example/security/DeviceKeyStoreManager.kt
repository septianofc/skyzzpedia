package com.example.security

import android.os.Build
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyInfo
import android.security.keystore.KeyProperties
import android.util.Base64
import java.security.KeyFactory
import java.security.KeyPairGenerator
import java.security.KeyStore
import java.security.PrivateKey
import java.security.Signature
import java.security.spec.ECGenParameterSpec

/**
 * Per-installation hardware-backed ECDSA P-256 key manager stored inside AndroidKeyStore.
 * Private keys cannot be extracted from the APK or exported from memory.
 * Supports Key Attestation certificate chains (API 24+) with graceful software-Keystore fallback.
 */
class DeviceKeyStoreManager {

    data class KeyIdentity(
        val keyId: String,
        val publicKeySpkiBase64: String,
        val attestationChainBase64: List<String>,
        val hardwareBacked: Boolean
    )

    companion object {
        private const val KEYSTORE_PROVIDER = "AndroidKeyStore"
        private const val KEY_ALIAS = "skyzz_dev_ecdsa_v1"
        private const val EC_CURVE = "secp256r1"
        private const val SIGN_ALGO = "SHA256withECDSA"
    }

    private val lock = Any()

    fun hasKeyPair(): Boolean = synchronized(lock) {
        runCatching {
            val ks = KeyStore.getInstance(KEYSTORE_PROVIDER).apply { load(null) }
            ks.containsAlias(KEY_ALIAS) && ks.getCertificate(KEY_ALIAS) != null
        }.getOrDefault(false)
    }

    fun getOrCreateKeyIdentity(): KeyIdentity = synchronized(lock) {
        ensureKeyPairInternal(attestationChallenge = null, forceRecreate = false)
    }

    fun createAttestedKeyIdentity(attestationChallenge: ByteArray?, forceRecreate: Boolean): KeyIdentity =
        synchronized(lock) {
            ensureKeyPairInternal(attestationChallenge = attestationChallenge, forceRecreate = forceRecreate)
        }

    fun signCanonical(payloadBytes: ByteArray): String = synchronized(lock) {
        ensureKeyPairInternal(attestationChallenge = null, forceRecreate = false)
        val ks = KeyStore.getInstance(KEYSTORE_PROVIDER).apply { load(null) }
        val entry = ks.getEntry(KEY_ALIAS, null) as? KeyStore.PrivateKeyEntry
        if (entry != null) {
            val firstTry = runCatching { signWithPrivateKey(entry.privateKey, payloadBytes) }.getOrNull()
            if (!firstTry.isNullOrBlank()) return@synchronized firstTry
        }
        // Recover cleanly if hardware-backed entry was invalidated by OS/TEE state
        ensureKeyPairInternal(attestationChallenge = null, forceRecreate = true)
        val reloaded = KeyStore.getInstance(KEYSTORE_PROVIDER).apply { load(null) }
        val freshEntry = reloaded.getEntry(KEY_ALIAS, null) as? KeyStore.PrivateKeyEntry
            ?: throw IllegalStateException("Kunci perangkat tidak tersedia di Keystore")
        signWithPrivateKey(freshEntry.privateKey, payloadBytes)
    }

    fun clearKeyPair(): Unit = synchronized(lock) {
        runCatching {
            val ks = KeyStore.getInstance(KEYSTORE_PROVIDER).apply { load(null) }
            if (ks.containsAlias(KEY_ALIAS)) {
                ks.deleteEntry(KEY_ALIAS)
            }
        }
    }

    private fun ensureKeyPairInternal(attestationChallenge: ByteArray?, forceRecreate: Boolean): KeyIdentity {
        val ks = KeyStore.getInstance(KEYSTORE_PROVIDER).apply { load(null) }
        if (!forceRecreate && ks.containsAlias(KEY_ALIAS)) {
            readExistingIdentity(ks)?.let { return it }
        }

        if (ks.containsAlias(KEY_ALIAS)) {
            runCatching { ks.deleteEntry(KEY_ALIAS) }
        }

        val generated = if (attestationChallenge != null && attestationChallenge.isNotEmpty()) {
            tryGenerateKeyPair(attestationChallenge) || tryGenerateKeyPair(null)
        } else {
            tryGenerateKeyPair(null)
        }
        if (!generated) {
            throw IllegalStateException("Gagal membuat pasangan kunci ECDSA di AndroidKeyStore")
        }

        val reloaded = KeyStore.getInstance(KEYSTORE_PROVIDER).apply { load(null) }
        return readExistingIdentity(reloaded)
            ?: throw IllegalStateException("Pasangan kunci baru gagal dibaca dari AndroidKeyStore")
    }

    private fun tryGenerateKeyPair(attestationChallenge: ByteArray?): Boolean {
        return runCatching {
            val kpg = KeyPairGenerator.getInstance(KeyProperties.KEY_ALGORITHM_EC, KEYSTORE_PROVIDER)
            val builder = KeyGenParameterSpec.Builder(
                KEY_ALIAS,
                KeyProperties.PURPOSE_SIGN or KeyProperties.PURPOSE_VERIFY
            )
                .setAlgorithmParameterSpec(ECGenParameterSpec(EC_CURVE))
                .setDigests(KeyProperties.DIGEST_SHA256)

            if (attestationChallenge != null && attestationChallenge.isNotEmpty()) {
                builder.setAttestationChallenge(attestationChallenge)
            }
            kpg.initialize(builder.build())
            kpg.generateKeyPair()
            true
        }.getOrDefault(false)
    }

    private fun readExistingIdentity(ks: KeyStore): KeyIdentity? {
        val entry = runCatching {
            ks.getEntry(KEY_ALIAS, null) as? KeyStore.PrivateKeyEntry
        }.getOrNull() ?: return null

        val cert = entry.certificate ?: return null
        val spkiEncoded = cert.publicKey?.encoded ?: return null
        val keyId = CanonicalPayloadBuilder.sha256Hex(spkiEncoded).take(32)
        val spkiB64 = Base64.encodeToString(spkiEncoded, Base64.NO_WRAP)

        val chainB64 = runCatching {
            (ks.getCertificateChain(KEY_ALIAS) ?: arrayOf(cert))
                .take(6)
                .map { c -> Base64.encodeToString(c.encoded, Base64.NO_WRAP) }
        }.getOrElse { listOf(Base64.encodeToString(cert.encoded, Base64.NO_WRAP)) }

        val hwBacked = isHardwareBacked(entry.privateKey)
        return KeyIdentity(
            keyId = keyId,
            publicKeySpkiBase64 = spkiB64,
            attestationChainBase64 = chainB64,
            hardwareBacked = hwBacked
        )
    }

    private fun isHardwareBacked(privateKey: PrivateKey): Boolean {
        return runCatching {
            val kf = KeyFactory.getInstance(privateKey.algorithm, KEYSTORE_PROVIDER)
            val info = kf.getKeySpec(privateKey, KeyInfo::class.java)
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
                info.securityLevel == KeyProperties.SECURITY_LEVEL_TRUSTED_ENVIRONMENT ||
                    info.securityLevel == KeyProperties.SECURITY_LEVEL_STRONGBOX
            } else {
                KeyInfo::class.java.getMethod("isInsideSecurityHardware").invoke(info) as? Boolean ?: false
            }
        }.getOrDefault(false)
    }

    private fun signWithPrivateKey(privateKey: PrivateKey, payloadBytes: ByteArray): String {
        val sig = Signature.getInstance(SIGN_ALGO)
        sig.initSign(privateKey)
        sig.update(payloadBytes)
        return Base64.encodeToString(sig.sign(), Base64.NO_WRAP)
    }
}

package com.example.security

import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import com.google.android.play.core.integrity.IntegrityManagerFactory
import com.google.android.play.core.integrity.IntegrityTokenRequest
import com.google.android.play.core.integrity.StandardIntegrityManager
import java.security.MessageDigest
import java.util.UUID
import java.util.concurrent.atomic.AtomicReference
import kotlin.coroutines.resume
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withTimeoutOrNull

data class PlayModuleStatus(
    val playStoreInstalled: Boolean,
    val playServicesInstalled: Boolean,
    val installerPackage: String,
    val installedFromPlayStore: Boolean,
    val integrityToken: String,
    val integrityChallenge: String,
    val integrityRequestHash: String,
    val integrityError: String,
    val isUnavailable: Boolean = false
)

/**
 * Google Play Integrity & Play Store Origin Module (com.google.android.play:integrity).
 * Binds Standard/Classic Integrity tokens to a server-issued challenge + requestHash,
 * explicitly tracking unavailable vs valid verdicts (never marking unavailable as trusted).
 */
object PlayIntegrityModule {

    private const val PLAY_STORE_PKG = "com.android.vending"
    private const val PLAY_SERVICES_PKG = "com.google.android.gms"

    private val cachedToken = AtomicReference("")
    private val cachedChallenge = AtomicReference("")
    private val cachedRequestHash = AtomicReference("")
    private val cachedError = AtomicReference("")
    private val cachedInstaller = AtomicReference("")

    fun getLastToken(): String = cachedToken.get()
    fun getLastChallenge(): String = cachedChallenge.get()
    fun getLastRequestHash(): String = cachedRequestHash.get()
    fun getLastError(): String = cachedError.get()

    internal fun computeRequestHash(
        method: String,
        path: String,
        deviceUuid: String,
        challenge: String
    ): String {
        val cleanPath = path.substringBefore('?').let { if (it.startsWith("/")) it else "/$it" }
        val payload = "${method.uppercase()}|$cleanPath|$deviceUuid|$challenge"
        val digest = MessageDigest.getInstance("SHA-256").digest(payload.toByteArray(Charsets.UTF_8))
        return digest.joinToString("") { "%02x".format(it) }
    }

    fun getInstallerPackage(context: Context): String {
        cachedInstaller.get().takeIf { it.isNotBlank() }?.let { return it }
        val installer = runCatching {
            val pm = context.packageManager
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                pm.getInstallSourceInfo(context.packageName).installingPackageName.orEmpty()
            } else {
                @Suppress("DEPRECATION")
                pm.getInstallerPackageName(context.packageName).orEmpty()
            }
        }.getOrDefault("")
        cachedInstaller.set(installer)
        return installer
    }

    fun inspectStatic(context: Context): PlayModuleStatus {
        val pm = context.packageManager
        val playStoreOk = isPackagePresent(pm, PLAY_STORE_PKG)
        val gmsOk = isPackagePresent(pm, PLAY_SERVICES_PKG)
        val installer = getInstallerPackage(context)
        return PlayModuleStatus(
            playStoreInstalled = playStoreOk,
            playServicesInstalled = gmsOk,
            installerPackage = installer,
            installedFromPlayStore = installer == PLAY_STORE_PKG,
            integrityToken = cachedToken.get(),
            integrityChallenge = cachedChallenge.get(),
            integrityRequestHash = cachedRequestHash.get(),
            integrityError = cachedError.get(),
            isUnavailable = !playStoreOk || !gmsOk
        )
    }

    suspend fun requestIntegrityToken(
        context: Context,
        cloudProjectNumber: Long = 0L,
        challenge: String = "",
        method: String = "GET",
        path: String = "/app/config",
        deviceUuid: String = ""
    ): PlayModuleStatus {
        val base = inspectStatic(context)
        if (!base.playServicesInstalled || !base.playStoreInstalled) {
            val err = "Google Play Services / Play Store tidak tersedia"
            cachedError.set(err)
            return base.copy(integrityError = err, isUnavailable = true)
        }

        val effectiveChallenge = challenge.ifBlank { UUID.randomUUID().toString().replace("-", "") }
        val reqHash = computeRequestHash(method, path, deviceUuid, effectiveChallenge)

        val tokenPair = withTimeoutOrNull(4500L) {
            if (cloudProjectNumber > 0L) {
                requestStandardIntegrityToken(context, cloudProjectNumber, reqHash)
            } else {
                requestClassicIntegrityToken(context, effectiveChallenge)
            }
        } ?: ("" to "PLAY_INTEGRITY_TIMEOUT")

        if (tokenPair.first.isNotBlank()) {
            cachedToken.set(tokenPair.first)
            cachedChallenge.set(effectiveChallenge)
            cachedRequestHash.set(reqHash)
            cachedError.set("")
        } else {
            cachedError.set(tokenPair.second)
        }

        return base.copy(
            integrityToken = tokenPair.first,
            integrityChallenge = if (tokenPair.first.isNotBlank()) effectiveChallenge else "",
            integrityRequestHash = if (tokenPair.first.isNotBlank()) reqHash else "",
            integrityError = tokenPair.second,
            isUnavailable = tokenPair.first.isBlank()
        )
    }

    private suspend fun requestStandardIntegrityToken(
        context: Context,
        cloudProjectNumber: Long,
        requestHash: String
    ): Pair<String, String> = suspendCancellableCoroutine { cont ->
        runCatching {
            val manager = IntegrityManagerFactory.createStandard(context)
            val prepareReq = StandardIntegrityManager.PrepareIntegrityTokenRequest.builder()
                .setCloudProjectNumber(cloudProjectNumber)
                .build()
            manager.prepareIntegrityToken(prepareReq)
                .addOnSuccessListener { tokenProvider ->
                    val req = StandardIntegrityManager.StandardIntegrityTokenRequest.builder()
                        .setRequestHash(requestHash)
                        .build()
                    tokenProvider.request(req)
                        .addOnSuccessListener { resp ->
                            if (cont.isActive) cont.resume(resp.token() to "")
                        }
                        .addOnFailureListener { ex ->
                            if (cont.isActive) cont.resume("" to (ex.message ?: "STANDARD_INTEGRITY_ERROR"))
                        }
                }
                .addOnFailureListener { ex ->
                    if (cont.isActive) cont.resume("" to (ex.message ?: "PREPARE_INTEGRITY_ERROR"))
                }
        }.onFailure { ex ->
            if (cont.isActive) cont.resume("" to (ex.message ?: "INTEGRITY_UNAVAILABLE"))
        }
    }

    private suspend fun requestClassicIntegrityToken(
        context: Context,
        nonceSource: String
    ): Pair<String, String> =
        suspendCancellableCoroutine { cont ->
            runCatching {
                val manager = IntegrityManagerFactory.create(context)
                val paddedNonce = if (nonceSource.length >= 16) nonceSource else "${nonceSource}-${UUID.randomUUID()}"
                val req = IntegrityTokenRequest.builder()
                    .setNonce(paddedNonce)
                    .build()
                manager.requestIntegrityToken(req)
                    .addOnSuccessListener { resp ->
                        if (cont.isActive) cont.resume(resp.token() to "")
                    }
                    .addOnFailureListener { ex ->
                        if (cont.isActive) cont.resume("" to (ex.message ?: "CLASSIC_INTEGRITY_ERROR"))
                    }
            }.onFailure { ex ->
                if (cont.isActive) cont.resume("" to (ex.message ?: "INTEGRITY_UNAVAILABLE"))
            }
        }

    private fun isPackagePresent(pm: PackageManager, pkg: String): Boolean {
        return runCatching {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                pm.getPackageInfo(pkg, PackageManager.PackageInfoFlags.of(0))
            } else {
                @Suppress("DEPRECATION")
                pm.getPackageInfo(pkg, 0)
            }
            true
        }.getOrDefault(false)
    }
}

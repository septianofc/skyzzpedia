package com.example.security

import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import com.google.android.play.core.integrity.IntegrityManagerFactory
import com.google.android.play.core.integrity.IntegrityTokenRequest
import com.google.android.play.core.integrity.StandardIntegrityManager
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
    val integrityError: String
)

/**
 * Google Play Integrity & Play Store Origin Module (com.google.android.play:integrity).
 * Collects Play Store install attribution and Play Integrity API tokens when available.
 */
object PlayIntegrityModule {

    private const val PLAY_STORE_PKG = "com.android.vending"
    private const val PLAY_SERVICES_PKG = "com.google.android.gms"

    private val cachedToken = AtomicReference("")
    private val cachedInstaller = AtomicReference("")

    fun getLastToken(): String = cachedToken.get()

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
            integrityError = ""
        )
    }

    suspend fun requestIntegrityToken(
        context: Context,
        cloudProjectNumber: Long = 0L,
        requestHash: String = ""
    ): PlayModuleStatus {
        val base = inspectStatic(context)
        if (!base.playServicesInstalled || !base.playStoreInstalled) {
            return base.copy(integrityError = "Google Play Services / Play Store tidak tersedia di perangkat")
        }

        val tokenPair = withTimeoutOrNull(4500L) {
            if (cloudProjectNumber > 0L) {
                requestStandardIntegrityToken(context, cloudProjectNumber, requestHash)
            } else {
                requestClassicIntegrityToken(context)
            }
        } ?: ("" to "PLAY_INTEGRITY_TIMEOUT")

        if (tokenPair.first.isNotBlank()) {
            cachedToken.set(tokenPair.first)
        }
        return base.copy(
            integrityToken = tokenPair.first,
            integrityError = tokenPair.second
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
                        .setRequestHash(requestHash.ifBlank { UUID.randomUUID().toString() })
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

    private suspend fun requestClassicIntegrityToken(context: Context): Pair<String, String> =
        suspendCancellableCoroutine { cont ->
            runCatching {
                val manager = IntegrityManagerFactory.create(context)
                val nonce = UUID.randomUUID().toString() + "-" + System.currentTimeMillis()
                val req = IntegrityTokenRequest.builder()
                    .setNonce(nonce)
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

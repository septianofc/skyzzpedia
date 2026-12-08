package com.example.security

import android.content.Context
import android.content.pm.ApplicationInfo
import android.content.pm.PackageManager
import android.os.Build
import android.os.Debug
import java.io.File
import java.security.MessageDigest

data class TamperCheckResult(
    val isHookedOrModded: Boolean,
    val isDebuggerAttached: Boolean,
    val isDebuggableBuild: Boolean,
    val isEmulator: Boolean,
    val signatureSha256: String,
    val reasons: List<String>
)

/**
 * Detects system/device modification, hooking frameworks (Xposed, LSPosed, Frida, Substrate),
 * app modding / repackaging tools, attached debuggers, and emulators.
 */
object TamperAndModDetector {

    private val hookingAndModPackages = listOf(
        "de.robv.android.xposed.installer",
        "org.meowcat.edxposed.manager",
        "org.lsposed.manager",
        "com.saurik.substrate",
        "com.chelpus.lackypatch",
        "com.dimonvideo.luckypatcher",
        "com.android.vending.billing.InAppBillingService.COIN",
        "com.android.vending.billing.InAppBillingService.LACK",
        "com.ramdroid.appquarantine",
        "top.niunaijun.blackboxa64",
        "io.va.exposed",
        "com.lbe.parallel.intl"
    )

    private val hookLibraryKeywords = listOf(
        "frida",
        "xposedbridge",
        "libxposed",
        "lsposed",
        "edxposed",
        "substrate",
        "libhook"
    )

    fun inspect(context: Context): TamperCheckResult {
        val reasons = mutableListOf<String>()
        val pm = context.packageManager

        val hookedPkg = hookingAndModPackages.firstOrNull { isPackageInstalled(pm, it) }
        val mapHook = hasHookingLibraryInMemory()
        val stackHook = hasXposedOrFridaInStackTrace()
        val isModded = hookedPkg != null || mapHook || stackHook

        if (hookedPkg != null) {
            reasons.add("Aplikasi modifikasi / framework hooking terpasang ($hookedPkg)")
        }
        if (mapHook || stackHook) {
            reasons.add("Modul injeksi memori / Xposed / Frida terdeteksi aktif")
        }

        val debuggerAttached = Debug.isDebuggerConnected() || Debug.waitingForDebugger()
        if (debuggerAttached) {
            reasons.add("Debugger aktif terhubung ke proses aplikasi")
        }

        val debuggableFlag = (context.applicationInfo.flags and ApplicationInfo.FLAG_DEBUGGABLE) != 0
        val emulator = isLikelyEmulator()
        if (emulator) {
            reasons.add("Lingkungan emulator / mesin virtual terdeteksi")
        }

        val sha256 = getApkSigningSha256(context)
        if (sha256.isBlank()) {
            reasons.add("Tanda tangan sertifikat APK tidak dapat diverifikasi")
        }

        return TamperCheckResult(
            isHookedOrModded = isModded,
            isDebuggerAttached = debuggerAttached,
            isDebuggableBuild = debuggableFlag,
            isEmulator = emulator,
            signatureSha256 = sha256,
            reasons = reasons.distinct()
        )
    }

    private fun hasHookingLibraryInMemory(): Boolean {
        return runCatching {
            val maps = File("/proc/self/maps")
            if (!maps.canRead()) return@runCatching false
            maps.useLines { lines ->
                lines.any { line ->
                    val low = line.lowercase()
                    hookLibraryKeywords.any { kw -> low.contains(kw) }
                }
            }
        }.getOrDefault(false)
    }

    private fun hasXposedOrFridaInStackTrace(): Boolean {
        return runCatching {
            val st = Throwable().stackTrace
            st.any { frame ->
                val cls = frame.className.lowercase()
                cls.contains("xposed") || cls.contains("lsposed") || cls.contains("substrate") || cls.contains("frida")
            }
        }.getOrDefault(false)
    }

    private fun isPackageInstalled(pm: PackageManager, pkg: String): Boolean {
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

    private fun isLikelyEmulator(): Boolean {
        val fp = Build.FINGERPRINT.lowercase()
        val model = Build.MODEL.lowercase()
        val prod = Build.PRODUCT.lowercase()
        val hw = Build.HARDWARE.lowercase()
        val brand = Build.BRAND.lowercase()
        val dev = Build.DEVICE.lowercase()
        return fp.startsWith("generic") ||
            fp.contains("unknown") ||
            model.contains("google_sdk") ||
            model.contains("emulator") ||
            model.contains("android sdk built for x86") ||
            hw.contains("goldfish") ||
            hw.contains("ranchu") ||
            prod.contains("sdk_gphone") ||
            prod.contains("vbox86p") ||
            (brand.startsWith("generic") && dev.startsWith("generic"))
    }

    @Suppress("DEPRECATION")
    fun getApkSigningSha256(context: Context): String {
        return runCatching {
            val pm = context.packageManager
            val sigBytes: ByteArray? = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                val pi = pm.getPackageInfo(context.packageName, PackageManager.PackageInfoFlags.of(PackageManager.GET_SIGNING_CERTIFICATES.toLong()))
                val info = pi.signingInfo
                val sigs = if (info?.hasMultipleSigners() == true) {
                    info.apkContentsSigners
                } else {
                    info?.signingCertificateHistory
                }
                sigs?.firstOrNull()?.toByteArray()
            } else {
                val pi = pm.getPackageInfo(context.packageName, PackageManager.GET_SIGNATURES)
                pi.signatures?.firstOrNull()?.toByteArray()
            }
            if (sigBytes == null) "" else {
                MessageDigest.getInstance("SHA-256")
                    .digest(sigBytes)
                    .joinToString(":") { "%02X".format(it) }
            }
        }.getOrDefault("")
    }
}

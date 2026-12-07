package com.example.core

import android.content.Context
import android.content.pm.ApplicationInfo
import android.content.pm.PackageManager
import android.os.Build
import android.os.Debug
import java.io.File
import java.security.MessageDigest

data class SecurityAuditReport(
    val flags: List<String>,
    val signatureSha256: String,
    val deviceModel: String,
    val osVersion: String
) {
    val flagsHeader: String get() = flags.joinToString(",")
}

/**
 * Multi-Layer Client Security Auditor for Skyzz Pedia.
 * Evaluates genuine threat signals (root artifacts, attached debugger, emulator indicators, APK SHA-256).
 * Explicitly NEVER flags Developer Options / USB Debugging alone as malicious.
 */
object SecurityAuditor {

    fun collect(context: Context): SecurityAuditReport {
        val flags = mutableListOf<String>()
        if (hasRootIndicators()) flags.add("rooted")
        if (Debug.isDebuggerConnected() || Debug.waitingForDebugger()) flags.add("debugger")
        if ((context.applicationInfo.flags and ApplicationInfo.FLAG_DEBUGGABLE) != 0) flags.add("debug_build")
        if (isLikelyEmulator()) flags.add("emulator")

        val sha256 = getApkSigningSha256(context)
        val model = "${Build.MANUFACTURER} ${Build.MODEL}".trim().take(90)
        val osVer = "Android ${Build.VERSION.RELEASE} (API ${Build.VERSION.SDK_INT})"

        return SecurityAuditReport(
            flags = sanitizeFlags(flags),
            signatureSha256 = sha256,
            deviceModel = model,
            osVersion = osVer
        )
    }

    fun sanitizeFlags(raw: List<String>): List<String> {
        val allowed = setOf("rooted", "debugger", "debug_build", "emulator", "tamper")
        return raw.map { it.trim().lowercase() }.filter { it in allowed }.distinct()
    }

    private fun hasRootIndicators(): Boolean {
        val tags = Build.TAGS
        if (tags != null && tags.contains("test-keys")) return true
        val suPaths = listOf(
            "/system/app/Superuser.apk",
            "/sbin/su",
            "/system/bin/su",
            "/system/xbin/su",
            "/data/local/xbin/su",
            "/data/local/bin/su",
            "/system/sd/xbin/su",
            "/su/bin/su",
            "/magisk/.core"
        )
        return suPaths.any { path -> runCatching { File(path).exists() }.getOrDefault(false) }
    }

    private fun isLikelyEmulator(): Boolean {
        val fp = Build.FINGERPRINT.lowercase()
        val model = Build.MODEL.lowercase()
        val prod = Build.PRODUCT.lowercase()
        val hw = Build.HARDWARE.lowercase()
        return fp.startsWith("generic") ||
            fp.contains("unknown") ||
            model.contains("google_sdk") ||
            model.contains("emulator") ||
            model.contains("android sdk built for x86") ||
            hw.contains("goldfish") ||
            hw.contains("ranchu") ||
            prod.contains("sdk_gphone") ||
            prod.contains("vbox86p")
    }

    @Suppress("DEPRECATION")
    fun getApkSigningSha256(context: Context): String {
        return runCatching {
            val pm = context.packageManager
            val sigBytes: ByteArray? = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                val pi = pm.getPackageInfo(context.packageName, PackageManager.GET_SIGNING_CERTIFICATES)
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

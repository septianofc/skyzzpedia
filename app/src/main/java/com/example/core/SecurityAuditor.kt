package com.example.core

import android.content.Context
import android.os.Build
import com.example.BuildConfig
import com.example.security.DeveloperModeDetector
import com.example.security.PlayIntegrityModule
import com.example.security.RootDetector
import com.example.security.TamperAndModDetector

data class SecurityViolation(
    val code: String,
    val title: String,
    val detail: String,
    val fatal: Boolean = true
)

data class SecurityAuditReport(
    val flags: List<String>,
    val violations: List<SecurityViolation>,
    val signatureSha256: String,
    val zipSignatureSha256: String,
    val apkSourcePath: String,
    val tracerPid: Int,
    val installerPackage: String,
    val playIntegrityToken: String,
    val playIntegrityChallenge: String,
    val playIntegrityRequestHash: String,
    val deviceModel: String,
    val osVersion: String
) {
    val flagsHeader: String get() = flags.joinToString(",")
    val hasFatalViolation: Boolean get() = violations.any { it.fatal }
}

/**
 * Orchestrates RootDetector, DeveloperModeDetector, TamperAndModDetector, and PlayIntegrityModule
 * to protect Skyzz Pedia against HMA-OSS, identity spoofing, cloning, hooking/Frida/Xposed,
 * Developer Options/ADB, Root/Magisk/Zygisk, VPN/Proxy, MITM User CAs, and APK Tampering.
 */
object SecurityAuditor {

    private val allowedFlags = setOf(
        "root",
        "rooted",
        "dev_mode",
        "adb_enabled",
        "debugger",
        "debug_build",
        "hooking_mod",
        "tamper",
        "vpn",
        "proxy",
        "mitm_cert",
        "sniffer",
        "emulator",
        "non_play_store",
        "play_integrity_fail",
        "cloned_app",
        "identity_mismatch",
        "signature_spoofed"
    )

    private val collectLock = Any()

    @Volatile
    private var cachedReport: SecurityAuditReport? = null

    @Volatile
    private var cachedAtMs: Long = 0L

    fun collectCached(context: Context, maxAgeMs: Long = 15_000L): SecurityAuditReport {
        val now = System.currentTimeMillis()
        val snap = cachedReport
        if (snap != null && (now - cachedAtMs) <= maxAgeMs) {
            return snap
        }
        return synchronized(collectLock) {
            val afterWait = cachedReport
            if (afterWait != null && (System.currentTimeMillis() - cachedAtMs) <= maxAgeMs) {
                afterWait
            } else {
                collect(context)
            }
        }
    }

    fun collect(context: Context): SecurityAuditReport {
        return try {
            collectInternal(context)
        } catch (_: Throwable) {
            val fallback = SecurityAuditReport(
                flags = emptyList(),
                violations = emptyList(),
                signatureSha256 = "",
                zipSignatureSha256 = "",
                apkSourcePath = "",
                tracerPid = 0,
                installerPackage = "",
                playIntegrityToken = "",
                playIntegrityChallenge = "",
                playIntegrityRequestHash = "",
                deviceModel = "${Build.MANUFACTURER} ${Build.MODEL}".trim().take(90),
                osVersion = "Android ${Build.VERSION.RELEASE} (API ${Build.VERSION.SDK_INT})"
            )
            cachedReport ?: fallback
        }
    }

    private fun collectInternal(context: Context): SecurityAuditReport {
        val flags = mutableListOf<String>()
        val violations = mutableListOf<SecurityViolation>()

        val rootRes = RootDetector.inspect(context)
        if (rootRes.isRooted) {
            flags.add("root")
            violations.add(
                SecurityViolation(
                    code = "ROOT_DETECTED",
                    title = "Perangkat Root / Magisk Terdeteksi",
                    detail = rootRes.reasons.joinToString("; "),
                    fatal = true
                )
            )
        }

        val devRes = DeveloperModeDetector.inspect(context)
        if (devRes.developerOptionsEnabled) {
            flags.add("dev_mode")
        }
        if (devRes.adbEnabled || devRes.wirelessAdbEnabled) {
            flags.add("adb_enabled")
        }
        if (devRes.isViolation) {
            violations.add(
                SecurityViolation(
                    code = "DEVELOPER_MODE_ACTIVE",
                    title = "Mode Pengembangan / USB Debugging Aktif",
                    detail = devRes.reasons.joinToString("; ") + ". Nonaktifkan Opsi Pengembang di Pengaturan HP Anda.",
                    fatal = true
                )
            )
        }

        val modRes = TamperAndModDetector.inspect(context)
        if (modRes.isVpnActive) {
            flags.add("vpn")
            violations.add(
                SecurityViolation(
                    code = "VPN_DETECTED",
                    title = "Koneksi VPN / Tunnel Dilarang",
                    detail = "Matikan VPN atau aplikasi tunnel sebelum menjalankan aplikasi dan mengirim permintaan ke server.",
                    fatal = true
                )
            )
        }

        if (modRes.isProxyActive) {
            flags.add("proxy")
            violations.add(
                SecurityViolation(
                    code = "PROXY_DETECTED",
                    title = "Proxy Jaringan Terdeteksi",
                    detail = "Hapus konfigurasi Proxy HTTP/SOCKS pada Wi-Fi atau jaringan perangkat Anda.",
                    fatal = true
                )
            )
        }

        if (modRes.hasUserCaCert) {
            flags.add("mitm_cert")
            violations.add(
                SecurityViolation(
                    code = "MITM_CERTIFICATE_DETECTED",
                    title = "Sertifikat CA Pengguna / MITM Terdeteksi",
                    detail = "Hapus sertifikat CA pihak ketiga (HttpCanary / Reqable / mitmproxy) dari Penyimpanan Kredensial perangkat Anda.",
                    fatal = true
                )
            )
        }

        if (!modRes.snifferPackage.isNullOrBlank()) {
            flags.add("sniffer")
            violations.add(
                SecurityViolation(
                    code = "SNIFFER_APP_DETECTED",
                    title = "Aplikasi Penyadap Jaringan Terdeteksi",
                    detail = "Hapus aplikasi capture / sniffer (${modRes.snifferPackage}) untuk mengakses Skyzz Pedia.",
                    fatal = true
                )
            )
        }

        if (modRes.isHookedOrModded) {
            flags.add("hooking_mod")
            flags.add("tamper")
            violations.add(
                SecurityViolation(
                    code = "DEVICE_OR_APK_MODIFIED",
                    title = "Modifikasi Sistem / Hooking Terdeteksi",
                    detail = modRes.reasons.firstOrNull { it.contains("modifikasi", true) || it.contains("injeksi", true) }
                        ?: "Modul modifikasi (Xposed / LSPosed / Frida) tidak diizinkan.",
                    fatal = true
                )
            )
        }

        if (modRes.isClonedOrVirtual) {
            flags.add("cloned_app")
            violations.add(
                SecurityViolation(
                    code = "CLONED_OR_VIRTUAL_APP",
                    title = "Aplikasi Cloning / Container Virtual Ditolak",
                    detail = "Jalankan Skyzz Pedia langsung pada sistem utama perangkat tanpa ruang ganda atau sandbox.",
                    fatal = true
                )
            )
        }

        if (modRes.isIdentityMismatch) {
            flags.add("identity_mismatch")
            flags.add("signature_spoofed")
            violations.add(
                SecurityViolation(
                    code = "APP_IDENTITY_SPOOFED",
                    title = "Manipulasi Identitas / Sertifikat APK Terdeteksi",
                    detail = "Identitas package atau tanda tangan ZIP APK tidak cocok dengan instalasi resmi.",
                    fatal = true
                )
            )
        }

        if (modRes.isDebuggerAttached) {
            flags.add("debugger")
            violations.add(
                SecurityViolation(
                    code = "DEBUGGER_ATTACHED",
                    title = "Debugger Aktif Terdeteksi",
                    detail = if (modRes.tracerPid > 0) {
                        "Proses ptrace/debugging terdeteksi (TracerPid=${modRes.tracerPid})."
                    } else {
                        "Proses debugging terhubung ke aplikasi."
                    },
                    fatal = true
                )
            )
        }

        if (modRes.isDebuggableBuild && !BuildConfig.DEBUG) {
            flags.add("tamper")
            violations.add(
                SecurityViolation(
                    code = "TAMPERED_DEBUG_APK",
                    title = "APK Dimodifikasi (Debuggable)",
                    detail = "Build produksi tidak valid atau telah dimodifikasi.",
                    fatal = true
                )
            )
        }

        if (modRes.signatureSha256.isBlank() || modRes.zipSignatureSha256.isBlank()) {
            flags.add("tamper")
            violations.add(
                SecurityViolation(
                    code = "INVALID_SIGNATURE",
                    title = "Sertifikat APK Tidak Valid",
                    detail = "Tanda tangan aplikasi rusak, dimodifikasi, atau tidak terbaca.",
                    fatal = true
                )
            )
        }

        if (modRes.isEmulator) {
            flags.add("emulator")
        }

        val playStatic = PlayIntegrityModule.inspectStatic(context)
        if (!playStatic.installedFromPlayStore && playStatic.installerPackage.isNotBlank()) {
            flags.add("non_play_store")
        }
        if (!playStatic.playServicesInstalled || !playStatic.playStoreInstalled) {
            flags.add("play_integrity_fail")
        }

        val model = "${Build.MANUFACTURER} ${Build.MODEL}".trim().take(90)
        val osVer = "Android ${Build.VERSION.RELEASE} (API ${Build.VERSION.SDK_INT})"

        val report = SecurityAuditReport(
            flags = sanitizeFlags(flags),
            violations = violations,
            signatureSha256 = modRes.signatureSha256,
            zipSignatureSha256 = modRes.zipSignatureSha256,
            apkSourcePath = modRes.apkSourcePath,
            tracerPid = modRes.tracerPid,
            installerPackage = playStatic.installerPackage,
            playIntegrityToken = playStatic.integrityToken,
            playIntegrityChallenge = playStatic.integrityChallenge,
            playIntegrityRequestHash = playStatic.integrityRequestHash,
            deviceModel = model,
            osVersion = osVer
        )
        synchronized(collectLock) {
            cachedReport = report
            cachedAtMs = System.currentTimeMillis()
        }
        return report
    }

    fun sanitizeFlags(raw: List<String>): List<String> {
        return raw.map { it.trim().lowercase() }.filter { it in allowedFlags }.distinct()
    }

    fun getApkSigningSha256(context: Context): String = TamperAndModDetector.getApkSigningSha256(context)
}

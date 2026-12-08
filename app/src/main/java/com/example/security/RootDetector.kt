package com.example.security

import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import java.io.File

data class RootCheckResult(
    val isRooted: Boolean,
    val reasons: List<String>
)

/**
 * Multi-signal Root, Magisk, KernelSU, and APatch detector.
 */
object RootDetector {

    private val suBinaryPaths = listOf(
        "/system/app/Superuser.apk",
        "/sbin/su",
        "/system/bin/su",
        "/system/xbin/su",
        "/data/local/xbin/su",
        "/data/local/bin/su",
        "/system/sd/xbin/su",
        "/system/bin/failsafe/su",
        "/su/bin/su",
        "/su/bin",
        "/magisk/.core",
        "/data/adb/magisk",
        "/data/adb/ksu",
        "/data/adb/ap",
        "/debug_ramdisk/su",
        "/sbin/.magisk"
    )

    private val rootManagementPackages = listOf(
        "com.topjohnwu.magisk",
        "io.github.vvb2060.magisk",
        "io.github.huskydg.magisk",
        "me.weishu.kernelsu",
        "me.bmax.apatch",
        "eu.chainfire.supersu",
        "com.noshufou.android.su",
        "com.koushikdutta.superuser",
        "com.thirdparty.superuser",
        "com.yellowes.su",
        "com.kingroot.kinguser",
        "com.kingo.root",
        "com.smedialink.oneclickroot"
    )

    fun inspect(context: Context): RootCheckResult {
        val reasons = mutableListOf<String>()

        val tags = Build.TAGS
        if (!tags.isNullOrBlank() && tags.contains("test-keys", ignoreCase = true)) {
            reasons.add("Build sistem menggunakan test-keys (ROM tidak resmi)")
        }

        if (suBinaryPaths.any { path -> runCatching { File(path).exists() }.getOrDefault(false) }) {
            reasons.add("Biner root / Magisk / KernelSU terdeteksi di sistem")
        }

        if (checkSystemPropFlag("ro.debuggable", "1") || checkSystemPropFlag("ro.secure", "0")) {
            reasons.add("Properti kernel perangkat dalam mode root tidak aman")
        }

        if (hasRootMountIndicators()) {
            reasons.add("Mount overlay Magisk / root terdeteksi")
        }

        val pm = context.packageManager
        val installedRootApp = rootManagementPackages.firstOrNull { pkg -> isPackagePresent(pm, pkg) }
        if (installedRootApp != null) {
            reasons.add("Aplikasi manajemen root terpasang ($installedRootApp)")
        }

        return RootCheckResult(
            isRooted = reasons.isNotEmpty(),
            reasons = reasons.distinct()
        )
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

    private fun checkSystemPropFlag(prop: String, expected: String): Boolean {
        return runCatching {
            val process = Runtime.getRuntime().exec(arrayOf("getprop", prop))
            val out = process.inputStream.bufferedReader().use { it.readText().trim() }
            process.destroy()
            out == expected
        }.getOrDefault(false)
    }

    private fun hasRootMountIndicators(): Boolean {
        return runCatching {
            val mounts = File("/proc/self/mounts")
            if (!mounts.canRead()) return@runCatching false
            val txt = mounts.readText().lowercase()
            txt.contains("magisk") || txt.contains("/data/adb/") || txt.contains("kernelsu")
        }.getOrDefault(false)
    }
}

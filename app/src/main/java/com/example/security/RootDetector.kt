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
 * Multi-signal Root, Magisk, Zygisk, Shamiko, KernelSU, and APatch detector.
 */
object RootDetector {

    private val suBinaryPaths = listOf(
        "/system/app/Superuser.apk",
        "/sbin/su",
        "/sbin/magisk",
        "/system/bin/su",
        "/system/bin/magisk",
        "/system/bin/.ext/.su",
        "/system/xbin/su",
        "/system/xbin/mu",
        "/system/usr/we-need-root/su-backup",
        "/data/local/xbin/su",
        "/data/local/bin/su",
        "/data/local/su",
        "/system/sd/xbin/su",
        "/system/bin/failsafe/su",
        "/vendor/bin/su",
        "/product/bin/su",
        "/odm/bin/su",
        "/su/bin/su",
        "/su/bin",
        "/magisk/.core",
        "/data/adb/magisk",
        "/data/adb/ksu",
        "/data/adb/ap",
        "/data/adb/modules",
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
        "com.smedialink.oneclickroot",
        "com.tsng.hidemyapplist",
        "org.lsposed.manager",
        "com.devadvance.rootcloak",
        "com.devadvance.rootcloak2",
        "com.formyhm.hideroot",
        "com.amphoras.hidemyroot",
        "com.byxiaorun.detector"
    )

    private val rootBinaryNames = listOf("su", "magisk", "magiskhide", "ksud", "apd")

    private const val PKG_CACHE_TTL_MS = 20_000L

    @Volatile
    private var cachedRootPkgScanAtMs: Long = 0L

    @Volatile
    private var cachedRootPkgName: String? = null

    fun inspect(context: Context): RootCheckResult {
        val reasons = mutableListOf<String>()

        val tags = Build.TAGS
        if (!tags.isNullOrBlank() && tags.contains("test-keys", ignoreCase = true)) {
            reasons.add("Build sistem menggunakan test-keys (ROM tidak resmi)")
        }

        if (suBinaryPaths.any { path -> runCatching { File(path).exists() }.getOrDefault(false) } || hasRootBinaryInPath()) {
            reasons.add("Biner root / Magisk / KernelSU terdeteksi di sistem")
        }

        if (checkSystemPropFlag("ro.debuggable", "1") || checkSystemPropFlag("ro.secure", "0")) {
            reasons.add("Properti kernel perangkat dalam mode root tidak aman")
        }

        if (hasRootMountIndicators() || hasZygiskOrRootInMaps()) {
            reasons.add("Mount overlay Magisk / Zygisk / root terdeteksi")
        }

        if (isSelinuxPermissive()) {
            reasons.add("Status SELinux perangkat dalam mode Permissive")
        }

        val installedRootApp = findInstalledRootPackage(context.packageManager)
        if (installedRootApp != null) {
            reasons.add("Aplikasi manajemen atau penyembunyi root terpasang ($installedRootApp)")
        }

        return RootCheckResult(
            isRooted = reasons.isNotEmpty(),
            reasons = reasons.distinct()
        )
    }

    private fun findInstalledRootPackage(pm: PackageManager): String? {
        val now = System.currentTimeMillis()
        if (cachedRootPkgScanAtMs > 0L && (now - cachedRootPkgScanAtMs) < PKG_CACHE_TTL_MS) {
            return cachedRootPkgName
        }
        val found = rootManagementPackages.firstOrNull { pkg -> isPackagePresent(pm, pkg) }
        cachedRootPkgName = found
        cachedRootPkgScanAtMs = now
        return found
    }

    private fun hasRootBinaryInPath(): Boolean {
        val pathEnv = System.getenv("PATH") ?: return false
        val dirs = pathEnv.split(':').filter { it.isNotBlank() }
        for (dir in dirs) {
            for (bin in rootBinaryNames) {
                if (runCatching { File(dir, bin).exists() }.getOrDefault(false)) {
                    return true
                }
            }
        }
        return false
    }

    private fun isSelinuxPermissive(): Boolean {
        return runCatching {
            val file = File("/sys/fs/selinux/enforce")
            if (file.canRead()) {
                val valStr = file.bufferedReader().use { it.readLine()?.trim().orEmpty() }
                return@runCatching valStr == "0"
            }
            false
        }.getOrDefault(false)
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
            val sysProps = Class.forName("android.os.SystemProperties")
            val getMethod = sysProps.getMethod("get", String::class.java, String::class.java)
            val value = (getMethod.invoke(null, prop, "") as? String)?.trim().orEmpty()
            value == expected
        }.getOrDefault(false)
    }

    private fun hasRootMountIndicators(): Boolean {
        val keywords = listOf("magisk", "/data/adb/", "kernelsu", "apatch", "zygisk", "shamiko", "riru", "core/mirror")
        for (path in listOf("/proc/self/mounts", "/proc/self/mountinfo")) {
            val hit = runCatching {
                val f = File(path)
                if (!f.canRead()) return@runCatching false
                f.bufferedReader().useLines { lines ->
                    lines.any { line ->
                        val low = line.lowercase()
                        keywords.any { kw -> low.contains(kw) }
                    }
                }
            }.getOrDefault(false)
            if (hit) return true
        }
        return false
    }

    private fun hasZygiskOrRootInMaps(): Boolean {
        val keywords = listOf("magisk", "zygisk", "shamiko", "riru", "lsposed", "libapatch")
        return runCatching {
            val maps = File("/proc/self/maps")
            if (!maps.canRead()) return@runCatching false
            maps.bufferedReader().useLines { lines ->
                lines.any { line ->
                    val low = line.lowercase()
                    keywords.any { kw -> low.contains(kw) }
                }
            }
        }.getOrDefault(false)
    }
}

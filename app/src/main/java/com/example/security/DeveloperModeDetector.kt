package com.example.security

import android.content.Context
import android.os.Build
import android.provider.Settings

data class DeveloperModeCheckResult(
    val developerOptionsEnabled: Boolean,
    val adbEnabled: Boolean,
    val wirelessAdbEnabled: Boolean,
    val reasons: List<String>
) {
    val isViolation: Boolean get() = developerOptionsEnabled || adbEnabled || wirelessAdbEnabled
}

/**
 * Detects Android Developer Options (Mode Pengembangan), USB Debugging (ADB), and Wireless Debugging.
 */
object DeveloperModeDetector {

    fun inspect(context: Context): DeveloperModeCheckResult {
        return try {
            inspectInternal(context)
        } catch (_: Throwable) {
            DeveloperModeCheckResult(
                developerOptionsEnabled = false,
                adbEnabled = false,
                wirelessAdbEnabled = false,
                reasons = emptyList()
            )
        }
    }

    private fun inspectInternal(context: Context): DeveloperModeCheckResult {
        val resolver = context.contentResolver
        val reasons = mutableListOf<String>()

        val devEnabled = runCatching {
            Settings.Global.getInt(resolver, Settings.Global.DEVELOPMENT_SETTINGS_ENABLED, 0) != 0
        }.getOrDefault(false)

        val adbEnabled = runCatching {
            Settings.Global.getInt(resolver, Settings.Global.ADB_ENABLED, 0) != 0
        }.getOrDefault(false)

        val wirelessAdb = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            runCatching {
                Settings.Global.getInt(resolver, "adb_wifi_enabled", 0) != 0
            }.getOrDefault(false)
        } else false

        if (devEnabled) {
            reasons.add("Mode Pengembangan (Developer Options) sedang aktif")
        }
        if (adbEnabled) {
            reasons.add("USB Debugging (ADB) sedang aktif")
        }
        if (wirelessAdb) {
            reasons.add("Debugging Nirkabel (Wireless ADB) sedang aktif")
        }

        return DeveloperModeCheckResult(
            developerOptionsEnabled = devEnabled,
            adbEnabled = adbEnabled,
            wirelessAdbEnabled = wirelessAdb,
            reasons = reasons
        )
    }
}

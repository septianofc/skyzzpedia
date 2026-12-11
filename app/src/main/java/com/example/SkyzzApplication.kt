package com.example

import android.app.Application
import android.content.Context
import android.util.Log
import com.onesignal.OneSignal

/**
 * Skyzz Pedia Application — handles dynamic OneSignal initialization
 * when enabled in server /api/v1/app/config without hardcoding secrets.
 */
class SkyzzApplication : Application() {
    override fun onCreate() {
        super.onCreate()
        appInstance = this
    }

    companion object {
        @Volatile
        private var appInstance: SkyzzApplication? = null

        @Volatile
        private var initializedAppId: String = ""

        fun initOneSignalIfNeeded(context: Context, enabled: Boolean, appId: String) {
            val cleanId = appId.trim()
            if (!enabled || cleanId.isBlank()) return
            if (initializedAppId == cleanId) return
            synchronized(this) {
                if (initializedAppId == cleanId) return
                try {
                    OneSignal.initWithContext(context.applicationContext, cleanId)
                    initializedAppId = cleanId
                } catch (t: Throwable) {
                    Log.w("SkyzzApplication", "OneSignal init skipped: ${t.message}")
                }
            }
        }

        fun loginOneSignalUser(userId: Int) {
            if (initializedAppId.isBlank() || userId <= 0) return
            try {
                OneSignal.login("skyzz_user_$userId")
            } catch (_: Throwable) {
            }
        }

        fun logoutOneSignalUser() {
            if (initializedAppId.isBlank()) return
            try {
                OneSignal.logout()
            } catch (_: Throwable) {
            }
        }
    }
}

package com.example

import android.app.ActivityManager
import android.app.Application
import android.content.ComponentCallbacks2
import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import android.util.Log
import coil.Coil
import coil.ImageLoader
import coil.ImageLoaderFactory
import coil.decode.GifDecoder
import coil.decode.ImageDecoderDecoder
import coil.disk.DiskCache
import coil.memory.MemoryCache
import com.onesignal.OneSignal
import java.io.File
import java.lang.ref.WeakReference
import java.util.concurrent.CopyOnWriteArrayList

/**
 * Skyzz Pedia Application — handles bounded shared Coil ImageLoader,
 * memory-trim callbacks, and dynamic OneSignal initialization without hardcoding secrets.
 */
class SkyzzApplication : Application(), ImageLoaderFactory {

    @Volatile
    private var sharedLoader: ImageLoader? = null

    override fun onCreate() {
        super.onCreate()
        appInstance = this
        runCatching { com.example.core.CrashReporter.install(this) }
    }

    override fun newImageLoader(): ImageLoader {
        sharedLoader?.let { return it }
        return synchronized(this) {
            sharedLoader ?: buildBoundedImageLoader(this).also { sharedLoader = it }
        }
    }

    override fun onTrimMemory(level: Int) {
        super.onTrimMemory(level)
        if (level >= ComponentCallbacks2.TRIM_MEMORY_RUNNING_MODERATE ||
            level >= ComponentCallbacks2.TRIM_MEMORY_BACKGROUND
        ) {
            runCatching { sharedLoader?.memoryCache?.clear() }
            trimListeners.forEach { ref ->
                val fn = ref.get()
                if (fn != null) runCatching { fn(level) }
            }
            trimListeners.removeAll { it.get() == null }
        }
    }

    override fun onLowMemory() {
        super.onLowMemory()
        runCatching { sharedLoader?.memoryCache?.clear() }
        trimListeners.forEach { ref ->
            val fn = ref.get()
            if (fn != null) runCatching { fn(ComponentCallbacks2.TRIM_MEMORY_COMPLETE) }
        }
        trimListeners.removeAll { it.get() == null }
    }

    companion object {
        @Volatile
        private var appInstance: SkyzzApplication? = null

        @Volatile
        private var initializedAppId: String = ""

        @Volatile
        private var fallbackLoader: ImageLoader? = null

        private val trimListeners = CopyOnWriteArrayList<WeakReference<(Int) -> Unit>>()

        fun registerTrimListener(listener: (Int) -> Unit) {
            trimListeners.removeAll { it.get() == null }
            trimListeners.add(WeakReference(listener))
        }

        fun getSharedImageLoader(context: Context): ImageLoader {
            val app = appInstance ?: (context.applicationContext as? SkyzzApplication)
            if (app != null) {
                return app.newImageLoader()
            }
            fallbackLoader?.let { return it }
            return synchronized(this) {
                fallbackLoader ?: runCatching { Coil.imageLoader(context.applicationContext) }
                    .getOrElse { buildBoundedImageLoader(context.applicationContext) }
                    .also { fallbackLoader = it }
            }
        }

        fun isLowRamDevice(context: Context): Boolean {
            val appCtx = context.applicationContext ?: context
            val amLow = runCatching {
                (appCtx.getSystemService(Context.ACTIVITY_SERVICE) as? ActivityManager)?.isLowRamDevice == true
            }.getOrDefault(false)
            if (amLow) return true
            val featLow = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
                runCatching {
                    appCtx.packageManager.hasSystemFeature(PackageManager.FEATURE_RAM_LOW)
                }.getOrDefault(false)
            } else {
                false
            }
            if (featLow) return true
            return Runtime.getRuntime().maxMemory() <= 192L * 1024L * 1024L
        }

        private fun buildBoundedImageLoader(ctx: Context): ImageLoader {
            val lowRam = isLowRamDevice(ctx)
            val memPercent = if (lowRam) 0.06 else 0.12
            val diskBytes = if (lowRam) 6L * 1024L * 1024L else 12L * 1024L * 1024L
            return ImageLoader.Builder(ctx)
                .memoryCache {
                    MemoryCache.Builder(ctx)
                        .maxSizePercent(memPercent)
                        .build()
                }
                .diskCache {
                    DiskCache.Builder()
                        .directory(File(ctx.cacheDir, "skyzz_image_cache"))
                        .maxSizeBytes(diskBytes)
                        .build()
                }
                .allowRgb565(lowRam)
                .crossfade(!lowRam)
                .components {
                    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                        add(ImageDecoderDecoder.Factory())
                    } else {
                        add(GifDecoder.Factory())
                    }
                }
                .respectCacheHeaders(false)
                .build()
        }

        fun initOneSignalIfNeeded(context: Context, enabled: Boolean, appId: String) {
            val cleanId = appId.trim()
            if (!enabled || cleanId.isBlank()) return
            if (initializedAppId == cleanId) return
            synchronized(this) {
                if (initializedAppId == cleanId) return
                try {
                    val appCtx = context.applicationContext ?: context
                    OneSignal.initWithContext(appCtx, cleanId)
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

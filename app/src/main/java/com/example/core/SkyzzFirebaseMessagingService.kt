package com.example.core

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.example.MainActivity
import com.example.R
import com.example.security.ShieldVault
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import kotlinx.coroutines.CoroutineExceptionHandler
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch

/**
 * Skyzz Pedia Push & Built-In Device-ID Notification Service.
 * - Persists & syncs rotated FCM tokens + Device UUID to backend.
 * - Provides showLocalNotification() used BOTH by FCM pushes AND by Skyzz Pedia's
 *   built-in Device-ID Notification channel when FCM token is empty/unavailable.
 */
class SkyzzFirebaseMessagingService : FirebaseMessagingService() {

    override fun onNewToken(token: String) {
        super.onNewToken(token)
        runCatching {
            val engine = SkyzzEngine(applicationContext)
            engine.saveFcmTokenLocally(token)
            val handler = CoroutineExceptionHandler { _, _ -> }
            CoroutineScope(Dispatchers.IO + handler).launch {
                runCatching { engine.syncDeviceAndFcmToken(explicitToken = token) }
            }
        }
    }

    override fun onMessageReceived(message: RemoteMessage) {
        super.onMessageReceived(message)
        runCatching {
            val title = message.notification?.title ?: message.data["title"] ?: "Skyzz Pedia"
            val body = message.notification?.body ?: message.data["body"] ?: "Ada pembaruan baru untuk Anda."
            val channelId = message.data["channel_id"]?.ifBlank { "skyzz_general" } ?: "skyzz_general"
            val targetPage = message.data["target_page_id"] ?: message.data["page_id"] ?: "beranda"
            val deeplinkUrl = message.data["url"]
            val notifId = message.data["notification_id"]?.toLongOrNull() ?: 0L

            if (notifId > 0L) {
                markNotificationDelivered(applicationContext, notifId)
            }
            showLocalNotification(
                context = applicationContext,
                notificationId = if (notifId > 0L) notifId else (System.currentTimeMillis() % Int.MAX_VALUE),
                title = title,
                body = body,
                channelId = channelId,
                targetPage = targetPage,
                deeplinkUrl = deeplinkUrl
            )
        }
    }

    companion object {
        private const val PREF_NOTIF = "skyzz_pedia_notif_dedup"
        private const val KEY_DELIVERED_IDS = "delivered_ids_csv"
        private const val KEY_LAST_NOTIF_ID = "last_delivered_notif_id"

        fun getLastDeliveredNotifId(context: Context): Long {
            return runCatching {
                context.getSharedPreferences(PREF_NOTIF, Context.MODE_PRIVATE)
                    .getLong(KEY_LAST_NOTIF_ID, 0L)
            }.getOrDefault(0L)
        }

        fun wasNotificationDelivered(context: Context, id: Long): Boolean {
            if (id <= 0L) return false
            return runCatching {
                val prefs = context.getSharedPreferences(PREF_NOTIF, Context.MODE_PRIVATE)
                val csv = prefs.getString(KEY_DELIVERED_IDS, "") ?: ""
                csv.split(',').any { it == id.toString() }
            }.getOrDefault(false)
        }

        fun markNotificationDelivered(context: Context, id: Long) {
            if (id <= 0L) return
            runCatching {
                val prefs = context.getSharedPreferences(PREF_NOTIF, Context.MODE_PRIVATE)
                val prevMax = prefs.getLong(KEY_LAST_NOTIF_ID, 0L)
                val existing = (prefs.getString(KEY_DELIVERED_IDS, "") ?: "")
                    .split(',')
                    .filter { it.isNotBlank() }
                    .toMutableList()
                val idStr = id.toString()
                if (!existing.contains(idStr)) {
                    existing.add(idStr)
                }
                val trimmed = if (existing.size > 120) existing.takeLast(120) else existing
                prefs.edit()
                    .putLong(KEY_LAST_NOTIF_ID, maxOf(prevMax, id))
                    .putString(KEY_DELIVERED_IDS, trimmed.joinToString(","))
                    .apply()
            }
        }

        fun showLocalNotification(
            context: Context,
            notificationId: Long,
            title: String,
            body: String,
            channelId: String = "skyzz_general",
            targetPage: String = "beranda",
            deeplinkUrl: String? = null
        ) {
            runCatching {
                ensureChannels(context)

                val trustedBase = ShieldVault.webBase() + "/"
                val intent = if (!deeplinkUrl.isNullOrBlank() && deeplinkUrl.startsWith(trustedBase)) {
                    Intent(Intent.ACTION_VIEW, Uri.parse(deeplinkUrl), context, MainActivity::class.java)
                } else {
                    Intent(context, MainActivity::class.java).apply {
                        putExtra("skyzz_target_page", targetPage.ifBlank { "beranda" })
                    }
                }.apply {
                    flags = Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP
                }

                val reqCode = ((notificationId xor (notificationId ushr 16)) and 0x7FFFFFFFL).toInt()
                val pendingFlags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
                val pendingIntent = PendingIntent.getActivity(context, reqCode, intent, pendingFlags)

                val safeChannel = when (channelId) {
                    "transactions", "promos", "system", "skyzz_general" -> channelId
                    else -> "skyzz_general"
                }

                val builder = NotificationCompat.Builder(context, safeChannel)
                    .setSmallIcon(R.drawable.ic_stat_skyzz)
                    .setContentTitle(title.ifBlank { "Skyzz Pedia" })
                    .setContentText(body)
                    .setStyle(NotificationCompat.BigTextStyle().bigText(body))
                    .setPriority(NotificationCompat.PRIORITY_HIGH)
                    .setDefaults(NotificationCompat.DEFAULT_ALL)
                    .setAutoCancel(true)
                    .setContentIntent(pendingIntent)

                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                    val granted = ContextCompat.checkSelfPermission(
                        context,
                        Manifest.permission.POST_NOTIFICATIONS
                    ) == PackageManager.PERMISSION_GRANTED
                    if (!granted) return@runCatching
                }
                NotificationManagerCompat.from(context).notify(reqCode, builder.build())
            }
        }

        fun ensureChannels(context: Context) {
            if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
            runCatching {
                val nm = context.getSystemService(Context.NOTIFICATION_SERVICE) as? NotificationManager ?: return
                val channels = listOf(
                    NotificationChannel("transactions", "Transaksi & Top Up", NotificationManager.IMPORTANCE_HIGH),
                    NotificationChannel("promos", "Promo & Skyzz Daget", NotificationManager.IMPORTANCE_HIGH),
                    NotificationChannel("skyzz_general", "Informasi Umum", NotificationManager.IMPORTANCE_HIGH),
                    NotificationChannel("system", "Keamanan & Sistem", NotificationManager.IMPORTANCE_HIGH)
                )
                channels.forEach { nm.createNotificationChannel(it) }
            }
        }
    }
}

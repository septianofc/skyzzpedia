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
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch

/**
 * Skyzz Pedia Firebase Cloud Messaging Service.
 * Automatically persists & syncs rotated FCM tokens + Device UUID to backend (/device/fcm-token)
 * and renders incoming notifications with safe internal App Link routing.
 */
class SkyzzFirebaseMessagingService : FirebaseMessagingService() {

    override fun onNewToken(token: String) {
        super.onNewToken(token)
        val engine = SkyzzEngine(applicationContext)
        engine.saveFcmTokenLocally(token)
        CoroutineScope(Dispatchers.IO).launch {
            engine.syncDeviceAndFcmToken(explicitToken = token)
        }
    }

    override fun onMessageReceived(message: RemoteMessage) {
        super.onMessageReceived(message)
        val title = message.notification?.title ?: message.data["title"] ?: "Skyzz Pedia"
        val body = message.notification?.body ?: message.data["body"] ?: "Ada pembaruan baru untuk Anda."
        val channelId = message.data["channel_id"]?.ifBlank { "skyzz_general" } ?: "skyzz_general"
        val targetPage = message.data["target_page_id"] ?: message.data["page_id"] ?: "beranda"
        val deeplinkUrl = message.data["url"]

        ensureChannels(applicationContext)

        val intent = if (!deeplinkUrl.isNullOrBlank() && deeplinkUrl.startsWith("https://app.septianfr.web.id/")) {
            Intent(Intent.ACTION_VIEW, Uri.parse(deeplinkUrl), applicationContext, MainActivity::class.java)
        } else {
            Intent(applicationContext, MainActivity::class.java).apply {
                putExtra("skyzz_target_page", targetPage)
            }
        }.apply {
            flags = Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP
        }

        val pendingFlags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        val pendingIntent = PendingIntent.getActivity(applicationContext, System.currentTimeMillis().toInt(), intent, pendingFlags)

        val builder = NotificationCompat.Builder(applicationContext, channelId)
            .setSmallIcon(R.mipmap.ic_launcher)
            .setContentTitle(title)
            .setContentText(body)
            .setStyle(NotificationCompat.BigTextStyle().bigText(body))
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setAutoCancel(true)
            .setContentIntent(pendingIntent)

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            val granted = ContextCompat.checkSelfPermission(applicationContext, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED
            if (!granted) return
        }
        runCatching {
            NotificationManagerCompat.from(applicationContext).notify((System.currentTimeMillis() % Int.MAX_VALUE).toInt(), builder.build())
        }
    }

    companion object {
        fun ensureChannels(context: Context) {
            if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
            val nm = context.getSystemService(Context.NOTIFICATION_SERVICE) as? NotificationManager ?: return
            val channels = listOf(
                NotificationChannel("transactions", "Transaksi & Top Up", NotificationManager.IMPORTANCE_HIGH),
                NotificationChannel("promos", "Promo & Skyzz Daget", NotificationManager.IMPORTANCE_DEFAULT),
                NotificationChannel("skyzz_general", "Informasi Umum", NotificationManager.IMPORTANCE_DEFAULT),
                NotificationChannel("system", "Keamanan & Sistem", NotificationManager.IMPORTANCE_HIGH)
            )
            channels.forEach { nm.createNotificationChannel(it) }
        }
    }
}

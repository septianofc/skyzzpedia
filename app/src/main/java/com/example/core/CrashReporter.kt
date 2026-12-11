package com.example.core

import android.content.Context
import android.os.Build
import java.io.File
import java.io.PrintWriter
import java.io.StringWriter
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/**
 * Menyimpan stack trace crash terakhir ke file internal, lalu menampilkannya saat aplikasi
 * dibuka lagi (dengan tombol Salin). Tidak mengirim data ke mana pun dan tidak menyembunyikan
 * crash: handler bawaan sistem tetap dipanggil setelah laporan ditulis.
 */
object CrashReporter {
    private const val FILE_NAME = "last_crash.txt"

    fun install(context: Context) {
        val app = context.applicationContext
        val previous = Thread.getDefaultUncaughtExceptionHandler()
        Thread.setDefaultUncaughtExceptionHandler { thread, throwable ->
            runCatching {
                val sw = StringWriter()
                throwable.printStackTrace(PrintWriter(sw))
                val stamp = SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.US).format(Date())
                val text = buildString {
                    append("Skyzz Pedia crash\n")
                    append("Waktu: ").append(stamp).append('\n')
                    append("Android: ").append(Build.VERSION.RELEASE)
                        .append(" (API ").append(Build.VERSION.SDK_INT).append(")\n")
                    append("Perangkat: ").append(Build.MANUFACTURER).append(' ').append(Build.MODEL).append('\n')
                    append("Thread: ").append(thread.name).append("\n\n")
                    append(sw.toString().take(8000))
                }
                File(app.filesDir, FILE_NAME).writeText(text)
            }
            previous?.uncaughtException(thread, throwable)
        }
    }

    /** Mengembalikan laporan crash terakhir (sekali pakai) atau null bila tidak ada. */
    fun consume(context: Context): String? {
        val f = File(context.filesDir, FILE_NAME)
        if (!f.isFile) return null
        return runCatching { f.readText().also { f.delete() } }.getOrNull()
    }
}

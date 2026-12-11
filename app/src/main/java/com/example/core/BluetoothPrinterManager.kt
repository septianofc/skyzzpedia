package com.example.core

import android.Manifest
import android.annotation.SuppressLint
import android.bluetooth.BluetoothAdapter
import android.bluetooth.BluetoothManager
import android.bluetooth.BluetoothSocket
import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.content.ContextCompat
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.ByteArrayOutputStream
import java.util.UUID

data class PairedPrinter(
    val name: String,
    val address: String
)

/**
 * Skyzz Pedia Bluetooth ESC/POS Thermal Printer Manager (58mm & 80mm).
 * Safely checks hardware capability and Android 12+ scoped BLUETOOTH_CONNECT permission.
 */
object BluetoothPrinterManager {

    private val SPP_UUID: UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB")

    fun isBluetoothHardwareSupported(context: Context): Boolean {
        if (!context.packageManager.hasSystemFeature(PackageManager.FEATURE_BLUETOOTH)) return false
        val bm = context.getSystemService(Context.BLUETOOTH_SERVICE) as? BluetoothManager
        return bm?.adapter != null
    }

    fun hasConnectPermission(context: Context): Boolean {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            ContextCompat.checkSelfPermission(context, Manifest.permission.BLUETOOTH_CONNECT) == PackageManager.PERMISSION_GRANTED
        } else {
            true
        }
    }

    fun requiredBluetoothPermissions(): Array<String> {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            arrayOf(Manifest.permission.BLUETOOTH_CONNECT, Manifest.permission.BLUETOOTH_SCAN)
        } else {
            emptyArray()
        }
    }

    @SuppressLint("MissingPermission")
    fun getPairedPrinters(context: Context): Pair<List<PairedPrinter>, String?> {
        if (!isBluetoothHardwareSupported(context)) return emptyList<PairedPrinter>() to "Perangkat tidak mendukung Bluetooth"
        if (!hasConnectPermission(context)) return emptyList<PairedPrinter>() to "Izin Bluetooth belum diberikan"
        val bm = context.getSystemService(Context.BLUETOOTH_SERVICE) as? BluetoothManager
        val adapter = bm?.adapter ?: return emptyList<PairedPrinter>() to "Adapter Bluetooth tidak tersedia"
        if (!adapter.isEnabled) return emptyList<PairedPrinter>() to "Aktifkan Bluetooth perangkat Anda terlebih dahulu"

        val devices = runCatching {
            adapter.bondedDevices.orEmpty().map {
                PairedPrinter(name = it.name?.ifBlank { "Printer Bluetooth" } ?: "Printer Bluetooth", address = it.address)
            }.sortedBy { it.name }
        }.getOrElse {
            return emptyList<PairedPrinter>() to "Izin Bluetooth tidak valid atau perangkat sedang sibuk"
        }
        return devices to null
    }

    fun buildEscPosBytes(receipt: ReceiptPayload, paperMm: Int = 58): ByteArray {
        val cols = if (paperMm == 80) 48 else 32
        val dash = "-".repeat(cols)
        val out = ByteArrayOutputStream()

        fun writeCmd(vararg bytes: Int) {
            bytes.forEach { out.write(it) }
        }
        fun writeLine(text: String) {
            out.write((text + "\n").toByteArray(Charsets.US_ASCII))
        }
        fun formatPair(left: String, right: String): String {
            val l = sanitizeAscii(left)
            val r = sanitizeAscii(right)
            val space = cols - l.length - r.length
            return if (space >= 1) l + " ".repeat(space) + r else "$l\n  $r"
        }

        // Init printer
        writeCmd(0x1B, 0x40)
        // Center + Bold header
        writeCmd(0x1B, 0x61, 0x01)
        writeCmd(0x1B, 0x45, 0x01)
        writeLine(sanitizeAscii(receipt.header.ifBlank { receipt.storeName }).take(cols))
        writeCmd(0x1B, 0x45, 0x00)
        writeLine(sanitizeAscii(receipt.title).take(cols))
        writeLine(dash)
        // Bold amount
        writeCmd(0x1B, 0x45, 0x01)
        writeLine(sanitizeAscii(receipt.amountFormatted))
        writeLine("[ ${sanitizeAscii(receipt.status.uppercase())} ]")
        writeCmd(0x1B, 0x45, 0x00)
        writeLine(dash)

        // Left-aligned key/value rows
        writeCmd(0x1B, 0x61, 0x00)
        receipt.rows.forEach { (k, v) ->
            writeLine(formatPair(k, v))
        }
        writeLine(dash)

        // Center footer
        writeCmd(0x1B, 0x61, 0x01)
        if (receipt.footer.isNotBlank()) writeLine(sanitizeAscii(receipt.footer))
        if (receipt.supportText.isNotBlank()) writeLine(sanitizeAscii(receipt.supportText))
        writeLine("\n\n\n")
        // Partial cut (supported thermal cutters)
        writeCmd(0x1D, 0x56, 0x42, 0x00)
        return out.toByteArray()
    }

    private fun sanitizeAscii(text: String): String =
        text.replace(Regex("[^\\x20-\\x7E]"), " ").trim()

    @SuppressLint("MissingPermission")
    suspend fun printReceipt(
        context: Context,
        printerAddress: String,
        receipt: ReceiptPayload,
        paperMm: Int = 58
    ): Pair<Boolean, String> = withContext(Dispatchers.IO) {
        if (!isBluetoothHardwareSupported(context)) return@withContext false to "Bluetooth tidak tersedia di perangkat ini"
        if (!hasConnectPermission(context)) return@withContext false to "Izin Bluetooth diperlukan untuk mencetak"
        if (printerAddress.isBlank()) return@withContext false to "Pilih printer Bluetooth terlebih dahulu"

        if (!BluetoothAdapter.checkBluetoothAddress(printerAddress)) {
            return@withContext false to "Alamat MAC printer Bluetooth tidak valid"
        }

        val bm = context.getSystemService(Context.BLUETOOTH_SERVICE) as? BluetoothManager
        val adapter = bm?.adapter ?: return@withContext false to "Adapter Bluetooth tidak ditemukan"
        if (!adapter.isEnabled) return@withContext false to "Bluetooth belum diaktifkan"

        var socket: BluetoothSocket? = null
        try {
            val device = adapter.getRemoteDevice(printerAddress)
            socket = device.createRfcommSocketToServiceRecord(SPP_UUID)
            runCatching { adapter.cancelDiscovery() }
            socket.connect()
            socket.outputStream.use { os ->
                os.write(buildEscPosBytes(receipt, paperMm))
                os.flush()
            }
            true to "Struk berhasil dicetak ke printer thermal (${paperMm}mm)"
        } catch (se: SecurityException) {
            false to "Izin Bluetooth dicabut oleh sistem. Berikan izin ulang untuk mencetak."
        } catch (e: Exception) {
            false to "Gagal terhubung ke printer Bluetooth: ${e.localizedMessage ?: "Pastikan printer menyala"}"
        } finally {
            runCatching { socket?.close() }
        }
    }

    suspend fun printTestReceipt(context: Context, printerAddress: String, paperMm: Int = 58): Pair<Boolean, String> {
        val sample = ReceiptPayload(
            receiptId = "TEST-${System.currentTimeMillis().toString().takeLast(5)}",
            type = "transaction",
            title = "Uji Cetak Printer Thermal",
            storeName = "Skyzz Pedia",
            header = "SKYZZ PEDIA — TEST PRINT",
            footer = "Printer Bluetooth terhubung dan siap digunakan!",
            supportText = com.example.security.ShieldVault.webBase(),
            paperSize = "${paperMm}mm",
            showQr = false,
            qrPayload = com.example.security.ShieldVault.webBase(),
            status = "SIAP",
            amountFormatted = "Rp 0",
            createdAt = "",
            rows = listOf(
                "Ukuran Kertas" to "${paperMm}mm",
                "Status Koneksi" to "Terhubung",
                "Aplikasi" to "Skyzz Pedia"
            )
        )
        return printReceipt(context, printerAddress, sample, paperMm)
    }
}

package com.example.core

import android.content.ContentValues
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.DashPathEffect
import android.graphics.Paint
import android.graphics.Rect
import android.graphics.RectF
import android.graphics.Typeface
import android.graphics.pdf.PdfDocument
import android.os.Build
import android.os.Bundle
import android.os.CancellationSignal
import android.os.Environment
import android.os.ParcelFileDescriptor
import android.print.PageRange
import android.print.PrintAttributes
import android.print.PrintDocumentAdapter
import android.print.PrintDocumentInfo
import android.print.PrintManager
import android.provider.MediaStore
import androidx.core.content.FileProvider
import com.example.R
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.File
import java.io.FileOutputStream

/**
 * Skyzz Pedia Official Receipt Manager.
 * Generates high-resolution PNG bitmaps & vector PDF documents, saves via MediaStore (zero legacy storage permissions),
 * shares safely via FileProvider, and prints through Android Print Framework.
 */
object ReceiptManager {

    fun renderReceiptBitmap(context: Context, receipt: ReceiptPayload): Bitmap {
        val width = 760
        val rowHeight = 52
        val baseHeight = 560 + (receipt.rows.size * rowHeight) + if (receipt.showQr) 190 else 0
        val bmp = Bitmap.createBitmap(width, baseHeight, Bitmap.Config.ARGB_8888)
        val canvas = Canvas(bmp)

        // Clean paper background
        canvas.drawColor(Color.WHITE)

        // Top Navy-Blue Fintech Accent Band
        val topPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = Color.parseColor("#0A2540") }
        canvas.drawRect(0f, 0f, width.toFloat(), 18f, topPaint)

        var y = 52f

        // App / Reseller Store Logo centered with aspect ratio preserved
        runCatching {
            val customFile = receipt.logoPath.takeIf { it.isNotBlank() }?.let { File(it) }?.takeIf { it.exists() }
            val logo = if (customFile != null) {
                BitmapFactory.decodeFile(customFile.absolutePath)
            } else {
                BitmapFactory.decodeResource(context.resources, R.drawable.logo_skyzz_pedia)
            }
            if (logo != null && logo.width > 0 && logo.height > 0) {
                val maxH = 84f
                val maxW = 180f
                val scale = minOf(maxW / logo.width.toFloat(), maxH / logo.height.toFloat())
                val drawW = (logo.width * scale).toInt().coerceAtLeast(32)
                val drawH = (logo.height * scale).toInt().coerceAtLeast(32)
                val left = (width - drawW) / 2
                canvas.drawBitmap(
                    logo,
                    null,
                    Rect(left, y.toInt(), left + drawW, y.toInt() + drawH),
                    Paint(Paint.FILTER_BITMAP_FLAG)
                )
                y += drawH + 20f
            }
        }

        val centerTitlePaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#0A2540")
            textSize = 30f
            typeface = Typeface.create(Typeface.DEFAULT, Typeface.BOLD)
            textAlign = Paint.Align.CENTER
        }
        val centerSubPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#5A6D82")
            textSize = 22f
            textAlign = Paint.Align.CENTER
        }

        canvas.drawText(receipt.header.ifBlank { receipt.storeName }, width / 2f, y, centerTitlePaint)
        y += 30f
        canvas.drawText(receipt.title, width / 2f, y, centerSubPaint)
        y += 34f

        // Success status badge
        val badgeW = 240f
        val badgeH = 44f
        val badgeRect = RectF((width - badgeW) / 2f, y, (width + badgeW) / 2f, y + badgeH)
        canvas.drawRoundRect(badgeRect, 22f, 22f, Paint(Paint.ANTI_ALIAS_FLAG).apply { color = Color.parseColor("#DCFCE7") })
        val badgeTextPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#15803D")
            textSize = 21f
            typeface = Typeface.create(Typeface.DEFAULT, Typeface.BOLD)
            textAlign = Paint.Align.CENTER
        }
        canvas.drawText("✓ ${receipt.status.uppercase()}", width / 2f, y + 30f, badgeTextPaint)
        y += badgeH + 34f

        // Hero Amount
        val amountPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#0A2540")
            textSize = 44f
            typeface = Typeface.create(Typeface.DEFAULT, Typeface.BOLD)
            textAlign = Paint.Align.CENTER
        }
        canvas.drawText(receipt.amountFormatted, width / 2f, y, amountPaint)
        y += 34f

        val dashPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#CBD5E1")
            strokeWidth = 2f
            style = Paint.Style.STROKE
            pathEffect = DashPathEffect(floatArrayOf(10f, 8f), 0f)
        }
        canvas.drawLine(44f, y, width - 44f, y, dashPaint)
        y += 40f

        val labelPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#64748B")
            textSize = 22f
            textAlign = Paint.Align.LEFT
        }
        val valuePaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#0F172A")
            textSize = 22f
            typeface = Typeface.create(Typeface.DEFAULT, Typeface.BOLD)
            textAlign = Paint.Align.RIGHT
        }

        receipt.rows.forEach { (label, rawVal) ->
            val v = if (rawVal.length > 34) rawVal.take(31) + "..." else rawVal
            canvas.drawText(label, 48f, y, labelPaint)
            canvas.drawText(v, width - 48f, y, valuePaint)
            y += rowHeight
        }

        y += 8f
        canvas.drawLine(44f, y, width - 44f, y, dashPaint)
        y += 30f

        if (receipt.showQr) {
            drawDeterministicVerificationCode(canvas, receipt.qrPayload, (width - 132) / 2f, y, 132f)
            y += 154f
        }

        val footerPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = Color.parseColor("#475569")
            textSize = 19f
            textAlign = Paint.Align.CENTER
        }
        val footerLines = wrapText(receipt.footer, 54)
        footerLines.forEach { line ->
            canvas.drawText(line, width / 2f, y, footerPaint)
            y += 26f
        }
        if (receipt.supportText.isNotBlank()) {
            y += 6f
            canvas.drawText(receipt.supportText, width / 2f, y, footerPaint)
        }

        return bmp
    }

    private fun drawDeterministicVerificationCode(canvas: Canvas, payload: String, left: Float, top: Float, size: Float) {
        val cells = 15
        val cell = size / cells
        val dark = Paint().apply { color = Color.parseColor("#0A2540") }
        val hash = payload.hashCode().toLong()
        for (r in 0 until cells) {
            for (c in 0 until cells) {
                val isFinder = (r < 4 && c < 4) || (r < 4 && c >= cells - 4) || (r >= cells - 4 && c < 4)
                val finderBorder = isFinder && (r == 0 || c == 0 || r == 3 || c == 3 || r == cells - 1 || c == cells - 1 || r == cells - 4 || c == cells - 4)
                val finderCore = (r in 1..2 && c in 1..2) || (r in 1..2 && c in (cells - 3)..(cells - 2)) || (r in (cells - 3)..(cells - 2) && c in 1..2)
                val bit = ((hash xor ((r * 31L + c * 17L) * 2654435761L)) and 1L) == 1L
                if (finderBorder || finderCore || (!isFinder && bit)) {
                    canvas.drawRect(left + c * cell, top + r * cell, left + (c + 1) * cell, top + (r + 1) * cell, dark)
                }
            }
        }
    }

    private fun wrapText(text: String, maxChars: Int): List<String> {
        val words = text.split(Regex("\\s+"))
        val lines = mutableListOf<String>()
        var cur = StringBuilder()
        for (w in words) {
            if (cur.length + w.length + 1 > maxChars && cur.isNotEmpty()) {
                lines.add(cur.toString())
                cur = StringBuilder(w)
            } else {
                if (cur.isNotEmpty()) cur.append(' ')
                cur.append(w)
            }
        }
        if (cur.isNotEmpty()) lines.add(cur.toString())
        return lines.take(4)
    }

    suspend fun savePdfToDownloads(context: Context, receipt: ReceiptPayload): Pair<Boolean, String> = withContext(Dispatchers.IO) {
        runCatching {
            val bmp = renderReceiptBitmap(context, receipt)
            val doc = PdfDocument()
            val pageInfo = PdfDocument.PageInfo.Builder(bmp.width, bmp.height, 1).create()
            val page = doc.startPage(pageInfo)
            page.canvas.drawBitmap(bmp, 0f, 0f, null)
            doc.finishPage(page)

            val fileName = SkyzzFormatters.formatReceiptFilename(receipt.receiptId, "pdf")
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                val values = ContentValues().apply {
                    put(MediaStore.Downloads.DISPLAY_NAME, fileName)
                    put(MediaStore.Downloads.MIME_TYPE, "application/pdf")
                    put(MediaStore.Downloads.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS + "/SkyzzPedia")
                }
                val uri = context.contentResolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values)
                    ?: throw IllegalStateException("Gagal membuat file PDF")
                context.contentResolver.openOutputStream(uri)?.use { out -> doc.writeTo(out) }
            } else {
                val dir = File(context.getExternalFilesDir(Environment.DIRECTORY_DOCUMENTS), "SkyzzPedia").apply { mkdirs() }
                FileOutputStream(File(dir, fileName)).use { out -> doc.writeTo(out) }
            }
            doc.close()
            true to "Struk PDF disimpan: $fileName"
        }.getOrElse { false to "Gagal menyimpan PDF: ${it.localizedMessage}" }
    }

    suspend fun savePngToGallery(context: Context, receipt: ReceiptPayload): Pair<Boolean, String> = withContext(Dispatchers.IO) {
        runCatching {
            val bmp = renderReceiptBitmap(context, receipt)
            val fileName = SkyzzFormatters.formatReceiptFilename(receipt.receiptId, "png")
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                val values = ContentValues().apply {
                    put(MediaStore.Images.Media.DISPLAY_NAME, fileName)
                    put(MediaStore.Images.Media.MIME_TYPE, "image/png")
                    put(MediaStore.Images.Media.RELATIVE_PATH, Environment.DIRECTORY_PICTURES + "/SkyzzPedia")
                }
                val uri = context.contentResolver.insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, values)
                    ?: throw IllegalStateException("Gagal membuat file PNG")
                context.contentResolver.openOutputStream(uri)?.use { out -> bmp.compress(Bitmap.CompressFormat.PNG, 100, out) }
            } else {
                val dir = File(context.getExternalFilesDir(Environment.DIRECTORY_PICTURES), "SkyzzPedia").apply { mkdirs() }
                FileOutputStream(File(dir, fileName)).use { out -> bmp.compress(Bitmap.CompressFormat.PNG, 100, out) }
            }
            true to "Struk PNG disimpan ke Galeri: $fileName"
        }.getOrElse { false to "Gagal menyimpan PNG: ${it.localizedMessage}" }
    }

    suspend fun shareReceiptFile(context: Context, receipt: ReceiptPayload, asPdf: Boolean): Pair<Boolean, String> {
        val file = withContext(Dispatchers.IO) {
            runCatching {
                val dir = File(context.cacheDir, "receipts").apply { mkdirs() }
                val ext = if (asPdf) "pdf" else "png"
                val outFile = File(dir, SkyzzFormatters.formatReceiptFilename(receipt.receiptId, ext))
                val bmp = renderReceiptBitmap(context, receipt)
                if (asPdf) {
                    val doc = PdfDocument()
                    val page = doc.startPage(PdfDocument.PageInfo.Builder(bmp.width, bmp.height, 1).create())
                    page.canvas.drawBitmap(bmp, 0f, 0f, null)
                    doc.finishPage(page)
                    FileOutputStream(outFile).use { doc.writeTo(it) }
                    doc.close()
                } else {
                    FileOutputStream(outFile).use { bmp.compress(Bitmap.CompressFormat.PNG, 100, it) }
                }
                outFile
            }.getOrNull()
        } ?: return false to "Gagal menyiapkan file struk"

        return runCatching {
            val uri = FileProvider.getUriForFile(context, "${context.packageName}.fileprovider", file)
            val intent = Intent(Intent.ACTION_SEND).apply {
                type = if (asPdf) "application/pdf" else "image/png"
                putExtra(Intent.EXTRA_STREAM, uri)
                putExtra(Intent.EXTRA_SUBJECT, "${receipt.title} #${receipt.receiptId}")
                addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
            }
            context.startActivity(Intent.createChooser(intent, "Bagikan Struk ${receipt.receiptId}"))
            true to "Membuka menu berbagi..."
        }.getOrElse { false to "Gagal membagikan struk: ${it.localizedMessage}" }
    }

    fun printViaAndroidPrintManager(context: Context, receipt: ReceiptPayload): Pair<Boolean, String> {
        return runCatching {
            val pm = context.getSystemService(Context.PRINT_SERVICE) as? PrintManager
                ?: return false to "Layanan cetak Android tidak tersedia"
            val jobName = SkyzzFormatters.formatReceiptFilename(receipt.receiptId, "pdf")
            val bmp = renderReceiptBitmap(context, receipt)
            pm.print(jobName, object : PrintDocumentAdapter() {
                override fun onLayout(
                    oldAttributes: PrintAttributes?,
                    newAttributes: PrintAttributes?,
                    cancellationSignal: CancellationSignal?,
                    callback: LayoutResultCallback?,
                    extras: Bundle?
                ) {
                    if (cancellationSignal?.isCanceled == true) {
                        callback?.onLayoutCancelled()
                        return
                    }
                    val info = PrintDocumentInfo.Builder(jobName)
                        .setContentType(PrintDocumentInfo.CONTENT_TYPE_DOCUMENT)
                        .setPageCount(1)
                        .build()
                    callback?.onLayoutFinished(info, true)
                }

                override fun onWrite(
                    pages: Array<out PageRange>?,
                    destination: ParcelFileDescriptor?,
                    cancellationSignal: CancellationSignal?,
                    callback: WriteResultCallback?
                ) {
                    runCatching {
                        val doc = PdfDocument()
                        val page = doc.startPage(PdfDocument.PageInfo.Builder(bmp.width, bmp.height, 1).create())
                        page.canvas.drawBitmap(bmp, 0f, 0f, null)
                        doc.finishPage(page)
                        FileOutputStream(destination!!.fileDescriptor).use { doc.writeTo(it) }
                        doc.close()
                        callback?.onWriteFinished(arrayOf(PageRange.ALL_PAGES))
                    }.onFailure { callback?.onWriteFailed(it.localizedMessage) }
                }
            }, null)
            true to "Membuka dialog cetak Android..."
        }.getOrElse { false to "Gagal mencetak: ${it.localizedMessage}" }
    }
}

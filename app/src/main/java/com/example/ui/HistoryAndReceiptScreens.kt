package com.example.ui

import android.graphics.Bitmap
import android.widget.Toast
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.defaultMinSize
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Bluetooth
import androidx.compose.material.icons.rounded.Cancel
import androidx.compose.material.icons.rounded.ContentCopy
import androidx.compose.material.icons.rounded.Download
import androidx.compose.material.icons.rounded.Image
import androidx.compose.material.icons.rounded.PictureAsPdf
import androidx.compose.material.icons.rounded.Print
import androidx.compose.material.icons.rounded.ReceiptLong
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.Share
import androidx.compose.material.icons.rounded.UploadFile
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.example.core.BluetoothPrinterManager
import com.example.core.ReceiptManager
import com.example.core.ReceiptPayload
import com.example.core.SkyzzEngine
import com.example.core.SkyzzFormatters
import com.example.core.StatusTimelineItem
import com.example.core.TopupDetailData
import com.example.core.TopupItem
import com.example.core.TransactionDetailData
import com.example.core.TransactionItem
import com.example.ui.theme.StatusError
import com.example.ui.theme.StatusErrorBg
import com.example.ui.theme.StatusSuccess
import com.example.ui.theme.StatusSuccessBg
import com.example.ui.theme.StatusWarning
import com.example.ui.theme.StatusWarningBg
import kotlinx.coroutines.launch

@Composable
fun StatusPill(status: String) {
    val s = status.lowercase()
    val (bg, fg, label) = when (s) {
        "success", "approved", "completed", "claimed", "active" -> Triple(StatusSuccessBg, StatusSuccess, status.uppercase())
        "failed", "rejected", "cancelled", "expired", "refunded", "suspended" -> Triple(StatusErrorBg, StatusError, status.uppercase())
        else -> Triple(StatusWarningBg, StatusWarning, status.replace("_", " ").uppercase())
    }
    Surface(color = bg, shape = RoundedCornerShape(99.dp)) {
        Text(
            text = label,
            color = fg,
            style = MaterialTheme.typography.labelSmall,
            fontWeight = FontWeight.Bold,
            modifier = Modifier.padding(horizontal = 10.dp, vertical = 4.dp)
        )
    }
}

@Composable
fun MemberTransactionHistoryScreen(
    engine: SkyzzEngine,
    onSelectTransaction: (String) -> Unit
) {
    val scope = rememberCoroutineScope()
    var query by remember { mutableStateOf("") }
    var selectedStatus by remember { mutableStateOf("") }
    var selectedMode by remember { mutableStateOf("") }
    var items by remember { mutableStateOf<List<TransactionItem>>(emptyList()) }
    var loading by remember { mutableStateOf(true) }
    var errorMsg by remember { mutableStateOf<String?>(null) }

    fun load() {
        scope.launch {
            loading = true
            val (list, err) = engine.fetchTransactions(selectedStatus, selectedMode, query)
            items = list
            errorMsg = err
            loading = false
        }
    }

    LaunchedEffect(selectedStatus, selectedMode) { load() }

    Column(modifier = Modifier.fillMaxSize().padding(horizontal = 16.dp)) {
        Spacer(Modifier.height(10.dp))
        OutlinedTextField(
            value = query,
            onValueChange = { query = it },
            placeholder = { Text("Cari Ref ID, produk, atau nomor tujuan...") },
            leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null) },
            trailingIcon = {
                IconButton(onClick = { load() }, modifier = Modifier.testTag("history_search_btn")) {
                    Icon(Icons.Rounded.Refresh, contentDescription = "Muat Ulang")
                }
            },
            singleLine = true,
            shape = RoundedCornerShape(14.dp),
            modifier = Modifier.fillMaxWidth().testTag("history_search_input")
        )
        Spacer(Modifier.height(8.dp))

        val statuses = listOf(
            "" to "Semua", "success" to "Sukses", "pending" to "Pending",
            "processing" to "Proses", "waiting_payment" to "Belum Bayar",
            "failed" to "Gagal", "refunded" to "Refund"
        )
        Row(
            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            statuses.forEach { (k, label) ->
                FilterChip(
                    selected = selectedStatus == k,
                    onClick = { selectedStatus = k },
                    label = { Text(label) }
                )
            }
        }
        Row(
            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            listOf("" to "Semua Mode", "manual" to "Mode Manual", "auto" to "Mode Auto").forEach { (m, label) ->
                FilterChip(
                    selected = selectedMode == m,
                    onClick = { selectedMode = m },
                    label = { Text(label) }
                )
            }
        }
        Spacer(Modifier.height(8.dp))

        when {
            loading -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
            errorMsg != null -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                    Text(errorMsg!!, color = MaterialTheme.colorScheme.error)
                    Spacer(Modifier.height(8.dp))
                    Button(onClick = { load() }) { Text("Coba Lagi") }
                }
            }
            items.isEmpty() -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                Text("Belum ada riwayat transaksi.", color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            else -> LazyColumn(
                contentPadding = PaddingValues(bottom = 24.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                items(items, key = { it.refId }) { trx ->
                    Card(
                        shape = RoundedCornerShape(16.dp),
                        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
                        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp),
                        modifier = Modifier
                            .fillMaxWidth()
                            .clickable { onSelectTransaction(trx.refId) }
                            .testTag("trx_card_${trx.refId}")
                    ) {
                        Column(Modifier.padding(14.dp)) {
                            Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                Text(
                                    trx.productName,
                                    style = MaterialTheme.typography.titleSmall,
                                    fontWeight = FontWeight.Bold,
                                    maxLines = 1,
                                    overflow = TextOverflow.Ellipsis,
                                    modifier = Modifier.weight(1f)
                                )
                                StatusPill(trx.status)
                            }
                            Spacer(Modifier.height(4.dp))
                            Text(
                                "${trx.destination} • ${trx.refId}",
                                style = MaterialTheme.typography.bodySmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                            Spacer(Modifier.height(8.dp))
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                                Text(
                                    SkyzzFormatters.formatIdr(trx.totalAmount),
                                    style = MaterialTheme.typography.titleMedium,
                                    fontWeight = FontWeight.ExtraBold,
                                    color = MaterialTheme.colorScheme.primary
                                )
                                Text(
                                    "${trx.processingMode.uppercase()} • ${trx.createdAt}",
                                    style = MaterialTheme.typography.labelSmall,
                                    color = MaterialTheme.colorScheme.onSurfaceVariant
                                )
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun TransactionDetailScreen(
    engine: SkyzzEngine,
    refId: String,
    onCopy: (String) -> Unit,
    onUploadProof: (String) -> Unit,
    onOpenReceipt: (ReceiptPayload) -> Unit,
    onBuyAgain: (String) -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var detail by remember { mutableStateOf<TransactionDetailData?>(null) }
    var loading by remember { mutableStateOf(true) }
    var busy by remember { mutableStateOf(false) }

    fun load() {
        scope.launch {
            loading = true
            val (d, err) = engine.fetchTransactionDetail(refId)
            detail = d
            if (err != null) Toast.makeText(context, err, Toast.LENGTH_SHORT).show()
            loading = false
        }
    }

    LaunchedEffect(refId) { load() }

    if (loading) {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
        return
    }
    val d = detail ?: run {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
            Button(onClick = { load() }) { Text("Muat Ulang Detail") }
        }
        return
    }
    val t = d.item

    Column(
        modifier = Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState())
            .padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Card(shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(18.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                StatusPill(t.status)
                Spacer(Modifier.height(8.dp))
                Text(SkyzzFormatters.formatIdr(t.totalAmount), style = MaterialTheme.typography.headlineMedium, fontWeight = FontWeight.ExtraBold)
                Text(t.productName, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                if (t.serialNumber.isNotBlank()) {
                    Spacer(Modifier.height(10.dp))
                    Surface(
                        color = MaterialTheme.colorScheme.primaryContainer,
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.fillMaxWidth().clickable { onCopy(t.serialNumber) }
                    ) {
                        Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text("SN / Token", style = MaterialTheme.typography.labelSmall)
                                Text(t.serialNumber, fontWeight = FontWeight.Bold)
                            }
                            Icon(Icons.Rounded.ContentCopy, contentDescription = "Salin SN")
                        }
                    }
                }
            }
        }

        Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                DetailRow("Referensi", t.refId)
                DetailRow("Tujuan", t.destination)
                DetailRow("Pembayaran", t.paymentMethodCode.uppercase())
                DetailRow("Mode Proses", t.processingMode.uppercase())
                DetailRow("Harga", SkyzzFormatters.formatIdr(t.sellingPrice))
                if (t.discountAmount > 0) DetailRow("Diskon", "-${SkyzzFormatters.formatIdr(t.discountAmount)}")
                if (t.adminFee > 0) DetailRow("Biaya Admin", SkyzzFormatters.formatIdr(t.adminFee))
                DetailRow("Waktu", t.createdAt)
                if (t.customerMessage.isNotBlank()) DetailRow("Keterangan", t.customerMessage)
            }
        }

        // Conditional Dynamic Action Buttons
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (d.canPrintReceipt) {
                Button(
                    enabled = !busy,
                    onClick = {
                        scope.launch {
                            busy = true
                            val (rcp, err) = engine.fetchTransactionReceipt(t.refId)
                            busy = false
                            if (rcp != null) onOpenReceipt(rcp)
                            else Toast.makeText(context, err ?: "Struk belum tersedia", Toast.LENGTH_SHORT).show()
                        }
                    },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 50.dp).testTag("trx_open_receipt_btn")
                ) {
                    Icon(Icons.Rounded.ReceiptLong, contentDescription = null)
                    Spacer(Modifier.width(8.dp))
                    Text("Lihat, Cetak & Bagikan Struk", fontWeight = FontWeight.Bold)
                }
            }
            if (d.canUploadProof) {
                Button(
                    onClick = { onUploadProof(t.refId) },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 50.dp).testTag("trx_upload_proof_btn")
                ) {
                    Icon(Icons.Rounded.UploadFile, contentDescription = null)
                    Spacer(Modifier.width(8.dp))
                    Text("Upload Bukti Pembayaran")
                }
            }
            if (d.canCancel) {
                OutlinedButton(
                    enabled = !busy,
                    colors = ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.error),
                    onClick = {
                        scope.launch {
                            busy = true
                            val (ok, msg) = engine.cancelTransaction(t.refId)
                            busy = false
                            Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                            if (ok) load()
                        }
                    },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("trx_cancel_btn")
                ) {
                    Icon(Icons.Rounded.Cancel, contentDescription = null)
                    Spacer(Modifier.width(8.dp))
                    Text("Batalkan Transaksi")
                }
            }
            if (d.canBuyAgain) {
                OutlinedButton(
                    onClick = { onBuyAgain(t.productCode) },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp)
                ) {
                    Text("Beli Lagi")
                }
            }
        }

        if (d.logs.isNotEmpty()) {
            TimelineCard(title = "Riwayat Status Transaksi", logs = d.logs)
        }
    }
}

@Composable
fun MemberTopupHistoryScreen(
    engine: SkyzzEngine,
    onSelectTopup: (String) -> Unit
) {
    val scope = rememberCoroutineScope()
    var status by remember { mutableStateOf("") }
    var items by remember { mutableStateOf<List<TopupItem>>(emptyList()) }
    var loading by remember { mutableStateOf(true) }

    fun load() {
        scope.launch {
            loading = true
            val (list, _) = engine.fetchTopups(status)
            items = list
            loading = false
        }
    }

    LaunchedEffect(status) { load() }

    Column(Modifier.fillMaxSize().padding(horizontal = 16.dp)) {
        Spacer(Modifier.height(10.dp))
        Row(
            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            listOf("" to "Semua", "approved" to "Berhasil", "pending" to "Pending", "waiting_confirmation" to "Menunggu Verifikasi", "rejected" to "Ditolak").forEach { (k, lbl) ->
                FilterChip(selected = status == k, onClick = { status = k }, label = { Text(lbl) })
            }
        }
        Spacer(Modifier.height(8.dp))
        if (loading) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
        } else if (items.isEmpty()) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                Text("Belum ada riwayat top up saldo.", color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        } else {
            LazyColumn(verticalArrangement = Arrangement.spacedBy(10.dp), contentPadding = PaddingValues(bottom = 24.dp)) {
                items(items, key = { it.topupCode }) { tp ->
                    Card(
                        shape = RoundedCornerShape(16.dp),
                        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
                        modifier = Modifier.fillMaxWidth().clickable { onSelectTopup(tp.topupCode) }
                    ) {
                        Column(Modifier.padding(14.dp)) {
                            Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                Text(tp.topupCode, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                                StatusPill(tp.status)
                            }
                            Spacer(Modifier.height(6.dp))
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text(SkyzzFormatters.formatIdr(tp.amount), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = MaterialTheme.colorScheme.primary)
                                Text("${tp.paymentMethodCode.uppercase()} • ${tp.processingMode.uppercase()}", style = MaterialTheme.typography.labelSmall)
                            }
                            Text(tp.createdAt, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun TopupDetailScreen(
    engine: SkyzzEngine,
    topupCode: String,
    onCopy: (String) -> Unit,
    onUploadProof: (String) -> Unit,
    onOpenReceipt: (ReceiptPayload) -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var detail by remember { mutableStateOf<TopupDetailData?>(null) }
    var loading by remember { mutableStateOf(true) }

    LaunchedEffect(topupCode) {
        loading = true
        val (d, err) = engine.fetchTopupDetail(topupCode)
        detail = d
        if (err != null) Toast.makeText(context, err, Toast.LENGTH_SHORT).show()
        loading = false
    }

    if (loading) {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
        return
    }
    val d = detail ?: return
    val tp = d.item

    Column(
        modifier = Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Card(shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(18.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                StatusPill(tp.status)
                Spacer(Modifier.height(8.dp))
                Text(SkyzzFormatters.formatIdr(tp.totalPay), style = MaterialTheme.typography.headlineMedium, fontWeight = FontWeight.ExtraBold)
                Text("Total Transfer (Termasuk Kode Unik)", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Spacer(Modifier.height(8.dp))
                OutlinedButton(onClick = { onCopy(tp.totalPay.toString()) }) {
                    Icon(Icons.Rounded.ContentCopy, contentDescription = null, modifier = Modifier.size(16.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Salin Nominal")
                }
            }
        }
        Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                DetailRow("Kode Top Up", tp.topupCode)
                DetailRow("Saldo Masuk", SkyzzFormatters.formatIdr(tp.amount))
                DetailRow("Kode Unik", tp.uniqueCode.toString())
                DetailRow("Metode", tp.paymentMethodCode.uppercase())
                DetailRow("Mode", tp.processingMode.uppercase())
                DetailRow("Waktu", tp.createdAt)
                if (tp.adminNote.isNotBlank()) DetailRow("Catatan Admin", tp.adminNote)
            }
        }
        if (d.canPrintReceipt) {
            Button(
                onClick = {
                    scope.launch {
                        val (rcp, err) = engine.fetchTopupReceipt(tp.topupCode)
                        if (rcp != null) onOpenReceipt(rcp)
                        else Toast.makeText(context, err ?: "Struk belum tersedia", Toast.LENGTH_SHORT).show()
                    }
                },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 50.dp)
            ) {
                Icon(Icons.Rounded.ReceiptLong, contentDescription = null)
                Spacer(Modifier.width(8.dp))
                Text("Lihat, Cetak & Bagikan Struk Top Up", fontWeight = FontWeight.Bold)
            }
        }
        if (d.canUploadProof) {
            Button(
                onClick = { onUploadProof(tp.topupCode) },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 50.dp)
            ) {
                Icon(Icons.Rounded.UploadFile, contentDescription = null)
                Spacer(Modifier.width(8.dp))
                Text("Upload Bukti Transfer")
            }
        }
        if (d.logs.isNotEmpty()) {
            TimelineCard(title = "Riwayat Status Top Up", logs = d.logs)
        }
    }
}

@Composable
fun ReceiptPreviewScreen(
    engine: SkyzzEngine,
    receipt: ReceiptPayload,
    onOpenPrinterSettings: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val previewBitmap: Bitmap = remember(receipt) { ReceiptManager.renderReceiptBitmap(context, receipt) }
    val hasBluetooth = remember { BluetoothPrinterManager.isBluetoothHardwareSupported(context) }
    var busy by remember { mutableStateOf(false) }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState())
            .padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Surface(
            shape = RoundedCornerShape(20.dp),
            shadowElevation = 4.dp,
            color = Color.White,
            modifier = Modifier.fillMaxWidth()
        ) {
            Image(
                bitmap = previewBitmap.asImageBitmap(),
                contentDescription = "Preview Struk ${receipt.receiptId}",
                contentScale = ContentScale.FillWidth,
                modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp))
            )
        }

        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            Button(
                enabled = !busy,
                onClick = {
                    val (_, msg) = ReceiptManager.printViaAndroidPrintManager(context, receipt)
                    Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.weight(1f).defaultMinSize(minHeight = 50.dp).testTag("receipt_print_android_btn")
            ) {
                Icon(Icons.Rounded.Print, contentDescription = null)
                Spacer(Modifier.width(6.dp))
                Text("Cetak")
            }
            Button(
                enabled = !busy,
                onClick = {
                    scope.launch {
                        busy = true
                        val (_, msg) = ReceiptManager.savePdfToDownloads(context, receipt)
                        busy = false
                        Toast.makeText(context, msg, Toast.LENGTH_LONG).show()
                    }
                },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.weight(1f).defaultMinSize(minHeight = 50.dp).testTag("receipt_save_pdf_btn")
            ) {
                Icon(Icons.Rounded.PictureAsPdf, contentDescription = null)
                Spacer(Modifier.width(6.dp))
                Text("Simpan PDF")
            }
        }

        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            OutlinedButton(
                enabled = !busy,
                onClick = {
                    scope.launch {
                        busy = true
                        val (_, msg) = ReceiptManager.savePngToGallery(context, receipt)
                        busy = false
                        Toast.makeText(context, msg, Toast.LENGTH_LONG).show()
                    }
                },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.weight(1f).defaultMinSize(minHeight = 48.dp).testTag("receipt_save_png_btn")
            ) {
                Icon(Icons.Rounded.Download, contentDescription = null)
                Spacer(Modifier.width(6.dp))
                Text("Simpan PNG")
            }
            OutlinedButton(
                enabled = !busy,
                onClick = {
                    scope.launch {
                        busy = true
                        val (_, msg) = ReceiptManager.shareReceiptFile(context, receipt, asPdf = true)
                        busy = false
                        Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                    }
                },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.weight(1f).defaultMinSize(minHeight = 48.dp).testTag("receipt_share_pdf_btn")
            ) {
                Icon(Icons.Rounded.Share, contentDescription = null)
                Spacer(Modifier.width(6.dp))
                Text("Share PDF")
            }
        }

        OutlinedButton(
            enabled = !busy,
            onClick = {
                scope.launch {
                    busy = true
                    val (_, msg) = ReceiptManager.shareReceiptFile(context, receipt, asPdf = false)
                    busy = false
                    Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                }
            },
            shape = RoundedCornerShape(14.dp),
            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp)
        ) {
            Icon(Icons.Rounded.Image, contentDescription = null)
            Spacer(Modifier.width(6.dp))
            Text("Bagikan Gambar PNG")
        }

        if (hasBluetooth) {
            val savedAddr = engine.getPreferredPrinterAddress()
            val savedName = engine.getPreferredPrinterName()
            val paperMm = engine.getPreferredPaperWidth()
            Button(
                enabled = !busy,
                colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.secondary),
                onClick = {
                    if (savedAddr.isBlank()) {
                        onOpenPrinterSettings()
                    } else {
                        scope.launch {
                            busy = true
                            val (_, msg) = BluetoothPrinterManager.printReceipt(context, savedAddr, receipt, paperMm)
                            busy = false
                            Toast.makeText(context, msg, Toast.LENGTH_LONG).show()
                        }
                    }
                },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 52.dp).testTag("receipt_bt_print_btn")
            ) {
                Icon(Icons.Rounded.Bluetooth, contentDescription = null)
                Spacer(Modifier.width(8.dp))
                Text(
                    if (savedAddr.isBlank()) "Pilih Printer Thermal Bluetooth"
                    else "Cetak Thermal ($savedName • ${paperMm}mm)",
                    fontWeight = FontWeight.Bold
                )
            }
        }
    }
}

@Composable
private fun DetailRow(label: String, value: String) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
        Text(label, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Spacer(Modifier.width(12.dp))
        Text(value, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold)
    }
}

@Composable
private fun TimelineCard(title: String, logs: List<StatusTimelineItem>) {
    Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(title, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
            logs.forEachIndexed { idx, log ->
                if (idx > 0) HorizontalDivider()
                Column {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Text(log.statusTo.replace("_", " ").uppercase(), style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.primary)
                        Text(log.createdAt, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    if (log.note.isNotBlank()) {
                        Text(log.note, style = MaterialTheme.typography.bodySmall)
                    }
                }
            }
        }
    }
}

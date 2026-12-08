package com.example.ui

import android.graphics.Bitmap
import android.graphics.BitmapFactory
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
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Bluetooth
import androidx.compose.material.icons.rounded.Cancel
import androidx.compose.material.icons.rounded.ContentCopy
import androidx.compose.material.icons.rounded.DeleteOutline
import androidx.compose.material.icons.rounded.Download
import androidx.compose.material.icons.rounded.Edit
import androidx.compose.material.icons.rounded.Image
import androidx.compose.material.icons.rounded.PictureAsPdf
import androidx.compose.material.icons.rounded.Print
import androidx.compose.material.icons.rounded.ReceiptLong
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.Share
import androidx.compose.material.icons.rounded.Storefront
import androidx.compose.material.icons.rounded.UploadFile
import androidx.compose.material3.AlertDialog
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
import androidx.compose.material3.TextButton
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
import androidx.compose.ui.text.input.KeyboardType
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
import java.io.File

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
            placeholder = { Text("Cari Ref ID, produk, tujuan...") },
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
                        onClick = { onSelectTransaction(trx.refId) },
                        modifier = Modifier
                            .fillMaxWidth()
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
                                    "Detail & Cetak ›",
                                    style = MaterialTheme.typography.labelMedium,
                                    fontWeight = FontWeight.Bold,
                                    color = MaterialTheme.colorScheme.primary
                                )
                            }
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

@Composable
fun TransactionDetailScreen(
    engine: SkyzzEngine,
    refId: String,
    resellerLogoVersion: Int = 0,
    onCopy: (String) -> Unit,
    onUploadProof: (String) -> Unit,
    onPickResellerLogo: () -> Unit = {},
    onOpenReceipt: (ReceiptPayload) -> Unit,
    onBuyAgain: (String) -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var detail by remember { mutableStateOf<TransactionDetailData?>(null) }
    var loading by remember { mutableStateOf(true) }
    var busy by remember { mutableStateOf(false) }
    var showResellerEditor by remember { mutableStateOf(false) }
    var customSellPrice by remember(refId) { mutableStateOf(engine.getResellerPriceForReceipt(refId)) }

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
    val rPrefs = remember(showResellerEditor, resellerLogoVersion) { engine.getResellerReceiptPrefs() }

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
                DetailRow("Harga Server", SkyzzFormatters.formatIdr(t.sellingPrice))
                if (t.discountAmount > 0) DetailRow("Diskon", "-${SkyzzFormatters.formatIdr(t.discountAmount)}")
                if (t.adminFee > 0) DetailRow("Biaya Admin", SkyzzFormatters.formatIdr(t.adminFee))
                DetailRow("Waktu", t.createdAt)
                if (t.customerMessage.isNotBlank()) DetailRow("Keterangan", t.customerMessage)
            }
        }

        // Reseller Struk Customization Card (editable price, store name, logo, footer)
        Card(
            shape = RoundedCornerShape(18.dp),
            colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.secondaryContainer.copy(alpha = 0.55f))
        ) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Rounded.Storefront, contentDescription = null, tint = MaterialTheme.colorScheme.primary)
                    Spacer(Modifier.width(8.dp))
                    Text("Pengaturan Struk Reseller", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                    TextButton(onClick = { showResellerEditor = true }, modifier = Modifier.testTag("trx_reseller_edit_btn")) {
                        Icon(Icons.Rounded.Edit, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(4.dp))
                        Text("Ubah")
                    }
                }
                DetailRow("Nama Toko Struk", rPrefs.storeName.ifBlank { "Default Server" })
                DetailRow("Harga Jual Cetak", if (customSellPrice > 0L) SkyzzFormatters.formatIdr(customSellPrice) else "Default (${SkyzzFormatters.formatIdr(t.totalAmount)})")
                if (customSellPrice > t.totalAmount) {
                    DetailRow("Estimasi Laba", SkyzzFormatters.formatIdr(customSellPrice - t.totalAmount))
                }
                DetailRow("Logo Struk", if (rPrefs.logoPath.isNotBlank() && File(rPrefs.logoPath).exists()) "Logo Toko Kustom" else "Logo Default")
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
                            if (rcp != null) {
                                onOpenReceipt(engine.applyResellerOverrides(rcp, if (customSellPrice > 0L) customSellPrice else null))
                            } else {
                                Toast.makeText(context, err ?: "Struk belum tersedia", Toast.LENGTH_SHORT).show()
                            }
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

    if (showResellerEditor) {
        ResellerReceiptEditorDialog(
            engine = engine,
            receiptId = t.refId,
            baseAmount = t.totalAmount,
            resellerLogoVersion = resellerLogoVersion,
            onPickLogo = onPickResellerLogo,
            onDismiss = { showResellerEditor = false },
            onSaved = { newPrice ->
                customSellPrice = newPrice
                showResellerEditor = false
                Toast.makeText(context, "Kustomisasi struk reseller disimpan", Toast.LENGTH_SHORT).show()
            }
        )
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
                        onClick = { onSelectTopup(tp.topupCode) },
                        modifier = Modifier.fillMaxWidth()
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
    var busy by remember { mutableStateOf(false) }
    var showCancelDialog by remember { mutableStateOf(false) }

    fun load() {
        scope.launch {
            loading = true
            val (d, err) = engine.fetchTopupDetail(topupCode)
            detail = d
            if (err != null) Toast.makeText(context, err, Toast.LENGTH_SHORT).show()
            loading = false
        }
    }

    LaunchedEffect(topupCode) { load() }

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
                enabled = !busy,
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
                enabled = !busy,
                onClick = { onUploadProof(tp.topupCode) },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 50.dp)
            ) {
                Icon(Icons.Rounded.UploadFile, contentDescription = null)
                Spacer(Modifier.width(8.dp))
                Text("Upload Bukti Transfer")
            }
        }
        if (d.canCancel) {
            OutlinedButton(
                enabled = !busy,
                colors = ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.error),
                onClick = { showCancelDialog = true },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("topup_cancel_btn")
            ) {
                Icon(Icons.Rounded.Cancel, contentDescription = null)
                Spacer(Modifier.width(8.dp))
                Text("Batalkan Top Up")
            }
        }
        if (d.logs.isNotEmpty()) {
            TimelineCard(title = "Riwayat Status Top Up", logs = d.logs)
        }
    }

    if (showCancelDialog) {
        AlertDialog(
            onDismissRequest = { showCancelDialog = false },
            title = { Text("Batalkan Top Up?", fontWeight = FontWeight.Bold) },
            text = { Text("Top Up ${tp.topupCode} akan dibatalkan sehingga Anda dapat membuat permintaan top up baru.") },
            confirmButton = {
                Button(
                    colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error),
                    onClick = {
                        showCancelDialog = false
                        scope.launch {
                            busy = true
                            val (ok, msg) = engine.cancelManualTopup(tp.topupCode)
                            busy = false
                            Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                            if (ok) load()
                        }
                    },
                    modifier = Modifier.testTag("topup_cancel_confirm_btn")
                ) { Text("Ya, Batalkan") }
            },
            dismissButton = {
                TextButton(onClick = { showCancelDialog = false }) { Text("Kembali") }
            }
        )
    }
}

@Composable
fun ReceiptPreviewScreen(
    engine: SkyzzEngine,
    receipt: ReceiptPayload,
    resellerLogoVersion: Int = 0,
    onPickResellerLogo: () -> Unit = {},
    onOpenPrinterSettings: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var activeReceipt by remember(receipt) { mutableStateOf(engine.applyResellerOverrides(receipt)) }
    var showEditor by remember { mutableStateOf(false) }

    LaunchedEffect(resellerLogoVersion) {
        activeReceipt = engine.applyResellerOverrides(receipt)
    }

    val previewBitmap: Bitmap = remember(activeReceipt) { ReceiptManager.renderReceiptBitmap(context, activeReceipt) }
    val hasBluetooth = remember { BluetoothPrinterManager.isBluetoothHardwareSupported(context) }
    var busy by remember { mutableStateOf(false) }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState())
            .padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        OutlinedButton(
            onClick = { showEditor = true },
            shape = RoundedCornerShape(14.dp),
            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("receipt_edit_reseller_btn")
        ) {
            Icon(Icons.Rounded.Edit, contentDescription = null)
            Spacer(Modifier.width(8.dp))
            Text("Ubah Harga Cetak, Logo & Nama Toko (Reseller)", fontWeight = FontWeight.Bold)
        }

        Surface(
            shape = RoundedCornerShape(20.dp),
            shadowElevation = 4.dp,
            color = Color.White,
            modifier = Modifier.fillMaxWidth()
        ) {
            Image(
                bitmap = previewBitmap.asImageBitmap(),
                contentDescription = "Preview Struk ${activeReceipt.receiptId}",
                contentScale = ContentScale.FillWidth,
                modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp))
            )
        }

        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            Button(
                enabled = !busy,
                onClick = {
                    val (_, msg) = ReceiptManager.printViaAndroidPrintManager(context, activeReceipt)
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
                        val (_, msg) = ReceiptManager.savePdfToDownloads(context, activeReceipt)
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
                        val (_, msg) = ReceiptManager.savePngToGallery(context, activeReceipt)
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
                        val (_, msg) = ReceiptManager.shareReceiptFile(context, activeReceipt, asPdf = true)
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
                    val (_, msg) = ReceiptManager.shareReceiptFile(context, activeReceipt, asPdf = false)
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
                            val (_, msg) = BluetoothPrinterManager.printReceipt(context, savedAddr, activeReceipt, paperMm)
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

    if (showEditor) {
        ResellerReceiptEditorDialog(
            engine = engine,
            receiptId = receipt.receiptId,
            baseAmount = receipt.baseAmount,
            resellerLogoVersion = resellerLogoVersion,
            onPickLogo = onPickResellerLogo,
            onDismiss = { showEditor = false },
            onSaved = { newPrice ->
                activeReceipt = engine.applyResellerOverrides(receipt, if (newPrice > 0L) newPrice else null)
                showEditor = false
                Toast.makeText(context, "Preview struk diperbarui", Toast.LENGTH_SHORT).show()
            }
        )
    }
}

@Composable
private fun ResellerReceiptEditorDialog(
    engine: SkyzzEngine,
    receiptId: String,
    baseAmount: Long,
    resellerLogoVersion: Int,
    onPickLogo: () -> Unit,
    onDismiss: () -> Unit,
    onSaved: (Long) -> Unit
) {
    val context = LocalContext.current
    val initialPrefs = remember { engine.getResellerReceiptPrefs() }
    val initialPrice = remember(receiptId) { engine.getResellerPriceForReceipt(receiptId) }
    var storeName by remember { mutableStateOf(initialPrefs.storeName) }
    var footer by remember { mutableStateOf(initialPrefs.footer) }
    var supportText by remember { mutableStateOf(initialPrefs.supportText) }
    var sellPriceInput by remember { mutableStateOf(if (initialPrice > 0L) initialPrice.toString() else if (baseAmount > 0L) baseAmount.toString() else "") }
    var logoPath by remember(resellerLogoVersion) { mutableStateOf(engine.getResellerReceiptPrefs().logoPath) }

    val logoBmp = remember(logoPath, resellerLogoVersion) {
        if (logoPath.isNotBlank() && File(logoPath).exists()) BitmapFactory.decodeFile(logoPath) else null
    }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Kustom Struk Reseller", fontWeight = FontWeight.Bold) },
        text = {
            Column(
                modifier = Modifier.verticalScroll(rememberScrollState()),
                verticalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                OutlinedTextField(
                    value = sellPriceInput,
                    onValueChange = { v -> sellPriceInput = v.filter(Char::isDigit) },
                    label = { Text("Harga Jual Cetak (Rp)") },
                    supportingText = {
                        if (baseAmount > 0L) {
                            val parsed = sellPriceInput.toLongOrNull() ?: 0L
                            val profit = parsed - baseAmount
                            Text("Modal: ${SkyzzFormatters.formatIdr(baseAmount)}" + if (profit > 0L) " • Laba: ${SkyzzFormatters.formatIdr(profit)}" else "")
                        }
                    },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth().testTag("reseller_sell_price_input")
                )
                OutlinedTextField(
                    value = storeName,
                    onValueChange = { storeName = it },
                    label = { Text("Nama Toko / Nama Aplikasi Struk") },
                    placeholder = { Text("Contoh: JAYA CELL PULSA") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth().testTag("reseller_store_name_input")
                )
                OutlinedTextField(
                    value = supportText,
                    onValueChange = { supportText = it },
                    label = { Text("Nomor CS / Kontak Toko") },
                    placeholder = { Text("WA: 0812xxxx") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = footer,
                    onValueChange = { footer = it },
                    label = { Text("Catatan Footer Struk") },
                    placeholder = { Text("Terima kasih telah berbelanja...") },
                    maxLines = 2,
                    modifier = Modifier.fillMaxWidth()
                )

                Text("Logo Toko (Struk)", style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.SemiBold)
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    if (logoBmp != null) {
                        Image(
                            bitmap = logoBmp.asImageBitmap(),
                            contentDescription = "Logo Toko",
                            contentScale = ContentScale.Fit,
                            modifier = Modifier.size(56.dp).clip(RoundedCornerShape(10.dp)).background(Color.White)
                        )
                    }
                    OutlinedButton(onClick = onPickLogo, modifier = Modifier.weight(1f).testTag("reseller_pick_logo_btn")) {
                        Icon(Icons.Rounded.Image, contentDescription = null, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(6.dp))
                        Text(if (logoBmp == null) "Pilih Logo" else "Ganti Logo")
                    }
                    if (logoBmp != null) {
                        IconButton(onClick = {
                            engine.clearResellerLogo()
                            logoPath = ""
                            Toast.makeText(context, "Logo dikembalikan ke default", Toast.LENGTH_SHORT).show()
                        }) {
                            Icon(Icons.Rounded.DeleteOutline, contentDescription = "Hapus Logo", tint = MaterialTheme.colorScheme.error)
                        }
                    }
                }
            }
        },
        confirmButton = {
            Button(
                onClick = {
                    val price = sellPriceInput.toLongOrNull() ?: 0L
                    engine.saveResellerReceiptPrefs(storeName, footer, supportText)
                    engine.saveResellerPriceForReceipt(receiptId, price)
                    onSaved(price)
                },
                modifier = Modifier.testTag("reseller_save_btn")
            ) {
                Text("Simpan Struk")
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) { Text("Batal") }
        }
    )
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

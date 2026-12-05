package com.example.ui.screens

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AddCircle
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.QrCode2
import androidx.compose.material.icons.filled.ReceiptLong
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalClipboardManager
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.example.R
import com.example.data.local.LocalTransactionEntity
import com.example.ui.SkyzzRoute
import com.example.ui.SkyzzUiState
import com.example.ui.components.StatusPill
import com.example.ui.components.formatRupiah
import com.example.ui.theme.JetBrainsMono
import com.example.ui.theme.SkyzzBlue
import com.example.ui.theme.SkyzzCobalt
import com.example.ui.theme.SkyzzOrange
import com.example.ui.theme.StatusError
import com.example.ui.theme.StatusSuccess
import com.example.ui.theme.StatusWarning

@Composable
fun HistoryScreen(
    state: SkyzzUiState,
    onShowMessage: (String) -> Unit
) {
    var selectedFilter by remember { mutableStateOf("all") }
    var selectedTx by remember { mutableStateOf<LocalTransactionEntity?>(null) }
    val clipboard = LocalClipboardManager.current

    val filters = listOf(
        "all" to "Semua",
        "success" to "Sukses",
        "waiting_payment" to "Menunggu",
        "pending" to "Diproses",
        "failed" to "Gagal"
    )
    val itemsList = remember(state.transactions, selectedFilter) {
        if (selectedFilter == "all") state.transactions
        else state.transactions.filter { it.status == selectedFilter }
    }

    selectedTx?.let { tx ->
        AlertDialog(
            onDismissRequest = { selectedTx = null },
            title = { Text("Detail Transaksi ${tx.refId}") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Text("Produk: ${tx.productName}", fontWeight = FontWeight.Bold)
                    Text("Tujuan: ${tx.destination}")
                    Text("Metode: ${tx.paymentMethodCode}")
                    Text("Total: ${formatRupiah(tx.totalAmount)}", fontWeight = FontWeight.Bold)
                    Text("Status: ${tx.status.uppercase()}")
                    if (!tx.serialNumber.isNullOrBlank()) {
                        Text("SN / Token: ${tx.serialNumber}", fontFamily = JetBrainsMono, color = StatusSuccess)
                    }
                    if (!tx.customerMessage.isNullOrBlank()) {
                        Text(tx.customerMessage, style = MaterialTheme.typography.bodyMedium)
                    }
                }
            },
            confirmButton = {
                if (!tx.serialNumber.isNullOrBlank()) {
                    TextButton(onClick = {
                        clipboard.setText(AnnotatedString(tx.serialNumber))
                        onShowMessage("SN / Token disalin ke clipboard")
                    }) { Text("Salin SN") }
                }
                TextButton(onClick = { selectedTx = null }) { Text("Tutup") }
            }
        )
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 110.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Text("Riwayat Transaksi", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
            Spacer(modifier = Modifier.height(8.dp))
            LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                items(filters) { (key, label) ->
                    FilterChip(
                        selected = selectedFilter == key,
                        onClick = { selectedFilter = key },
                        label = { Text(label) }
                    )
                }
            }
        }

        if (itemsList.isEmpty()) {
            item {
                Card(
                    modifier = Modifier.fillMaxWidth(),
                    shape = RoundedCornerShape(18.dp),
                    colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)
                ) {
                    Column(
                        modifier = Modifier.fillMaxWidth().padding(32.dp),
                        horizontalAlignment = Alignment.CenterHorizontally
                    ) {
                        Icon(Icons.Default.ReceiptLong, contentDescription = null, modifier = Modifier.size(48.dp), tint = MaterialTheme.colorScheme.primary)
                        Spacer(modifier = Modifier.height(10.dp))
                        Text("Belum ada transaksi", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                        Spacer(modifier = Modifier.height(4.dp))
                        Text(
                            "Transaksi pulsa, kuota, token PLN, atau top up game Anda akan muncul otomatis di sini.",
                            textAlign = TextAlign.Center,
                            style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                    }
                }
            }
        } else {
            items(itemsList, key = { it.refId }) { tx ->
                Card(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clickable { selectedTx = tx }
                        .testTag("history_item_${tx.refId}"),
                    shape = RoundedCornerShape(16.dp),
                    colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)
                ) {
                    Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Text(tx.productName, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                            StatusPill(tx.status)
                        }
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween
                        ) {
                            Text("${tx.destination} • ${tx.paymentMethodCode}", style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            Text(formatRupiah(tx.totalAmount), fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.primary)
                        }
                        if (!tx.serialNumber.isNullOrBlank()) {
                            Text("SN: ${tx.serialNumber}", fontFamily = JetBrainsMono, style = MaterialTheme.typography.labelSmall, color = StatusSuccess)
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun QrisScreen(
    state: SkyzzUiState,
    onNavigate: (SkyzzRoute) -> Unit,
    onShowMessage: (String) -> Unit
) {
    val qrisMethod = state.paymentMethods.find { it.code == "QRIS" }
    val clipboard = LocalClipboardManager.current

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 110.dp),
        verticalArrangement = Arrangement.spacedBy(16.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        item {
            Column(modifier = Modifier.fillMaxWidth()) {
                Text("QRIS Skyzz Pedia", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
                Text(
                    "Pembayaran & Top Up cepat menggunakan QRIS Nasional terverifikasi.",
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
        }

        item {
            Card(
                modifier = Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(24.dp),
                colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
                elevation = CardDefaults.cardElevation(defaultElevation = 3.dp)
            ) {
                Column(
                    modifier = Modifier.fillMaxWidth().padding(22.dp),
                    horizontalAlignment = Alignment.CenterHorizontally,
                    verticalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Image(
                            painter = painterResource(R.drawable.logo_skyzz_pedia),
                            contentDescription = "Logo Skyzz Pedia",
                            modifier = Modifier.size(34.dp).clip(RoundedCornerShape(8.dp))
                        )
                        Spacer(modifier = Modifier.width(8.dp))
                        Text(
                            text = qrisMethod?.accountName ?: "SKYZZ PEDIA MERCHANT",
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.Bold
                        )
                    }

                    // Stylized QR Code container
                    Box(
                        modifier = Modifier
                            .size(210.dp)
                            .clip(RoundedCornerShape(20.dp))
                            .background(Color.White)
                            .border(2.dp, SkyzzBlue, RoundedCornerShape(20.dp)),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(
                            imageVector = Icons.Default.QrCode2,
                            contentDescription = "Kode QRIS Skyzz Pedia",
                            tint = SkyzzCobalt,
                            modifier = Modifier.size(168.dp)
                        )
                    }

                    Text(
                        text = "NMID: ${qrisMethod?.accountNumber ?: "ID102600001234"}",
                        fontFamily = JetBrainsMono,
                        style = MaterialTheme.typography.labelLarge
                    )
                    Text(
                        text = qrisMethod?.instructions ?: "Scan melalui aplikasi bank atau e-wallet, lalu unggah bukti transfer pada menu Top Up.",
                        textAlign = TextAlign.Center,
                        style = MaterialTheme.typography.bodyMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )

                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        Button(
                            onClick = { onNavigate(SkyzzRoute.Topup(50000L, null)) },
                            colors = ButtonDefaults.buttonColors(containerColor = SkyzzOrange),
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier.weight(1f).testTag("qris_topup_btn")
                        ) {
                            Icon(Icons.Default.AddCircle, contentDescription = null, modifier = Modifier.size(18.dp))
                            Spacer(modifier = Modifier.width(6.dp))
                            Text("Top Up QRIS", fontWeight = FontWeight.Bold)
                        }
                        Button(
                            onClick = {
                                clipboard.setText(AnnotatedString(qrisMethod?.accountNumber ?: "ID102600001234"))
                                onShowMessage("NMID QRIS berhasil disalin")
                            },
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier.testTag("qris_copy_btn")
                        ) {
                            Icon(Icons.Default.ContentCopy, contentDescription = "Salin NMID", modifier = Modifier.size(18.dp))
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun RecapScreen(
    state: SkyzzUiState,
    onSelectPeriod: (String) -> Unit
) {
    val recap = state.recap
    val periods = listOf("today" to "Hari Ini", "month" to "Bulan Ini", "all" to "Semua")
    val successRatio = if (recap.totalCount > 0) recap.successCount.toFloat() / recap.totalCount.toFloat() else 0f

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 110.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp)
    ) {
        item {
            Text("Rekap Transaksi", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
            Spacer(modifier = Modifier.height(10.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                periods.forEach { (key, label) ->
                    FilterChip(
                        selected = state.recapPeriod == key,
                        onClick = { onSelectPeriod(key) },
                        label = { Text(label) }
                    )
                }
            }
        }

        item {
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .clip(RoundedCornerShape(20.dp))
                    .background(Brush.linearGradient(listOf(SkyzzBlue, SkyzzCobalt)))
                    .padding(20.dp)
            ) {
                Column {
                    Text("Total Belanja Sukses", color = Color.White.copy(alpha = 0.85f), style = MaterialTheme.typography.labelLarge)
                    Spacer(modifier = Modifier.height(4.dp))
                    Text(formatRupiah(recap.totalSpent), color = Color.White, fontSize = 28.sp, fontWeight = FontWeight.Bold)
                    Spacer(modifier = Modifier.height(12.dp))
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Text("Total Transaksi: ${recap.totalCount}", color = Color.White, style = MaterialTheme.typography.labelLarge)
                        Text("Tingkat Sukses: ${(successRatio * 100).toInt()}%", color = Color(0xFFFFD54F), style = MaterialTheme.typography.labelLarge)
                    }
                    Spacer(modifier = Modifier.height(8.dp))
                    LinearProgressIndicator(
                        progress = { successRatio },
                        color = SkyzzOrange,
                        trackColor = Color.White.copy(alpha = 0.25f),
                        modifier = Modifier.fillMaxWidth().height(8.dp).clip(RoundedCornerShape(99.dp))
                    )
                }
            }
        }

        item {
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                RecapStatTile("Sukses", recap.successCount.toString(), StatusSuccess, Modifier.weight(1f))
                RecapStatTile("Proses", recap.pendingCount.toString(), StatusWarning, Modifier.weight(1f))
                RecapStatTile("Gagal", recap.failedCount.toString(), StatusError, Modifier.weight(1f))
            }
        }

        item {
            Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                Row(
                    modifier = Modifier.fillMaxWidth().padding(16.dp),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Icon(Icons.Default.CheckCircle, contentDescription = null, tint = StatusSuccess)
                        Spacer(modifier = Modifier.width(10.dp))
                        Column {
                            Text("Saldo Dompet Saat Ini", style = MaterialTheme.typography.labelLarge)
                            Text(formatRupiah(recap.currentBalance), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                        }
                    }
                    Text("${recap.points} Poin", color = SkyzzOrange, fontWeight = FontWeight.Bold)
                }
            }
        }
    }
}

@Composable
private fun RecapStatTile(label: String, value: String, color: Color, modifier: Modifier = Modifier) {
    Card(
        modifier = modifier,
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)
    ) {
        Column(modifier = Modifier.padding(14.dp), horizontalAlignment = Alignment.CenterHorizontally) {
            Text(value, fontSize = 24.sp, fontWeight = FontWeight.Bold, color = color)
            Text(label, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

package com.example.ui.screens

import android.net.Uri
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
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
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.CloudUpload
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Search
import androidx.compose.material.icons.filled.Warning
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.example.data.model.ProductItem
import com.example.ui.SkyzzRoute
import com.example.ui.SkyzzUiState
import com.example.ui.components.PinLockOverlay
import com.example.ui.components.StatusPill
import com.example.ui.components.formatRupiah
import com.example.ui.theme.SkyzzOrange
import com.example.ui.theme.StatusSuccess
import com.example.ui.theme.StatusWarningBg

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CategoryProductsScreen(
    categoryId: Int,
    state: SkyzzUiState,
    onBack: () -> Unit,
    onSelectProduct: (ProductItem) -> Unit
) {
    BackHandler(onBack = onBack)
    val category = state.categories.find { it.id == categoryId }
    var search by remember { mutableStateOf("") }

    val filtered = remember(state.products, categoryId, search) {
        state.products.filter { p ->
            (categoryId == 0 || p.categoryId == categoryId) &&
                (search.isBlank() || p.name.contains(search, true) || p.code.contains(search, true))
        }
    }

    Column(modifier = Modifier.fillMaxSize()) {
        TopAppBar(
            title = { Text(category?.name ?: "Semua Produk") },
            navigationIcon = {
                IconButton(onClick = onBack) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali")
                }
            }
        )
        OutlinedTextField(
            value = search,
            onValueChange = { search = it },
            placeholder = { Text("Cari pulsa, kuota, PLN, game...") },
            leadingIcon = { Icon(Icons.Default.Search, contentDescription = null) },
            singleLine = true,
            shape = RoundedCornerShape(14.dp),
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp, vertical = 8.dp)
                .testTag("product_search_input")
        )
        LazyColumn(
            contentPadding = PaddingValues(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            items(filtered, key = { it.id }) { prod ->
                ProductRowCard(product = prod) { onSelectProduct(prod) }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CheckoutScreen(
    product: ProductItem,
    state: SkyzzUiState,
    onBack: () -> Unit,
    onVerifyTrxPin: (String) -> Boolean,
    onSubmitCheckout: (ProductItem, String, String) -> Unit,
    onGoToAutoTopup: (Long, String?) -> Unit,
    onGoToHistory: () -> Unit
) {
    BackHandler(onBack = onBack)
    val category = state.categories.find { it.id == product.categoryId }
    var destination by remember { mutableStateOf("") }
    var selectedPayment by remember {
        mutableStateOf(if (state.isLoggedIn) "SALDO" else "QRIS")
    }
    var askTrxPin by remember { mutableStateOf(false) }

    if (askTrxPin) {
        PinLockOverlay(
            title = "Konfirmasi PIN Transaksi",
            subtitle = "Masukkan 6 digit PIN Transaksi untuk memproses ${product.name}",
            biometricEnabled = state.session.biometricEnabled,
            allowCancel = true,
            onVerifyPin = { entered ->
                val ok = onVerifyTrxPin(entered)
                if (ok) {
                    askTrxPin = false
                    onSubmitCheckout(product, destination, selectedPayment)
                }
                ok
            },
            onBiometricSuccess = {
                askTrxPin = false
                onSubmitCheckout(product, destination, selectedPayment)
            },
            onCancel = { askTrxPin = false }
        )
        return
    }

    val result = state.lastCheckoutResult

    Column(modifier = Modifier.fillMaxSize()) {
        TopAppBar(
            title = { Text("Checkout Transaksi") },
            navigationIcon = {
                IconButton(onClick = onBack) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali")
                }
            }
        )

        LazyColumn(
            modifier = Modifier.fillMaxSize(),
            contentPadding = PaddingValues(16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp)
        ) {
            // Product summary
            item {
                Card(
                    shape = RoundedCornerShape(18.dp),
                    colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer)
                ) {
                    Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text(product.categoryName.ifBlank { "Produk Digital" }, style = MaterialTheme.typography.labelSmall)
                        Text(product.name, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                        Text(product.description, style = MaterialTheme.typography.bodyMedium)
                        Spacer(modifier = Modifier.height(6.dp))
                        Text(
                            formatRupiah(product.sellingPrice),
                            style = MaterialTheme.typography.headlineSmall,
                            color = MaterialTheme.colorScheme.primary,
                            fontWeight = FontWeight.Bold
                        )
                    }
                }
            }

            // Insufficient balance -> Auto Top Up Switch Prompt
            if (result != null && result.insufficientBalance) {
                item {
                    Card(
                        shape = RoundedCornerShape(18.dp),
                        colors = CardDefaults.cardColors(containerColor = StatusWarningBg)
                    ) {
                        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Icon(Icons.Default.Warning, contentDescription = null, tint = SkyzzOrange)
                                Spacer(modifier = Modifier.width(8.dp))
                                Text("Saldo Tidak Mencukupi", fontWeight = FontWeight.Bold)
                            }
                            Text(
                                "Saldo Anda: ${formatRupiah(result.currentBalance)}\nTotal Tagihan: ${formatRupiah(result.requiredAmount)}\nKekurangan: ${formatRupiah(result.shortfall)}",
                                style = MaterialTheme.typography.bodyMedium
                            )
                            Text(
                                "Lakukan Top Up sekarang. Saat Top Up di-ACC admin, transaksi ini akan langsung diproses otomatis!",
                                style = MaterialTheme.typography.bodyMedium
                            )
                            Button(
                                onClick = {
                                    val suggest = maxOf(10000L, result.shortfall)
                                    onGoToAutoTopup(suggest, result.linkedTransactionRef)
                                },
                                colors = ButtonDefaults.buttonColors(containerColor = SkyzzOrange),
                                modifier = Modifier.fillMaxWidth().testTag("checkout_auto_topup_btn")
                            ) {
                                Text("Top Up & Proses Otomatis")
                            }
                        }
                    }
                }
            } else if (result != null) {
                // Transaction Result / Receipt Card
                item {
                    Card(
                        shape = RoundedCornerShape(18.dp),
                        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)
                    ) {
                        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Icon(Icons.Default.CheckCircle, contentDescription = null, tint = StatusSuccess)
                                    Spacer(modifier = Modifier.width(8.dp))
                                    Text("Invoice ${result.refId}", fontWeight = FontWeight.Bold)
                                }
                                StatusPill(result.status)
                            }
                            Text("Tujuan: ${result.destination}", style = MaterialTheme.typography.bodyMedium)
                            Text("Total Bayar: ${formatRupiah(result.totalAmount)}", fontWeight = FontWeight.Bold)
                            if (!result.serialNumber.isNullOrBlank()) {
                                Text("SN / Token: ${result.serialNumber}", color = StatusSuccess, fontWeight = FontWeight.Bold)
                            }
                            if (!result.customerMessage.isNullOrBlank()) {
                                Text(result.customerMessage, style = MaterialTheme.typography.bodyMedium)
                            }
                            OutlinedButton(
                                onClick = onGoToHistory,
                                modifier = Modifier.fillMaxWidth().testTag("checkout_open_history_btn")
                            ) {
                                Text("Lihat Riwayat Transaksi")
                            }
                        }
                    }
                }
            }

            // Destination Input
            item {
                OutlinedTextField(
                    value = destination,
                    onValueChange = { destination = it },
                    label = { Text(category?.inputLabel ?: "Nomor Tujuan / ID Pelanggan") },
                    placeholder = { Text("Contoh: 081234567890") },
                    singleLine = true,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().testTag("checkout_destination_input")
                )
            }

            // Payment Method Selection
            item {
                Text("Metode Pembayaran", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            }

            items(state.paymentMethods, key = { it.code }) { pm ->
                val lockedForGuest = pm.requiresLogin && !state.isLoggedIn
                val selected = selectedPayment == pm.code
                Card(
                    modifier = Modifier
                        .fillMaxWidth()
                        .border(
                            width = if (selected) 2.dp else 1.dp,
                            color = if (selected) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outline,
                            shape = RoundedCornerShape(14.dp)
                        )
                        .clickable(enabled = !lockedForGuest) { selectedPayment = pm.code }
                        .testTag("pm_${pm.code}"),
                    shape = RoundedCornerShape(14.dp),
                    colors = CardDefaults.cardColors(
                        containerColor = if (lockedForGuest) MaterialTheme.colorScheme.surfaceVariant else MaterialTheme.colorScheme.surface
                    )
                ) {
                    Row(
                        modifier = Modifier.padding(12.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        RadioButton(
                            selected = selected,
                            onClick = { if (!lockedForGuest) selectedPayment = pm.code },
                            enabled = !lockedForGuest
                        )
                        Column(modifier = Modifier.weight(1f)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(pm.name, fontWeight = FontWeight.SemiBold)
                                if (lockedForGuest) {
                                    Spacer(modifier = Modifier.width(6.dp))
                                    Icon(Icons.Default.Lock, contentDescription = null, modifier = Modifier.size(14.dp))
                                }
                            }
                            Text(
                                text = if (lockedForGuest) "Khusus member login (Mode Tamu pilih QRIS/Transfer)"
                                else if (pm.code == "SALDO") "Saldo Anda: ${formatRupiah(state.member?.balance ?: 0)}"
                                else "Biaya Admin: ${formatRupiah(pm.adminFee)}",
                                style = MaterialTheme.typography.labelSmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        }
                    }
                }
            }

            // Submit Button
            item {
                Button(
                    onClick = {
                        if (destination.isBlank()) return@Button
                        if (selectedPayment == "SALDO" && state.session.trxPinHash.isNotBlank()) {
                            askTrxPin = true
                        } else {
                            onSubmitCheckout(product, destination, selectedPayment)
                        }
                    },
                    enabled = destination.isNotBlank() && !state.isLoading,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().height(52.dp).testTag("checkout_submit_btn")
                ) {
                    Text(
                        text = if (state.isLoading) "Memproses..." else "Bayar Sekarang • ${formatRupiah(product.sellingPrice)}",
                        fontWeight = FontWeight.Bold
                    )
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun TopupScreen(
    suggestedAmount: Long,
    linkedTrxRef: String?,
    state: SkyzzUiState,
    onBack: () -> Unit,
    onCreateTopup: (Long, String, String?) -> Unit,
    onUploadProof: (Long, Uri) -> Unit
) {
    BackHandler(onBack = onBack)
    var amountText by remember { mutableStateOf(suggestedAmount.toString()) }
    var selectedMethod by remember { mutableStateOf("QRIS") }
    var pickedProofUri by remember { mutableStateOf<Uri?>(null) }

    // Google Play Policy compliant zero-permission Android Photo Picker
    val photoPickerLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.PickVisualMedia()
    ) { uri ->
        if (uri != null) {
            pickedProofUri = uri
            state.activeTopup?.let { onUploadProof(it.id, uri) }
        }
    }

    val topupMethods = state.paymentMethods.filter { it.code != "SALDO" }
    val presets = listOf(25000L, 50000L, 100000L, 250000L, 500000L)

    Column(modifier = Modifier.fillMaxSize()) {
        TopAppBar(
            title = { Text("Top Up Saldo Skyzz Pedia") },
            navigationIcon = {
                IconButton(onClick = onBack) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali")
                }
            }
        )
        LazyColumn(
            contentPadding = PaddingValues(16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp)
        ) {
            if (!linkedTrxRef.isNullOrBlank()) {
                item {
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(14.dp))
                            .background(StatusWarningBg)
                            .padding(14.dp)
                    ) {
                        Text(
                            "Tertaut dengan transaksi $linkedTrxRef. Saat Top Up ini disetujui admin, transaksi akan diproses otomatis!",
                            style = MaterialTheme.typography.bodyMedium,
                            fontWeight = FontWeight.SemiBold
                        )
                    }
                }
            }

            item {
                OutlinedTextField(
                    value = amountText,
                    onValueChange = { amountText = it.filter { ch -> ch.isDigit() } },
                    label = { Text("Nominal Top Up (Rp)") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                    singleLine = true,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().testTag("topup_amount_input")
                )
            }

            item {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    presets.take(3).forEach { amt ->
                        FilterChip(
                            selected = amountText == amt.toString(),
                            onClick = { amountText = amt.toString() },
                            label = { Text("${amt / 1000}rb") },
                            modifier = Modifier.weight(1f)
                        )
                    }
                }
            }

            item {
                Text("Pilih Metode Transfer / QRIS", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            }

            items(topupMethods, key = { it.code }) { pm ->
                val selected = selectedMethod == pm.code
                Card(
                    modifier = Modifier
                        .fillMaxWidth()
                        .border(if (selected) 2.dp else 1.dp, if (selected) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outline, RoundedCornerShape(14.dp))
                        .clickable { selectedMethod = pm.code },
                    shape = RoundedCornerShape(14.dp)
                ) {
                    Row(modifier = Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
                        RadioButton(selected = selected, onClick = { selectedMethod = pm.code })
                        Column {
                            Text(pm.name, fontWeight = FontWeight.Bold)
                            Text(
                                "${pm.accountNumber ?: "QRIS"} • ${pm.accountName ?: "Skyzz Pedia"}",
                                style = MaterialTheme.typography.labelSmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        }
                    }
                }
            }

            item {
                Button(
                    onClick = {
                        val amt = amountText.toLongOrNull() ?: 0L
                        if (amt >= 5000L) onCreateTopup(amt, selectedMethod, linkedTrxRef)
                    },
                    enabled = !state.isLoading && (amountText.toLongOrNull() ?: 0L) >= 5000L,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().height(50.dp).testTag("topup_create_btn")
                ) {
                    Text("Buat Invoice Top Up", fontWeight = FontWeight.Bold)
                }
            }

            // Active Topup Invoice + Photo Picker Proof Upload
            state.activeTopup?.let { topup ->
                item {
                    Card(
                        shape = RoundedCornerShape(18.dp),
                        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer)
                    ) {
                        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Text("Kode: ${topup.topupCode}", fontWeight = FontWeight.Bold)
                                StatusPill(topup.status)
                            }
                            Text("Transfer tepat sejumlah:", style = MaterialTheme.typography.bodyMedium)
                            Text(
                                formatRupiah(topup.totalPay),
                                style = MaterialTheme.typography.headlineSmall,
                                color = MaterialTheme.colorScheme.primary,
                                fontWeight = FontWeight.Bold
                            )
                            Text("Termasuk kode unik: ${topup.uniqueCode} • Metode: ${topup.paymentMethodCode}", style = MaterialTheme.typography.labelSmall)
                            Button(
                                onClick = {
                                    photoPickerLauncher.launch(
                                        PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)
                                    )
                                },
                                colors = ButtonDefaults.buttonColors(containerColor = SkyzzOrange),
                                shape = RoundedCornerShape(12.dp),
                                modifier = Modifier.fillMaxWidth().testTag("topup_upload_proof_btn")
                            ) {
                                Icon(Icons.Default.CloudUpload, contentDescription = null)
                                Spacer(modifier = Modifier.width(8.dp))
                                Text(if (pickedProofUri != null) "Ganti Bukti Transfer (Photo Picker)" else "Unggah Bukti Transfer")
                            }
                        }
                    }
                }
            }
        }
    }
}

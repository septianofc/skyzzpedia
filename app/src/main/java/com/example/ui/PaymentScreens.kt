package com.example.ui

import android.widget.Toast
import androidx.compose.foundation.BorderStroke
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
import androidx.compose.material.icons.automirrored.rounded.OpenInNew
import androidx.compose.material.icons.rounded.AccountBalanceWallet
import androidx.compose.material.icons.rounded.Bolt
import androidx.compose.material.icons.rounded.Cancel
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.ContentCopy
import androidx.compose.material.icons.rounded.History
import androidx.compose.material.icons.rounded.HourglassTop
import androidx.compose.material.icons.rounded.Payment
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.WarningAmber
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.example.core.MotazrCreateOutcome
import com.example.core.MotazrDetailData
import com.example.core.MotazrInvoice
import com.example.core.PaymentGatewaysBundle
import com.example.core.PaymentMethodOption
import com.example.core.PaymentsOverviewData
import com.example.core.SkyzzEngine
import com.example.core.SkyzzFormatters
import com.example.core.TopupCreateOutcome
import com.example.core.TopupItem
import com.example.ui.theme.StatusError
import com.example.ui.theme.StatusErrorBg
import com.example.ui.theme.StatusSuccess
import com.example.ui.theme.StatusSuccessBg
import com.example.ui.theme.StatusWarning
import com.example.ui.theme.StatusWarningBg
import kotlinx.coroutines.launch

@Composable
fun TopupScreen(
    engine: SkyzzEngine,
    initialAmount: Long = 0L,
    linkedTransactionRef: String = "",
    onCopy: (String) -> Unit,
    onOpenExternalUrl: (String) -> Unit,
    onOpenMotazrPayWebView: (paymentUrl: String, uuidOrRef: String) -> Unit,
    onOpenMotazrDetail: (String) -> Unit,
    onOpenManualTopupDetail: (String) -> Unit,
    onOpenInvoiceHistory: () -> Unit,
    onBalanceUpdated: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    var loading by remember { mutableStateOf(true) }
    var busy by remember { mutableStateOf(false) }
    var overview by remember { mutableStateOf<PaymentsOverviewData?>(null) }
    var gatewaysBundle by remember { mutableStateOf<PaymentGatewaysBundle?>(null) }
    var methods by remember { mutableStateOf<List<PaymentMethodOption>>(emptyList()) }
    var selectedCode by remember { mutableStateOf("") }
    var selectedPayMethod by remember { mutableStateOf("all") }
    var amountInput by remember {
        mutableStateOf(if (initialAmount > 0L) initialAmount.toString() else "50000")
    }
    var errorMsg by remember { mutableStateOf<String?>(null) }
    var confirmCancelInvoiceUuid by remember { mutableStateOf<String?>(null) }
    var confirmCancelTopupCode by remember { mutableStateOf<String?>(null) }

    fun loadAll() {
        scope.launch {
            loading = true
            errorMsg = null
            val (ov, ovErr) = engine.fetchPaymentsOverview()
            val (mList, mErr) = engine.fetchPaymentMethodsForTopup()
            val (gwBundle, _) = engine.fetchPaymentGateways()
            overview = ov
            methods = mList
            gatewaysBundle = gwBundle
            val defGw = gwBundle?.defaultGateway.orEmpty()
            val selectable = mList.filter { it.allowTopup }
            if (selectedCode.isBlank() || selectable.none { it.code.equals(selectedCode, true) }) {
                selectedCode = selectable.firstOrNull { defGw.isNotBlank() && it.code.equals(defGw, true) }?.code
                    ?: selectable.firstOrNull { it.code.equals("motazr_pay", true) }?.code
                    ?: selectable.firstOrNull { it.code.equals("motazr", true) }?.code
                    ?: selectable.firstOrNull()?.code
                    ?: ""
            }
            if (ov == null && mList.isEmpty()) {
                errorMsg = ovErr ?: mErr ?: "Gagal memuat halaman top up"
            }
            loading = false
        }
    }

    LaunchedEffect(Unit) { loadAll() }

    if (loading) {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
            CircularProgressIndicator()
        }
        return
    }

    val activeInv = overview?.activePendingInvoice
    val activeTop = overview?.activePendingTopup
    val hasPending = activeInv != null || activeTop != null
    val selectedMethod = methods.firstOrNull { it.code.equals(selectedCode, ignoreCase = true) }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState())
            .padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween
        ) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Rounded.AccountBalanceWallet, contentDescription = null, tint = MaterialTheme.colorScheme.primary)
                Spacer(Modifier.width(8.dp))
                Text("Top Up Saldo", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold)
            }
            TextButton(
                onClick = onOpenInvoiceHistory,
                modifier = Modifier.testTag("topup_invoice_history_btn")
            ) {
                Icon(Icons.Rounded.History, contentDescription = null, modifier = Modifier.size(18.dp))
                Spacer(Modifier.width(4.dp))
                Text("Riwayat Pembayaran")
            }
        }

        if (errorMsg != null) {
            Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = StatusErrorBg)) {
                Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(errorMsg!!, color = StatusError, fontWeight = FontWeight.SemiBold)
                    Button(onClick = { loadAll() }) { Text("Muat Ulang") }
                }
            }
        }

        // ACTIVE PENDING PAYMENT BLOCKER CARD
        if (hasPending) {
            PendingPaymentBlockerCard(
                activeInvoice = activeInv,
                activeTopup = activeTop,
                busy = busy,
                onCopy = onCopy,
                onOpenExternalUrl = onOpenExternalUrl,
                onOpenMotazrPayWebView = onOpenMotazrPayWebView,
                onOpenMotazrDetail = onOpenMotazrDetail,
                onOpenManualTopupDetail = onOpenManualTopupDetail,
                onCheckStatus = { uuid ->
                    scope.launch {
                        busy = true
                        val (det, err) = engine.fetchMotazrStatus(uuid)
                        busy = false
                        if (det != null) {
                            Toast.makeText(context, "Status pembayaran: ${det.invoice.status.uppercase()}", Toast.LENGTH_SHORT).show()
                            if (det.invoice.status.equals("paid", true)) {
                                onBalanceUpdated()
                            }
                            loadAll()
                        } else {
                            Toast.makeText(context, err ?: "Gagal cek status", Toast.LENGTH_SHORT).show()
                        }
                    }
                },
                onRequestCancelInvoice = { uuid -> confirmCancelInvoiceUuid = uuid },
                onRequestCancelTopup = { code -> confirmCancelTopupCode = code }
            )
        } else {
            // CREATION FORM (ONLY SHOWN WHEN NO PENDING PAYMENT EXISTS)
            val quickNominals = listOf(10_000L, 25_000L, 50_000L, 100_000L, 250_000L, 500_000L)
            Text("Pilih Nominal Cepat", style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.Bold)
            Row(
                modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                quickNominals.forEach { nom ->
                    val isSel = amountInput.toLongOrNull() == nom
                    FilterChip(
                        selected = isSel,
                        onClick = { amountInput = nom.toString() },
                        label = { Text(SkyzzFormatters.formatIdr(nom)) }
                    )
                }
            }

            OutlinedTextField(
                value = amountInput,
                onValueChange = { v -> amountInput = v.filter(Char::isDigit) },
                label = { Text("Nominal Top Up (Rp)") },
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                singleLine = true,
                supportingText = {
                    val m = selectedMethod
                    if (m != null) {
                        Text("Batas metode ${m.name}: ${SkyzzFormatters.formatIdr(m.minAmount)} - ${SkyzzFormatters.formatIdr(m.maxAmount)}")
                    }
                },
                modifier = Modifier.fillMaxWidth().testTag("topup_amount_input")
            )

            Text("Pilih Metode Pembayaran", style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.Bold)
            if (methods.isEmpty()) {
                Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                    Column(Modifier.padding(16.dp)) {
                        Text("Belum ada metode top up yang diaktifkan oleh admin.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
            } else {
                methods.forEach { method ->
                    val isSelected = method.allowTopup && method.code.equals(selectedCode, ignoreCase = true)
                    val isMotazrDirect = method.code.equals("motazr", ignoreCase = true)
                    val isMotazrPay = method.code.equals("motazr_pay", ignoreCase = true)
                    val isAuto = isMotazrDirect || isMotazrPay
                    val isBlocked = !method.allowTopup
                    Card(
                        shape = RoundedCornerShape(16.dp),
                        colors = CardDefaults.cardColors(
                            containerColor = when {
                                isBlocked -> MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.45f)
                                isSelected -> MaterialTheme.colorScheme.primaryContainer.copy(alpha = 0.45f)
                                else -> MaterialTheme.colorScheme.surface
                            }
                        ),
                        border = BorderStroke(
                            width = if (isSelected) 2.dp else 1.dp,
                            color = when {
                                isBlocked -> MaterialTheme.colorScheme.outlineVariant.copy(alpha = 0.5f)
                                isSelected -> MaterialTheme.colorScheme.primary
                                else -> MaterialTheme.colorScheme.outlineVariant
                            }
                        ),
                        onClick = {
                            if (method.allowTopup) {
                                selectedCode = method.code
                            } else {
                                Toast.makeText(
                                    context,
                                    method.topupBlockReason.ifBlank { "Metode ini sementara tidak tersedia." },
                                    Toast.LENGTH_SHORT
                                ).show()
                            }
                        },
                        modifier = Modifier.fillMaxWidth().testTag("topup_method_${method.code.lowercase()}")
                    ) {
                        Row(
                            modifier = Modifier.padding(14.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Icon(
                                imageVector = if (isAuto) Icons.Rounded.Bolt else Icons.Rounded.Payment,
                                contentDescription = null,
                                tint = if (isBlocked) MaterialTheme.colorScheme.onSurfaceVariant else MaterialTheme.colorScheme.primary,
                                modifier = Modifier.size(28.dp)
                            )
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                    Text(
                                        method.name,
                                        style = MaterialTheme.typography.titleSmall,
                                        fontWeight = FontWeight.Bold,
                                        color = if (isBlocked) MaterialTheme.colorScheme.onSurfaceVariant else MaterialTheme.colorScheme.onSurface
                                    )
                                    Surface(
                                        color = when {
                                            isBlocked -> StatusErrorBg
                                            isAuto -> StatusSuccessBg
                                            else -> MaterialTheme.colorScheme.secondaryContainer
                                        },
                                        shape = RoundedCornerShape(99.dp)
                                    ) {
                                        Text(
                                            text = when {
                                                isBlocked -> "DIBATASI"
                                                isMotazrPay -> "OTOMATIS"
                                                isMotazrDirect -> "DIRECT"
                                                else -> method.topupMode.uppercase()
                                            },
                                            color = when {
                                                isBlocked -> StatusError
                                                isAuto -> StatusSuccess
                                                else -> MaterialTheme.colorScheme.onSecondaryContainer
                                            },
                                            style = MaterialTheme.typography.labelSmall,
                                            fontWeight = FontWeight.Bold,
                                            modifier = Modifier.padding(horizontal = 8.dp, vertical = 2.dp)
                                        )
                                    }
                                }
                                if (isBlocked) {
                                    Text(
                                        method.topupBlockReason.ifBlank { "Metode sementara dinonaktifkan untuk akun Anda." },
                                        style = MaterialTheme.typography.bodySmall,
                                        color = StatusError
                                    )
                                } else if (method.instructions.isNotBlank()) {
                                    Text(
                                        method.instructions,
                                        style = MaterialTheme.typography.bodySmall,
                                        color = MaterialTheme.colorScheme.onSurfaceVariant
                                    )
                                } else if (method.accountNumber.isNotBlank()) {
                                    Text(
                                        "${method.accountNumber} (${method.accountName})",
                                        style = MaterialTheme.typography.bodySmall,
                                        color = MaterialTheme.colorScheme.onSurfaceVariant
                                    )
                                }
                            }
                        }
                    }
                }
            }

            if (selectedMethod?.code.equals("motazr_pay", ignoreCase = true)) {
                val gwInfo = gatewaysBundle?.gateways?.firstOrNull { it.code.equals("motazr_pay", true) }
                val allowedList = gwInfo?.allowedMethods?.takeIf { it.isNotEmpty() } ?: listOf("all", "qris", "va", "ewallet")
                val methodOptions = if ("all" in allowedList) listOf("all", "qris", "va", "ewallet") else allowedList
                if (!methodOptions.contains(selectedPayMethod)) {
                    selectedPayMethod = methodOptions.first()
                }
                Text("Pilih Kanal Pembayaran", style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.Bold)
                Row(
                    modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    methodOptions.forEach { mOpt ->
                        val lbl = when (mOpt.lowercase()) {
                            "all" -> "Semua (QRIS/VA/Wallet)"
                            "qris" -> "QRIS"
                            "va" -> "Virtual Account"
                            "ewallet" -> "E-Wallet"
                            else -> mOpt.uppercase()
                        }
                        FilterChip(
                            selected = selectedPayMethod.equals(mOpt, true),
                            onClick = { selectedPayMethod = mOpt },
                            label = { Text(lbl) }
                        )
                    }
                }
            }

            val parsedAmount = amountInput.toLongOrNull() ?: 0L
            Button(
                enabled = !busy && selectedMethod != null && selectedMethod.allowTopup && parsedAmount > 0L,
                onClick = {
                    val m = selectedMethod ?: return@Button
                    if (parsedAmount < m.minAmount || parsedAmount > m.maxAmount) {
                        Toast.makeText(
                            context,
                            "Nominal harus antara ${SkyzzFormatters.formatIdr(m.minAmount)} - ${SkyzzFormatters.formatIdr(m.maxAmount)}",
                            Toast.LENGTH_LONG
                        ).show()
                        return@Button
                    }
                    scope.launch {
                        busy = true
                        when {
                            m.code.equals("motazr", ignoreCase = true) -> {
                                when (val res = engine.createMotazrPayment(parsedAmount, linkedTransactionRef)) {
                                    is MotazrCreateOutcome.Created -> {
                                        Toast.makeText(context, res.message, Toast.LENGTH_SHORT).show()
                                        onOpenMotazrDetail(res.invoice.uuid)
                                    }
                                    is MotazrCreateOutcome.PendingExists -> {
                                        Toast.makeText(context, res.message, Toast.LENGTH_LONG).show()
                                        loadAll()
                                    }
                                    is MotazrCreateOutcome.Error -> {
                                        Toast.makeText(context, res.message, Toast.LENGTH_LONG).show()
                                    }
                                }
                            }
                            m.code.equals("motazr_pay", ignoreCase = true) -> {
                                when (val res = engine.createMotazrPayBill(
                                    amount = parsedAmount,
                                    method = selectedPayMethod,
                                    linkedTransactionRef = linkedTransactionRef
                                )) {
                                    is MotazrCreateOutcome.Created -> {
                                        Toast.makeText(context, res.message, Toast.LENGTH_SHORT).show()
                                        onOpenMotazrDetail(res.invoice.uuid)
                                        if (res.invoice.paymentUrl.isNotBlank()) {
                                            onOpenMotazrPayWebView(res.invoice.paymentUrl, res.invoice.uuid)
                                        }
                                    }
                                    is MotazrCreateOutcome.PendingExists -> {
                                        Toast.makeText(context, res.message, Toast.LENGTH_LONG).show()
                                        loadAll()
                                    }
                                    is MotazrCreateOutcome.Error -> {
                                        Toast.makeText(context, res.message, Toast.LENGTH_LONG).show()
                                    }
                                }
                            }
                            else -> {
                                when (val res = engine.createManualTopup(parsedAmount, m.code, linkedTransactionRef)) {
                                    is TopupCreateOutcome.Created -> {
                                        Toast.makeText(context, res.message, Toast.LENGTH_SHORT).show()
                                        onOpenManualTopupDetail(res.topupCode)
                                    }
                                    is TopupCreateOutcome.PendingExists -> {
                                        Toast.makeText(context, res.message, Toast.LENGTH_LONG).show()
                                        loadAll()
                                    }
                                    is TopupCreateOutcome.Error -> {
                                        Toast.makeText(context, res.message, Toast.LENGTH_LONG).show()
                                    }
                                }
                            }
                        }
                        busy = false
                    }
                },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 52.dp).testTag("topup_submit_btn")
            ) {
                if (busy) {
                    CircularProgressIndicator(Modifier.size(20.dp), color = Color.White, strokeWidth = 2.dp)
                } else {
                    Text(
                        when {
                            selectedMethod?.code.equals("motazr_pay", true) -> "Lanjut Bayar Sekarang"
                            selectedMethod?.code.equals("motazr", true) -> "Buat Pembayaran Otomatis"
                            else -> "Buat Permintaan Top Up"
                        },
                        fontWeight = FontWeight.ExtraBold
                    )
                }
            }
        }
    }

    confirmCancelInvoiceUuid?.let { cancelUuid ->
        AlertDialog(
            onDismissRequest = { confirmCancelInvoiceUuid = null },
            title = { Text("Batalkan Pembayaran Pending?", fontWeight = FontWeight.Bold) },
            text = { Text("Jika dibatalkan, Anda tidak perlu membayar tagihan ini dan dapat membuat pengajuan top up baru.") },
            confirmButton = {
                Button(
                    colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error),
                    onClick = {
                        confirmCancelInvoiceUuid = null
                        scope.launch {
                            busy = true
                            val (_, msg) = engine.cancelMotazrPayment(cancelUuid)
                            busy = false
                            Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                            loadAll()
                        }
                    },
                    modifier = Modifier.testTag("confirm_cancel_motazr_btn")
                ) { Text("Ya, Batalkan") }
            },
            dismissButton = {
                TextButton(onClick = { confirmCancelInvoiceUuid = null }) { Text("Kembali") }
            }
        )
    }

    confirmCancelTopupCode?.let { cancelCode ->
        AlertDialog(
            onDismissRequest = { confirmCancelTopupCode = null },
            title = { Text("Batalkan Top Up Pending?", fontWeight = FontWeight.Bold) },
            text = { Text("Top Up $cancelCode akan dibatalkan sehingga Anda dapat membuat permintaan top up baru.") },
            confirmButton = {
                Button(
                    colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error),
                    onClick = {
                        confirmCancelTopupCode = null
                        scope.launch {
                            busy = true
                            val (_, msg) = engine.cancelManualTopup(cancelCode)
                            busy = false
                            Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                            loadAll()
                        }
                    },
                    modifier = Modifier.testTag("confirm_cancel_manual_topup_btn")
                ) { Text("Ya, Batalkan") }
            },
            dismissButton = {
                TextButton(onClick = { confirmCancelTopupCode = null }) { Text("Kembali") }
            }
        )
    }
}

@Composable
private fun PendingPaymentBlockerCard(
    activeInvoice: MotazrInvoice?,
    activeTopup: TopupItem?,
    busy: Boolean,
    onCopy: (String) -> Unit,
    onOpenExternalUrl: (String) -> Unit,
    onOpenMotazrPayWebView: (String, String) -> Unit,
    onOpenMotazrDetail: (String) -> Unit,
    onOpenManualTopupDetail: (String) -> Unit,
    onCheckStatus: (String) -> Unit,
    onRequestCancelInvoice: (String) -> Unit,
    onRequestCancelTopup: (String) -> Unit
) {
    Card(
        shape = RoundedCornerShape(20.dp),
        colors = CardDefaults.cardColors(containerColor = StatusWarningBg),
        border = BorderStroke(1.dp, StatusWarning.copy(alpha = 0.4f)),
        modifier = Modifier.fillMaxWidth().testTag("pending_payment_blocker_card")
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Rounded.HourglassTop, contentDescription = null, tint = StatusWarning, modifier = Modifier.size(28.dp))
                Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) {
                    Text(
                        "Pembayaran Pending Aktif",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.ExtraBold,
                        color = StatusWarning
                    )
                    Text(
                        "Selesaikan atau batalkan pembayaran yang sedang berjalan sebelum membuat top up baru.",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurface
                    )
                }
            }
            HorizontalDivider()

            if (activeInvoice != null) {
                val isPayGw = activeInvoice.gateway.equals("motazr_pay", ignoreCase = true)
                Text(
                    if (isPayGw) "Metode: Pembayaran Instan" else "Metode: Pembayaran Otomatis",
                    fontWeight = FontWeight.Bold
                )
                Text("ID Invoice: ${activeInvoice.uuid}", style = MaterialTheme.typography.bodySmall)
                if (activeInvoice.expiresAt.isNotBlank()) {
                    Text("Batas Waktu: ${activeInvoice.expiresAt}", style = MaterialTheme.typography.bodySmall)
                }
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.SpaceBetween) {
                    Text(
                        SkyzzFormatters.formatIdr(activeInvoice.total),
                        style = MaterialTheme.typography.headlineSmall,
                        fontWeight = FontWeight.ExtraBold,
                        color = MaterialTheme.colorScheme.primary
                    )
                    OutlinedButton(onClick = { onCopy(activeInvoice.total.toString()) }) {
                        Icon(Icons.Rounded.ContentCopy, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(4.dp))
                        Text("Salin Total")
                    }
                }
                if (activeInvoice.paymentUrl.isNotBlank()) {
                    Button(
                        enabled = !busy,
                        onClick = {
                            if (isPayGw) onOpenMotazrPayWebView(activeInvoice.paymentUrl, activeInvoice.uuid)
                            else onOpenExternalUrl(activeInvoice.paymentUrl)
                        },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("pending_continue_pay_btn")
                    ) {
                        Icon(Icons.AutoMirrored.Rounded.OpenInNew, contentDescription = null)
                        Spacer(Modifier.width(8.dp))
                        Text(if (isPayGw) "Buka Halaman Pembayaran" else "Lanjutkan Pembayaran", fontWeight = FontWeight.Bold)
                    }
                }
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(
                        enabled = !busy,
                        onClick = { onCheckStatus(activeInvoice.uuid) },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.weight(1f).defaultMinSize(minHeight = 46.dp).testTag("pending_check_status_btn")
                    ) {
                        Icon(Icons.Rounded.Refresh, contentDescription = null, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(4.dp))
                        Text("Periksa Status")
                    }
                    OutlinedButton(
                        enabled = !busy,
                        onClick = { onOpenMotazrDetail(activeInvoice.uuid) },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.weight(1f).defaultMinSize(minHeight = 46.dp).testTag("pending_open_detail_btn")
                    ) {
                        Text("Lihat Detail")
                    }
                }
                OutlinedButton(
                    enabled = !busy,
                    colors = ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.error),
                    onClick = { onRequestCancelInvoice(activeInvoice.uuid) },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 46.dp).testTag("pending_cancel_motazr_btn")
                ) {
                    Icon(Icons.Rounded.Cancel, contentDescription = null)
                    Spacer(Modifier.width(6.dp))
                    Text("Batalkan Pembayaran")
                }
            } else if (activeTopup != null) {
                Text("Kode Top Up: ${activeTopup.topupCode}", fontWeight = FontWeight.Bold)
                Text("Metode: ${activeTopup.paymentMethodCode.uppercase()} • Status: ${activeTopup.status.uppercase()}", style = MaterialTheme.typography.bodySmall)
                Text(
                    "Total Bayar: ${SkyzzFormatters.formatIdr(activeTopup.totalPay)}",
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.ExtraBold,
                    color = MaterialTheme.colorScheme.primary
                )
                Button(
                    enabled = !busy,
                    onClick = { onOpenManualTopupDetail(activeTopup.topupCode) },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("pending_manual_detail_btn")
                ) {
                    Text("Lihat Detail & Upload Bukti", fontWeight = FontWeight.Bold)
                }
                if (activeTopup.status.equals("pending", ignoreCase = true)) {
                    OutlinedButton(
                        enabled = !busy,
                        colors = ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.error),
                        onClick = { onRequestCancelTopup(activeTopup.topupCode) },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 46.dp).testTag("pending_cancel_manual_btn")
                    ) {
                        Icon(Icons.Rounded.Cancel, contentDescription = null)
                        Spacer(Modifier.width(6.dp))
                        Text("Batalkan Top Up")
                    }
                }
            }
        }
    }
}

@Composable
fun MotazrPaymentDetailScreen(
    engine: SkyzzEngine,
    uuidOrRef: String,
    onCopy: (String) -> Unit,
    onOpenExternalUrl: (String) -> Unit,
    onOpenMotazrPayWebView: (paymentUrl: String, uuidOrRef: String) -> Unit,
    onBalanceUpdated: () -> Unit,
    onCreateNewTopup: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var detail by remember { mutableStateOf<MotazrDetailData?>(null) }
    var loading by remember { mutableStateOf(true) }
    var busy by remember { mutableStateOf(false) }
    var showCancelDialog by remember { mutableStateOf(false) }

    fun load(refreshBalanceIfPaid: Boolean = false) {
        scope.launch {
            if (detail == null) loading = true else busy = true
            val wasPaid = detail?.invoice?.status?.equals("paid", true) == true
            val (d, err) = engine.fetchMotazrStatus(uuidOrRef)
            if (d != null) {
                detail = d
                if (refreshBalanceIfPaid && !wasPaid && d.invoice.status.equals("paid", true)) {
                    Toast.makeText(context, "Pembayaran berhasil! Saldo telah ditambahkan.", Toast.LENGTH_LONG).show()
                    onBalanceUpdated()
                }
            } else if (err != null) {
                Toast.makeText(context, err, Toast.LENGTH_SHORT).show()
            }
            loading = false
            busy = false
        }
    }

    LaunchedEffect(uuidOrRef) { load(refreshBalanceIfPaid = false) }

    if (loading) {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
        return
    }
    val d = detail ?: run {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
            Button(onClick = { load() }) { Text("Muat Ulang Invoice") }
        }
        return
    }
    val inv = d.invoice
    val isPending = inv.status.equals("pending", ignoreCase = true)
    val isPaid = inv.status.equals("paid", ignoreCase = true)
    val isPayGw = inv.gateway.equals("motazr_pay", ignoreCase = true)

    Column(
        modifier = Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Card(shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(18.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                StatusPill(inv.status)
                Spacer(Modifier.height(8.dp))
                Text(
                    SkyzzFormatters.formatIdr(inv.total),
                    style = MaterialTheme.typography.headlineMedium,
                    fontWeight = FontWeight.ExtraBold,
                    color = MaterialTheme.colorScheme.primary
                )
                Text(
                    if (isPayGw) "Tagihan Pembayaran (QRIS / VA / E-Wallet)" else "Total Tagihan + Kode Unik (${inv.uniqueCode})",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
                Spacer(Modifier.height(10.dp))
                OutlinedButton(
                    onClick = { onCopy(inv.total.toString()) },
                    modifier = Modifier.testTag("motazr_copy_total_btn")
                ) {
                    Icon(Icons.Rounded.ContentCopy, contentDescription = null, modifier = Modifier.size(16.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Salin Nominal Persis")
                }
            }
        }

        if (isPending) {
            Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = StatusWarningBg)) {
                Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Rounded.WarningAmber, contentDescription = null, tint = StatusWarning)
                    Spacer(Modifier.width(10.dp))
                    Text(
                        if (isPayGw) "Silakan buka halaman pembayaran dalam aplikasi untuk memilih QRIS, VA, atau E-Wallet."
                        else "Harap transfer sesuai nominal persis hingga digit kode unik agar saldo otomatis masuk.",
                        style = MaterialTheme.typography.bodySmall,
                        fontWeight = FontWeight.SemiBold,
                        color = MaterialTheme.colorScheme.onSurface
                    )
                }
            }
        } else if (isPaid) {
            Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = StatusSuccessBg)) {
                Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Rounded.CheckCircle, contentDescription = null, tint = StatusSuccess)
                    Spacer(Modifier.width(10.dp))
                    Text(
                        "Pembayaran telah diterima dan saldo dompet Anda sudah diperbarui.",
                        style = MaterialTheme.typography.bodySmall,
                        fontWeight = FontWeight.Bold,
                        color = StatusSuccess
                    )
                }
            }
        }

        if (!d.gatewaySyncError.isNullOrBlank()) {
            Text("Info sinkronisasi gateway: ${d.gatewaySyncError}", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.error)
        }

        Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                InvoiceRow("Gateway", if (isPayGw) "Pembayaran Instan" else "Transfer Otomatis")
                if (inv.paymentMethod.isNotBlank() || inv.paymentChannel.isNotBlank()) {
                    InvoiceRow("Kanal Bayar", "${inv.paymentMethod.uppercase()} ${inv.paymentChannel}".trim())
                }
                InvoiceRow("UUID Tagihan", inv.uuid)
                InvoiceRow("Client Ref", inv.clientRef)
                if (inv.topupCode.isNotBlank()) InvoiceRow("Kode Top Up", inv.topupCode)
                InvoiceRow("Nominal Top Up", SkyzzFormatters.formatIdr(inv.amount))
                if (isPayGw) {
                    InvoiceRow("Biaya Gateway", SkyzzFormatters.formatIdr(inv.gatewayFee))
                } else {
                    InvoiceRow("Kode Unik", inv.uniqueCode.toString())
                }
                InvoiceRow("Total Bayar", SkyzzFormatters.formatIdr(inv.total))
                if (inv.expiresAt.isNotBlank()) InvoiceRow("Kedaluwarsa", inv.expiresAt)
                if (inv.paidAt.isNotBlank()) InvoiceRow("Dibayar Pada", inv.paidAt)
                if (inv.cancelledAt.isNotBlank()) InvoiceRow("Dibatalkan Pada", inv.cancelledAt)
            }
        }

        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (isPending) {
                if (inv.paymentUrl.isNotBlank()) {
                    Button(
                        enabled = !busy,
                        onClick = {
                            if (isPayGw) onOpenMotazrPayWebView(inv.paymentUrl, inv.uuid)
                            else onOpenExternalUrl(inv.paymentUrl)
                        },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 50.dp).testTag("motazr_pay_now_btn")
                    ) {
                        Icon(Icons.AutoMirrored.Rounded.OpenInNew, contentDescription = null)
                        Spacer(Modifier.width(8.dp))
                        Text(if (isPayGw) "Bayar Sekarang" else "Lanjutkan Pembayaran", fontWeight = FontWeight.Bold)
                    }
                }
                OutlinedButton(
                    enabled = !busy,
                    onClick = { load(refreshBalanceIfPaid = true) },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("motazr_check_status_btn")
                ) {
                    Icon(Icons.Rounded.Refresh, contentDescription = null)
                    Spacer(Modifier.width(8.dp))
                    Text(if (busy) "Memeriksa..." else "Periksa Status Pembayaran", fontWeight = FontWeight.Bold)
                }
                OutlinedButton(
                    enabled = !busy,
                    colors = ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.error),
                    onClick = { showCancelDialog = true },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("motazr_cancel_btn")
                ) {
                    Icon(Icons.Rounded.Cancel, contentDescription = null)
                    Spacer(Modifier.width(8.dp))
                    Text("Batalkan Pembayaran")
                }
            } else if (!isPaid) {
                Button(
                    onClick = onCreateNewTopup,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 50.dp).testTag("motazr_create_new_btn")
                ) {
                    Text("Buat Top Up Baru", fontWeight = FontWeight.Bold)
                }
            }
        }

        if (d.logs.isNotEmpty()) {
            Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text("Riwayat Status Pembayaran", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
                    d.logs.forEachIndexed { idx, log ->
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
    }

    if (showCancelDialog) {
        AlertDialog(
            onDismissRequest = { showCancelDialog = false },
            title = { Text("Batalkan Tagihan Pembayaran?", fontWeight = FontWeight.Bold) },
            text = { Text("Pembayaran ${inv.uuid} akan dibatalkan sehingga Anda dapat membuat permintaan top up baru.") },
            confirmButton = {
                Button(
                    colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error),
                    onClick = {
                        showCancelDialog = false
                        scope.launch {
                            busy = true
                            val (updated, msg) = engine.cancelMotazrPayment(inv.uuid)
                            busy = false
                            Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                            if (updated != null) {
                                load(refreshBalanceIfPaid = false)
                            }
                        }
                    }
                ) { Text("Ya, Batalkan") }
            },
            dismissButton = {
                TextButton(onClick = { showCancelDialog = false }) { Text("Tidak") }
            }
        )
    }
}

@Composable
fun PaymentInvoiceHistoryScreen(
    engine: SkyzzEngine,
    onSelectInvoice: (String) -> Unit
) {
    val scope = rememberCoroutineScope()
    var statusFilter by remember { mutableStateOf("") }
    var invoices by remember { mutableStateOf<List<MotazrInvoice>>(emptyList()) }
    var loading by remember { mutableStateOf(true) }

    fun load() {
        scope.launch {
            loading = true
            val (ov, _) = engine.fetchPaymentsOverview()
            invoices = ov?.invoices.orEmpty()
            loading = false
        }
    }

    LaunchedEffect(Unit) { load() }

    val filtered = remember(invoices, statusFilter) {
        if (statusFilter.isBlank()) invoices
        else invoices.filter { it.status.equals(statusFilter, ignoreCase = true) }
    }

    Column(Modifier.fillMaxSize().padding(horizontal = 16.dp)) {
        Spacer(Modifier.height(10.dp))
        Row(
            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            listOf("" to "Semua", "pending" to "Pending", "paid" to "Paid", "cancelled" to "Cancelled", "expired" to "Expired").forEach { (k, lbl) ->
                FilterChip(selected = statusFilter == k, onClick = { statusFilter = k }, label = { Text(lbl) })
            }
        }
        Spacer(Modifier.height(8.dp))
        when {
            loading -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
            filtered.isEmpty() -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                Text("Belum ada riwayat tagihan pembayaran.", color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            else -> LazyColumn(verticalArrangement = Arrangement.spacedBy(10.dp), contentPadding = PaddingValues(bottom = 24.dp)) {
                items(filtered, key = { it.uuid }) { inv ->
                    Card(
                        shape = RoundedCornerShape(16.dp),
                        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
                        onClick = { onSelectInvoice(inv.uuid) },
                        modifier = Modifier.fillMaxWidth().testTag("motazr_inv_card_${inv.uuid}")
                    ) {
                        Column(Modifier.padding(14.dp)) {
                            Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                Text(inv.clientRef.ifBlank { inv.uuid }, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                                StatusPill(inv.status)
                            }
                            Spacer(Modifier.height(6.dp))
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text(SkyzzFormatters.formatIdr(inv.total), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = MaterialTheme.colorScheme.primary)
                                Text("Nominal ${SkyzzFormatters.formatIdr(inv.amount)}", style = MaterialTheme.typography.labelSmall)
                            }
                            Text(inv.createdAt, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun InvoiceRow(label: String, value: String) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
        Text(label, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Spacer(Modifier.width(12.dp))
        Text(value, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold)
    }
}

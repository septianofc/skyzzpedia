package com.example.ui

import android.Manifest
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.widget.Toast
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.Camera
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageAnalysis
import androidx.camera.core.Preview
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.view.PreviewView
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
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
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.Refresh
import com.example.ui.theme.AccountBalanceWallet
import com.example.ui.theme.CameraAlt
import com.example.ui.theme.ErrorOutline
import com.example.ui.theme.FlashlightOff
import com.example.ui.theme.FlashlightOn
import com.example.ui.theme.History
import com.example.ui.theme.HourglassTop
import com.example.ui.theme.Image
import com.example.ui.theme.QrCodeScanner
import com.example.ui.theme.ReceiptLong
import com.example.ui.theme.Storefront
import androidx.compose.material3.Button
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
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.lifecycle.compose.LocalLifecycleOwner
import com.example.core.QrisDisbursementGatewayConfig
import com.example.core.QrisInquiryResult
import com.example.core.QrisPayOutcome
import com.example.core.QrisTransferItem
import com.example.core.ReceiptPayload
import com.example.core.SkyzzEngine
import com.example.core.SkyzzFormatters
import com.example.ui.dialogs.TrxPinDialog
import com.example.ui.theme.StatusError
import com.example.ui.theme.StatusErrorBg
import com.example.ui.theme.StatusSuccess
import com.example.ui.theme.StatusSuccessBg
import com.example.ui.theme.StatusWarning
import com.example.ui.theme.StatusWarningBg
import com.google.zxing.BarcodeFormat
import com.google.zxing.BinaryBitmap
import com.google.zxing.DecodeHintType
import com.google.zxing.NotFoundException
import com.google.zxing.PlanarYUVLuminanceSource
import com.google.zxing.RGBLuminanceSource
import com.google.zxing.common.GlobalHistogramBinarizer
import com.google.zxing.common.HybridBinarizer
import com.google.zxing.qrcode.QRCodeReader
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.util.concurrent.Executors

private enum class QrisStep { SCAN, CONFIRM, RESULT }

@Composable
fun QrisScannerAndPayScreen(
    engine: SkyzzEngine,
    pinTrxEnabled: Boolean,
    onOpenHistory: () -> Unit,
    onOpenReceipt: (ReceiptPayload) -> Unit,
    onBalanceUpdated: () -> Unit
) {
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val scope = rememberCoroutineScope()
    val actionGuard = rememberUiActionGuard()

    var hasCameraPerm by remember {
        mutableStateOf(
            ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED
        )
    }
    val camPermLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        hasCameraPerm = granted
    }
    LaunchedEffect(Unit) {
        if (!hasCameraPerm) {
            camPermLauncher.launch(Manifest.permission.CAMERA)
        }
    }

    var qrisConfig by remember { mutableStateOf<QrisDisbursementGatewayConfig?>(null) }
    var step by remember { mutableStateOf(QrisStep.SCAN) }
    var busy by remember { mutableStateOf(false) }
    var errorMsg by remember { mutableStateOf<String?>(null) }
    var torchEnabled by remember { mutableStateOf(false) }
    var showManualInput by remember { mutableStateOf(false) }
    var manualQrInput by remember { mutableStateOf("") }

    var inquiryResult by remember { mutableStateOf<QrisInquiryResult?>(null) }
    var payAmountInput by remember { mutableStateOf("") }
    var showTrxPinDialog by remember { mutableStateOf(false) }
    var currentIdemKey by remember { mutableStateOf("") }
    var transferResult by remember { mutableStateOf<QrisTransferItem?>(null) }
    var resultMessage by remember { mutableStateOf("") }

    LaunchedEffect(Unit) {
        val (bundle, _) = engine.fetchPaymentGateways()
        qrisConfig = bundle?.qrisConfig
    }

    fun runInquiry(rawQr: String) {
        val clean = rawQr.trim('\r', '\n')
        if (!SkyzzFormatters.isValidEmvQrisString(clean)) {
            errorMsg = "Kode QR yang dipindai bukan QRIS standar Indonesia (EMVCo)."
            return
        }
        if (busy) return
        scope.launch {
            busy = true
            errorMsg = null
            val (res, err) = engine.qrisInquiry(clean)
            busy = false
            if (res != null) {
                inquiryResult = res
                payAmountInput = if (res.amount > 0L) res.amount.toString() else if (res.isAmountEditable) "1000" else ""
                currentIdemKey = "QRS-${engine.getDeviceUuid().take(8)}-${System.currentTimeMillis()}"
                step = QrisStep.CONFIRM
            } else {
                errorMsg = err ?: "Gagal memeriksa merchant QRIS."
            }
        }
    }

    val galleryPicker = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri ->
        if (uri == null) return@rememberLauncherForActivityResult
        scope.launch {
            busy = true
            errorMsg = null
            val decoded = withContext(Dispatchers.IO) { decodeQrFromBitmapUri(context, uri) }
            busy = false
            if (decoded != null) {
                runInquiry(decoded)
            } else {
                errorMsg = "QRIS tidak ditemukan pada gambar yang dipilih. Pastikan gambar jelas."
            }
        }
    }

    fun executePay(enteredPin: String) {
        val inq = inquiryResult ?: return
        val amt = if (!inq.isAmountEditable && inq.amount > 0L) inq.amount else (payAmountInput.toLongOrNull() ?: 0L)
        if (amt < inq.minAmount || amt > inq.maxAmount) {
            errorMsg = "Nominal harus antara ${SkyzzFormatters.formatIdr(inq.minAmount)} - ${SkyzzFormatters.formatIdr(inq.maxAmount)}."
            return
        }
        scope.launch {
            busy = true
            errorMsg = null
            val outcome = engine.qrisPay(inq.qrString, amt, enteredPin, currentIdemKey)
            busy = false
            when (outcome) {
                is QrisPayOutcome.Success -> {
                    transferResult = outcome.transfer
                    resultMessage = outcome.message
                    step = QrisStep.RESULT
                    onBalanceUpdated()
                }
                is QrisPayOutcome.Processing -> {
                    transferResult = outcome.transfer
                    resultMessage = outcome.message
                    step = QrisStep.RESULT
                }
                is QrisPayOutcome.Failed -> {
                    transferResult = outcome.transfer
                    resultMessage = outcome.message
                    step = QrisStep.RESULT
                    onBalanceUpdated()
                }
                is QrisPayOutcome.Error -> {
                    errorMsg = outcome.message
                }
            }
        }
    }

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
                Icon(Icons.Rounded.QrCodeScanner, contentDescription = null, tint = MaterialTheme.colorScheme.primary)
                Spacer(Modifier.width(8.dp))
                Text("Bayar QRIS Saldo", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold)
            }
            TextButton(
                onClick = { actionGuard.runGuarded { onOpenHistory() } },
                modifier = Modifier.testTag("qris_history_btn")
            ) {
                Icon(Icons.Rounded.History, contentDescription = null, modifier = Modifier.size(18.dp))
                Spacer(Modifier.width(4.dp))
                Text("Riwayat")
            }
        }

        val qc = qrisConfig
        if (qc != null && !qc.enabled) {
            Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = StatusWarningBg)) {
                Text(
                    "Fitur Bayar QRIS Saldo sedang dinonaktifkan sementara oleh Admin.",
                    modifier = Modifier.padding(14.dp),
                    color = StatusWarning,
                    fontWeight = FontWeight.SemiBold
                )
            }
        }

        if (errorMsg != null) {
            Card(shape = RoundedCornerShape(14.dp), colors = CardDefaults.cardColors(containerColor = StatusErrorBg)) {
                Text(
                    errorMsg!!,
                    modifier = Modifier.padding(12.dp),
                    color = StatusError,
                    style = MaterialTheme.typography.bodySmall,
                    fontWeight = FontWeight.SemiBold
                )
            }
        }

        when (step) {
            QrisStep.SCAN -> {
                if (hasCameraPerm) {
                    var cameraObj by remember { mutableStateOf<Camera?>(null) }
                    var cameraProviderRef by remember { mutableStateOf<ProcessCameraProvider?>(null) }
                    val cameraExecutor = remember { Executors.newSingleThreadExecutor() }
                    DisposableEffect(Unit) {
                        onDispose {
                            runCatching { cameraObj?.cameraControl?.enableTorch(false) }
                            torchEnabled = false
                            cameraObj = null
                            runCatching { cameraProviderRef?.unbindAll() }
                            cameraProviderRef = null
                            runCatching { cameraExecutor.shutdownNow() }
                        }
                    }
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(310.dp)
                            .clip(RoundedCornerShape(22.dp))
                            .background(Color.Black)
                    ) {
                        var lastScannedText by remember { mutableStateOf("") }
                        AndroidView(
                            modifier = Modifier.fillMaxSize().testTag("qris_camera_preview"),
                            factory = { ctx ->
                                val previewView = PreviewView(ctx)
                                val cameraProviderFuture = ProcessCameraProvider.getInstance(ctx)
                                cameraProviderFuture.addListener({
                                    if (cameraExecutor.isShutdown) return@addListener
                                    runCatching {
                                        val provider = cameraProviderFuture.get()
                                        cameraProviderRef = provider
                                        val preview = Preview.Builder().build().also {
                                            it.surfaceProvider = previewView.surfaceProvider
                                        }
                                        val reader = QRCodeReader()
                                        val decodeHints: Map<DecodeHintType, Any> = mapOf(
                                            DecodeHintType.POSSIBLE_FORMATS to listOf(BarcodeFormat.QR_CODE),
                                            DecodeHintType.TRY_HARDER to true,
                                            DecodeHintType.ALSO_INVERTED to true
                                        )
                                        var lastAnalyzedMs = 0L
                                        var frameIndex = 0
                                        val analysis = ImageAnalysis.Builder()
                                            .setBackpressureStrategy(ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST)
                                            .build()
                                            .also { ia ->
                                                ia.setAnalyzer(cameraExecutor) { proxy ->
                                                    val now = System.currentTimeMillis()
                                                    if (now - lastAnalyzedMs < 150L) {
                                                        proxy.close()
                                                        return@setAnalyzer
                                                    }
                                                    lastAnalyzedMs = now
                                                    val currentFrame = frameIndex++
                                                    try {
                                                        val plane = proxy.planes.firstOrNull()
                                                        if (plane != null) {
                                                            val buf = plane.buffer
                                                            val bytes = ByteArray(buf.remaining())
                                                            buf.get(bytes)
                                                            val txt = decodeQrisFromYPlane(
                                                                yBytes = bytes,
                                                                width = proxy.width,
                                                                height = proxy.height,
                                                                frameIndex = currentFrame,
                                                                reader = reader,
                                                                hints = decodeHints
                                                            ).orEmpty()
                                                            if (txt.isNotBlank() && txt != lastScannedText && SkyzzFormatters.isValidEmvQrisString(txt)) {
                                                                lastScannedText = txt
                                                                previewView.post { runInquiry(txt) }
                                                            }
                                                        }
                                                    } catch (_: Exception) {
                                                    } finally {
                                                        proxy.close()
                                                    }
                                                }
                                            }
                                        provider.unbindAll()
                                        cameraObj = provider.bindToLifecycle(
                                            lifecycleOwner,
                                            CameraSelector.DEFAULT_BACK_CAMERA,
                                            preview,
                                            analysis
                                        )
                                    }
                                }, ContextCompat.getMainExecutor(ctx))
                                previewView
                            }
                        )
                        // Finder Reticle with Animated Sweeping Laser
                        val laserTransition = rememberInfiniteTransition(label = "qris_laser")
                        val laserFrac by laserTransition.animateFloat(
                            initialValue = 0.08f,
                            targetValue = 0.92f,
                            animationSpec = infiniteRepeatable(
                                animation = tween(durationMillis = 1500, easing = LinearEasing),
                                repeatMode = RepeatMode.Reverse
                            ),
                            label = "qris_laser_y"
                        )
                        Box(
                            modifier = Modifier
                                .align(Alignment.Center)
                                .size(190.dp)
                                .border(2.dp, Color.White.copy(alpha = 0.85f), RoundedCornerShape(18.dp))
                        ) {
                            Canvas(modifier = Modifier.fillMaxSize().padding(horizontal = 10.dp)) {
                                val y = size.height * laserFrac
                                drawLine(
                                    color = Color(0xFF22D3EE),
                                    start = Offset(0f, y),
                                    end = Offset(size.width, y),
                                    strokeWidth = 5f,
                                    cap = StrokeCap.Round
                                )
                            }
                        }
                        // Torch button
                        Surface(
                            onClick = {
                                val cam = cameraObj
                                if (cam?.cameraInfo?.hasFlashUnit() == true) {
                                    val next = !torchEnabled
                                    torchEnabled = next
                                    runCatching { cam.cameraControl.enableTorch(next) }
                                } else {
                                    Toast.makeText(context, "Lampu flash tidak tersedia di perangkat ini", Toast.LENGTH_SHORT).show()
                                }
                            },
                            color = Color.Black.copy(alpha = 0.55f),
                            shape = RoundedCornerShape(99.dp),
                            modifier = Modifier.align(Alignment.BottomEnd).padding(12.dp).testTag("qris_torch_btn")
                        ) {
                            Icon(
                                if (torchEnabled) Icons.Rounded.FlashlightOn else Icons.Rounded.FlashlightOff,
                                contentDescription = "Lampu Senter",
                                tint = Color.White,
                                modifier = Modifier.padding(10.dp).size(22.dp)
                            )
                        }
                        if (busy) {
                            Box(
                                Modifier.fillMaxSize().background(Color.Black.copy(alpha = 0.45f)),
                                contentAlignment = Alignment.Center
                            ) {
                                CircularProgressIndicator(color = Color.White)
                            }
                        }
                    }
                } else {
                    Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                        Column(Modifier.padding(18.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Icon(Icons.Rounded.CameraAlt, contentDescription = null, tint = MaterialTheme.colorScheme.primary, modifier = Modifier.size(36.dp))
                            Text("Izin Kamera Diperlukan", fontWeight = FontWeight.Bold)
                            Text("Aktifkan kamera untuk memindai QRIS secara langsung, atau pilih gambar QRIS dari galeri.", style = MaterialTheme.typography.bodySmall)
                            Button(
                                onClick = { camPermLauncher.launch(Manifest.permission.CAMERA) },
                                modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("qris_grant_cam_btn")
                            ) {
                                Text("Izinkan Kamera")
                            }
                        }
                    }
                }

                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    OutlinedButton(
                        enabled = !busy,
                        onClick = {
                            actionGuard.runGuarded {
                                galleryPicker.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                            }
                        },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.weight(1f).defaultMinSize(minHeight = 48.dp).testTag("qris_gallery_btn")
                    ) {
                        Icon(Icons.Rounded.Image, contentDescription = null, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Dari Galeri")
                    }
                    OutlinedButton(
                        enabled = !busy,
                        onClick = { actionGuard.runGuarded { showManualInput = !showManualInput } },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.weight(1f).defaultMinSize(minHeight = 48.dp).testTag("qris_toggle_manual_btn")
                    ) {
                        Text(if (showManualInput) "Tutup Manual" else "Tempel Kode QRIS")
                    }
                }

                if (showManualInput) {
                    OutlinedTextField(
                        value = manualQrInput,
                        onValueChange = { manualQrInput = it },
                        label = { Text("Payload String QRIS (000201...)") },
                        maxLines = 4,
                        modifier = Modifier.fillMaxWidth().testTag("qris_manual_input")
                    )
                    Button(
                        enabled = !busy && manualQrInput.isNotBlank(),
                        onClick = { actionGuard.runGuarded { runInquiry(manualQrInput) } },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("qris_manual_check_btn")
                    ) {
                        Text("Cek Merchant QRIS", fontWeight = FontWeight.Bold)
                    }
                }
            }

            QrisStep.CONFIRM -> {
                val inq = inquiryResult
                if (inq != null) {
                    Card(shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Surface(color = MaterialTheme.colorScheme.primaryContainer, shape = RoundedCornerShape(12.dp)) {
                                    Icon(Icons.Rounded.Storefront, contentDescription = null, tint = MaterialTheme.colorScheme.primary, modifier = Modifier.padding(10.dp))
                                }
                                Spacer(Modifier.width(12.dp))
                                Column(Modifier.weight(1f)) {
                                    Text(inq.merchantName, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold)
                                    Text(
                                        "${inq.merchantCity.ifBlank { "Indonesia" }} • NMID ${inq.merchantNmid.ifBlank { "-" }}",
                                        style = MaterialTheme.typography.bodySmall,
                                        color = MaterialTheme.colorScheme.onSurfaceVariant
                                    )
                                }
                            }
                            HorizontalDivider()
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text("Tipe QRIS", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                Text(if (inq.qrisType.equals("dynamic", true)) "QRIS Dinamis" else "QRIS Statis", fontWeight = FontWeight.Bold)
                            }
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text("Saldo Dompet Anda", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Icon(Icons.Rounded.AccountBalanceWallet, contentDescription = null, modifier = Modifier.size(15.dp), tint = MaterialTheme.colorScheme.primary)
                                    Spacer(Modifier.width(4.dp))
                                    Text(SkyzzFormatters.formatIdr(inq.userBalance), fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.primary)
                                }
                            }
                        }
                    }

                    val amtVal = if (!inq.isAmountEditable && inq.amount > 0L) inq.amount else (payAmountInput.toLongOrNull() ?: 0L)
                    if (inq.isAmountEditable) {
                        OutlinedTextField(
                            value = payAmountInput,
                            onValueChange = { v -> payAmountInput = v.filter(Char::isDigit) },
                            label = { Text("Nominal Pembayaran (Rp)") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                            singleLine = true,
                            supportingText = { Text("Min ${SkyzzFormatters.formatIdr(inq.minAmount)} • Maks ${SkyzzFormatters.formatIdr(inq.maxAmount)}") },
                            modifier = Modifier.fillMaxWidth().testTag("qris_amount_input")
                        )
                    } else {
                        Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer.copy(alpha = 0.45f))) {
                            Column(Modifier.padding(16.dp).fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                                Text("Nominal Tagihan QRIS Dinamis", style = MaterialTheme.typography.labelMedium)
                                Text(SkyzzFormatters.formatIdr(inq.amount), style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold, color = MaterialTheme.colorScheme.primary)
                            }
                        }
                    }

                    val totalDeducted = amtVal + inq.fee
                    Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text("Nominal", style = MaterialTheme.typography.bodySmall)
                                Text(SkyzzFormatters.formatIdr(amtVal), fontWeight = FontWeight.SemiBold)
                            }
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text("Biaya Admin", style = MaterialTheme.typography.bodySmall)
                                Text(SkyzzFormatters.formatIdr(inq.fee), fontWeight = FontWeight.SemiBold)
                            }
                            HorizontalDivider()
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text("Total Potong Saldo", fontWeight = FontWeight.Bold)
                                Text(SkyzzFormatters.formatIdr(totalDeducted), fontWeight = FontWeight.ExtraBold, color = MaterialTheme.colorScheme.primary)
                            }
                        }
                    }

                    Button(
                        enabled = !busy && amtVal > 0L,
                        onClick = {
                            actionGuard.runGuarded {
                                if (inq.hasTrxPin && pinTrxEnabled) {
                                    showTrxPinDialog = true
                                } else {
                                    executePay("")
                                }
                            }
                        },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 52.dp).testTag("qris_confirm_pay_btn")
                    ) {
                        if (busy) CircularProgressIndicator(Modifier.size(20.dp), color = Color.White, strokeWidth = 2.dp)
                        else Text("Bayar Sekarang dari Saldo", fontWeight = FontWeight.ExtraBold)
                    }

                    OutlinedButton(
                        enabled = !busy,
                        onClick = {
                            inquiryResult = null
                            step = QrisStep.SCAN
                        },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp)
                    ) {
                        Text("Scan Ulang QRIS")
                    }
                }
            }

            QrisStep.RESULT -> {
                val tr = transferResult
                val st = tr?.status?.lowercase().orEmpty()
                val (bg, fg, icon) = when (st) {
                    "success" -> Triple(StatusSuccessBg, StatusSuccess, Icons.Rounded.CheckCircle)
                    "failed" -> Triple(StatusErrorBg, StatusError, Icons.Rounded.ErrorOutline)
                    else -> Triple(StatusWarningBg, StatusWarning, Icons.Rounded.HourglassTop)
                }
                Card(
                    shape = RoundedCornerShape(20.dp),
                    colors = CardDefaults.cardColors(containerColor = bg),
                    border = BorderStroke(1.dp, fg.copy(alpha = 0.3f)),
                    modifier = Modifier.fillMaxWidth().testTag("qris_result_card")
                ) {
                    Column(Modifier.padding(18.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Icon(icon, contentDescription = null, tint = fg, modifier = Modifier.size(44.dp))
                        Text(
                            when (st) {
                                "success" -> "Pembayaran QRIS Berhasil"
                                "failed" -> "Pembayaran QRIS Gagal"
                                else -> "Pembayaran QRIS Sedang Diproses"
                            },
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.ExtraBold,
                            color = fg
                        )
                        if (resultMessage.isNotBlank()) {
                            Text(resultMessage, style = MaterialTheme.typography.bodySmall)
                        }
                        if (tr != null) {
                            Text(SkyzzFormatters.formatIdr(tr.totalDeducted), style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
                        }
                    }
                }

                if (tr != null) {
                    Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            QrisKvRow("Merchant", tr.merchantName)
                            QrisKvRow("Client Ref", tr.clientRef)
                            if (tr.rrn.isNotBlank()) QrisKvRow("RRN Bank", tr.rrn)
                            if (tr.referenceNumber.isNotBlank()) QrisKvRow("No. Referensi", tr.referenceNumber)
                            QrisKvRow("Nominal", SkyzzFormatters.formatIdr(tr.amount))
                            QrisKvRow("Biaya Admin", SkyzzFormatters.formatIdr(tr.fee))
                            QrisKvRow("Status", tr.status.uppercase())
                        }
                    }

                    if (st == "processing") {
                        Button(
                            enabled = !busy,
                            onClick = {
                                scope.launch {
                                    busy = true
                                    val (fresh, err) = engine.fetchQrisTransferDetail(tr.clientRef)
                                    busy = false
                                    if (fresh != null) {
                                        transferResult = fresh
                                        if (!fresh.status.equals("processing", true)) onBalanceUpdated()
                                    } else {
                                        Toast.makeText(context, err ?: "Gagal periksa status", Toast.LENGTH_SHORT).show()
                                    }
                                }
                            },
                            shape = RoundedCornerShape(14.dp),
                            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("qris_check_status_btn")
                        ) {
                            Icon(Icons.Rounded.Refresh, contentDescription = null)
                            Spacer(Modifier.width(6.dp))
                            Text("Periksa Status Terbaru")
                        }
                    } else if (st == "success") {
                        Button(
                            enabled = !busy,
                            onClick = {
                                scope.launch {
                                    busy = true
                                    val (rcp, err) = engine.fetchQrisTransferReceipt(tr.clientRef)
                                    busy = false
                                    if (rcp != null) onOpenReceipt(rcp)
                                    else Toast.makeText(context, err ?: "Struk belum siap", Toast.LENGTH_SHORT).show()
                                }
                            },
                            shape = RoundedCornerShape(14.dp),
                            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("qris_open_receipt_btn")
                        ) {
                            Icon(Icons.Rounded.ReceiptLong, contentDescription = null)
                            Spacer(Modifier.width(6.dp))
                            Text("Lihat & Cetak Struk", fontWeight = FontWeight.Bold)
                        }
                    }
                }

                OutlinedButton(
                    onClick = {
                        inquiryResult = null
                        transferResult = null
                        manualQrInput = ""
                        step = QrisStep.SCAN
                    },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp)
                ) {
                    Text("Scan QRIS Lainnya")
                }
            }
        }
    }

    if (showTrxPinDialog) {
        TrxPinDialog(
            onDismiss = { showTrxPinDialog = false },
            onConfirm = { pin ->
                showTrxPinDialog = false
                executePay(pin)
            }
        )
    }
}

@Composable
fun QrisTransferHistoryScreen(
    engine: SkyzzEngine,
    onOpenReceipt: (ReceiptPayload) -> Unit,
    onBalanceUpdated: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var statusFilter by remember { mutableStateOf("all") }
    var transfers by remember { mutableStateOf<List<QrisTransferItem>>(emptyList()) }
    var loading by remember { mutableStateOf(true) }
    var busyRef by remember { mutableStateOf<String?>(null) }

    fun load() {
        scope.launch {
            loading = true
            val (list, err) = engine.fetchQrisTransfers(statusFilter)
            transfers = list
            loading = false
            if (err != null && list.isEmpty()) {
                Toast.makeText(context, err, Toast.LENGTH_SHORT).show()
            }
        }
    }

    LaunchedEffect(statusFilter) { load() }

    Column(Modifier.fillMaxSize().padding(horizontal = 16.dp)) {
        Spacer(Modifier.height(10.dp))
        Row(
            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            listOf("all" to "Semua", "success" to "Berhasil", "processing" to "Proses", "failed" to "Gagal").forEach { (k, lbl) ->
                FilterChip(selected = statusFilter == k, onClick = { statusFilter = k }, label = { Text(lbl) })
            }
        }
        Spacer(Modifier.height(8.dp))
        when {
            loading -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
            transfers.isEmpty() -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                Text("Belum ada riwayat pembayaran QRIS Saldo.", color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            else -> LazyColumn(verticalArrangement = Arrangement.spacedBy(10.dp), contentPadding = PaddingValues(bottom = 24.dp)) {
                items(transfers, key = { it.clientRef }) { item ->
                    Card(
                        shape = RoundedCornerShape(16.dp),
                        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
                        modifier = Modifier.fillMaxWidth().testTag("qris_hist_card_${item.clientRef}")
                    ) {
                        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                Text(item.merchantName.ifBlank { "Merchant QRIS" }, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                                StatusPill(item.status)
                            }
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text(SkyzzFormatters.formatIdr(item.totalDeducted), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = MaterialTheme.colorScheme.primary)
                                Text(item.createdAt, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                            Text("Ref: ${item.clientRef}" + if (item.rrn.isNotBlank()) " • RRN ${item.rrn}" else "", style = MaterialTheme.typography.labelSmall)
                            if (item.status.equals("processing", true)) {
                                OutlinedButton(
                                    enabled = busyRef == null,
                                    onClick = {
                                        scope.launch {
                                            busyRef = item.clientRef
                                            val (fresh, err) = engine.fetchQrisTransferDetail(item.clientRef)
                                            busyRef = null
                                            if (fresh != null) {
                                                if (!fresh.status.equals("processing", true)) onBalanceUpdated()
                                                load()
                                            } else Toast.makeText(context, err ?: "Gagal memeriksa status", Toast.LENGTH_SHORT).show()
                                        }
                                    },
                                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 42.dp)
                                ) { Text("Periksa Status") }
                            } else if (item.status.equals("success", true)) {
                                OutlinedButton(
                                    enabled = busyRef == null,
                                    onClick = {
                                        scope.launch {
                                            busyRef = item.clientRef
                                            val (rcp, err) = engine.fetchQrisTransferReceipt(item.clientRef)
                                            busyRef = null
                                            if (rcp != null) onOpenReceipt(rcp)
                                            else Toast.makeText(context, err ?: "Struk belum tersedia", Toast.LENGTH_SHORT).show()
                                        }
                                    },
                                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 42.dp)
                                ) {
                                    Icon(Icons.Rounded.ReceiptLong, contentDescription = null, modifier = Modifier.size(16.dp))
                                    Spacer(Modifier.width(6.dp))
                                    Text("Cetak Struk")
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun QrisKvRow(label: String, value: String) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
        Text(label, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Spacer(Modifier.width(12.dp))
        Text(value, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold)
    }
}

internal fun decodeQrisFromYPlane(
    yBytes: ByteArray,
    width: Int,
    height: Int,
    frameIndex: Int,
    reader: QRCodeReader,
    hints: Map<DecodeHintType, Any>
): String? {
    if (width <= 0 || height <= 0 || yBytes.size < width * height) return null
    val scanFullFrame = (frameIndex % 4 == 3)
    val left: Int
    val top: Int
    val cropW: Int
    val cropH: Int
    if (scanFullFrame) {
        left = 0
        top = 0
        cropW = width
        cropH = height
    } else {
        val side = (minOf(width, height) * 0.70f).toInt().coerceAtLeast(1)
        cropW = side.coerceAtMost(width)
        cropH = side.coerceAtMost(height)
        left = ((width - cropW) / 2).coerceAtLeast(0)
        top = ((height - cropH) / 2).coerceAtLeast(0)
    }

    val source = PlanarYUVLuminanceSource(
        yBytes, width, height,
        left, top, cropW, cropH, false
    )
    return try {
        val txt = reader.decode(BinaryBitmap(HybridBinarizer(source)), hints).text
        txt?.takeIf { it.isNotBlank() }
    } catch (_: NotFoundException) {
        reader.reset()
        try {
            val txt = reader.decode(BinaryBitmap(GlobalHistogramBinarizer(source)), hints).text
            txt?.takeIf { it.isNotBlank() }
        } catch (_: Exception) {
            null
        }
    } catch (_: Exception) {
        null
    } finally {
        reader.reset()
    }
}

internal fun computeQrBitmapSampleSize(rawWidth: Int, rawHeight: Int, maxDimPx: Int = 1024): Int {
    val maxSide = maxOf(rawWidth, rawHeight)
    if (maxSide <= 0) return 1
    var sample = 1
    while (maxSide / sample > maxDimPx) {
        sample *= 2
    }
    return sample
}

private fun decodeQrFromBitmapUri(context: android.content.Context, uri: android.net.Uri): String? {
    return runCatching {
        val maxImageBytes = 12 * 1024 * 1024
        val raw = context.contentResolver.openInputStream(uri)?.use { input ->
            val out = java.io.ByteArrayOutputStream()
            val buf = ByteArray(16384)
            var total = 0
            while (true) {
                val read = input.read(buf)
                if (read <= 0) break
                total += read
                if (total > maxImageBytes) return null
                out.write(buf, 0, read)
            }
            out.toByteArray()
        } ?: return null

        val boundsOpts = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        BitmapFactory.decodeByteArray(raw, 0, raw.size, boundsOpts)
        if (boundsOpts.outWidth <= 0 || boundsOpts.outHeight <= 0) return null

        val sample = computeQrBitmapSampleSize(boundsOpts.outWidth, boundsOpts.outHeight, 1024)
        val decodeOpts = BitmapFactory.Options().apply {
            inSampleSize = sample
            inPreferredConfig = Bitmap.Config.ARGB_8888
        }
        val bmp = BitmapFactory.decodeByteArray(raw, 0, raw.size, decodeOpts) ?: return null
        val maxDim = 1024f
        val scale = minOf(maxDim / bmp.width.toFloat(), maxDim / bmp.height.toFloat(), 1f)
        val target = if (scale < 1f) {
            Bitmap.createScaledBitmap(bmp, (bmp.width * scale).toInt().coerceAtLeast(1), (bmp.height * scale).toInt().coerceAtLeast(1), true)
        } else bmp
        try {
            val pixels = IntArray(target.width * target.height)
            target.getPixels(pixels, 0, target.width, 0, 0, target.width, target.height)
            val source = RGBLuminanceSource(target.width, target.height, pixels)
            QRCodeReader().decode(BinaryBitmap(HybridBinarizer(source))).text
        } finally {
            if (target !== bmp && !bmp.isRecycled) bmp.recycle()
            if (!target.isRecycled) target.recycle()
        }
    }.getOrNull()
}

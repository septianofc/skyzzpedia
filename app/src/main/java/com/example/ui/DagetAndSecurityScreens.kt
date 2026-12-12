package com.example.ui

import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import android.widget.Toast
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.defaultMinSize
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.Share
import com.example.ui.theme.Bluetooth
import com.example.ui.theme.CardGiftcard
import com.example.ui.theme.ContentCopy
import com.example.ui.theme.GppBad
import com.example.ui.theme.Print
import com.example.ui.theme.Sync
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Tab
import androidx.compose.material3.TabRow
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import com.example.core.BluetoothPrinterManager
import com.example.core.DagetHistoryItem
import com.example.core.DagetInfo
import com.example.core.PairedPrinter
import com.example.core.SkyzzEngine
import com.example.core.SkyzzFormatters
import com.example.core.SuspendedAccountInfo
import kotlinx.coroutines.launch

@Composable
fun SkyzzDagetScreen(
    engine: SkyzzEngine,
    initialCode: String = "",
    isLoggedIn: Boolean,
    onRequireLogin: () -> Unit,
    onBalanceUpdated: () -> Unit,
    onShare: (String, String) -> Unit,
    onCopy: (String) -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var tab by remember { mutableIntStateOf(0) }

    // Claim tab state
    var codeInput by remember { mutableStateOf(initialCode) }
    var dagetInfo by remember { mutableStateOf<DagetInfo?>(null) }
    var pinInput by remember { mutableStateOf("") }
    var claimLoading by remember { mutableStateOf(false) }
    var claimSuccessAmount by remember { mutableStateOf<Long?>(null) }

    // Create tab state
    var createTitle by remember { mutableStateOf("Skyzz Daget Bagi-Bagi") }
    var createAmount by remember { mutableStateOf("10000") }
    var createQuota by remember { mutableStateOf("5") }
    var createSplit by remember { mutableStateOf("random") }
    var createStyle by remember { mutableStateOf("ocean") }
    var createVisibility by remember { mutableStateOf("private") }
    var createNote by remember { mutableStateOf("Semoga berkah!") }
    var createPin by remember { mutableStateOf("") }
    var createTrxPin by remember { mutableStateOf("") }
    var createdDaget by remember { mutableStateOf<DagetInfo?>(null) }

    // Public feed & History state
    var publicDagets by remember { mutableStateOf<List<DagetInfo>>(emptyList()) }
    var publicLoading by remember { mutableStateOf(false) }
    var history by remember { mutableStateOf<List<DagetHistoryItem>>(emptyList()) }

    fun loadDaget(codeStr: String) {
        if (codeStr.isBlank()) return
        scope.launch {
            claimLoading = true
            claimSuccessAmount = null
            val (info, err) = engine.fetchDagetDetail(codeStr)
            dagetInfo = info
            if (err != null) Toast.makeText(context, err, Toast.LENGTH_SHORT).show()
            claimLoading = false
        }
    }

    fun loadPublicFeed() {
        scope.launch {
            publicLoading = true
            val (list, err) = engine.fetchPublicDagets()
            publicDagets = list
            publicLoading = false
            if (err != null && list.isEmpty()) {
                Toast.makeText(context, err, Toast.LENGTH_SHORT).show()
            }
        }
    }

    LaunchedEffect(initialCode) {
        if (initialCode.isNotBlank()) loadDaget(initialCode)
    }

    LaunchedEffect(tab) {
        if (tab == 1) {
            loadPublicFeed()
        } else if (tab == 3 && isLoggedIn) {
            val (h, _) = engine.fetchDagetHistory()
            history = h
        }
    }

    Column(Modifier.fillMaxSize()) {
        TabRow(selectedTabIndex = tab) {
            Tab(selected = tab == 0, onClick = { tab = 0 }, text = { Text("Klaim") })
            Tab(selected = tab == 1, onClick = { tab = 1 }, text = { Text("Publik") }, modifier = Modifier.testTag("daget_tab_public"))
            Tab(selected = tab == 2, onClick = { tab = 2 }, text = { Text("Buat") })
            Tab(selected = tab == 3, onClick = { tab = 3 }, text = { Text("Riwayat") })
        }

        Column(
            modifier = Modifier
                .fillMaxSize()
                .verticalScroll(rememberScrollState())
                .padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp)
        ) {
            when (tab) {
                0 -> {
                    val claimGrad = dagetStyleColors(dagetInfo?.customStyle ?: "ocean")
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(20.dp))
                            .background(Brush.linearGradient(claimGrad))
                            .padding(18.dp)
                    ) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Icon(Icons.Rounded.CardGiftcard, contentDescription = null, tint = Color.White, modifier = Modifier.size(40.dp))
                            Spacer(Modifier.width(12.dp))
                            Column {
                                Text("SKYZZ DAGET", color = Color.White, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold)
                                Text("Klaim saldo kejutan langsung ke dompet Skyzz Pedia Anda.", color = Color.White.copy(alpha = 0.9f), style = MaterialTheme.typography.bodySmall)
                            }
                        }
                    }

                    OutlinedTextField(
                        value = codeInput,
                        onValueChange = { codeInput = it },
                        label = { Text("Masukkan Kode atau Tempel Link Daget") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth().testTag("daget_code_input")
                    )
                    Button(
                        enabled = !claimLoading && codeInput.isNotBlank(),
                        onClick = { loadDaget(codeInput) },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("daget_check_btn")
                    ) {
                        if (claimLoading) CircularProgressIndicator(Modifier.size(18.dp), color = Color.White, strokeWidth = 2.dp)
                        else Text("Cek Amplop Daget", fontWeight = FontWeight.Bold)
                    }

                    val dg = dagetInfo
                    if (dg != null) {
                        Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                    Text(dg.title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                                    StatusPill(dg.status)
                                }
                                if (dg.note.isNotBlank()) Text(dg.note, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                Text("Dari: ${dg.creatorName} • Mode: ${dg.splitType.uppercase()}", style = MaterialTheme.typography.labelMedium)
                                val ratio = if (dg.maxClaims > 0) (dg.claimedCount.toFloat() / dg.maxClaims.toFloat()).coerceIn(0f, 1f) else 1f
                                LinearProgressIndicator(progress = { ratio }, modifier = Modifier.fillMaxWidth().height(8.dp).clip(RoundedCornerShape(99.dp)))
                                Text("Terklaim ${dg.claimedCount} dari ${dg.maxClaims} kuota", style = MaterialTheme.typography.labelSmall)

                                if (dg.requiresPin && !dg.alreadyClaimed) {
                                    OutlinedTextField(
                                        value = pinInput,
                                        onValueChange = { if (it.length <= 6 && it.all(Char::isDigit)) pinInput = it },
                                        label = { Text("PIN Daget (wajib diisi)") },
                                        visualTransformation = PasswordVisualTransformation(),
                                        singleLine = true,
                                        modifier = Modifier.fillMaxWidth()
                                    )
                                }

                                when {
                                    claimSuccessAmount != null -> {
                                        Surface(color = Color(0xFFDCFCE7), shape = RoundedCornerShape(12.dp), modifier = Modifier.fillMaxWidth()) {
                                            Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
                                                Icon(Icons.Rounded.CheckCircle, contentDescription = null, tint = Color(0xFF15803D))
                                                Spacer(Modifier.width(8.dp))
                                                Text("Selamat! Anda mendapatkan ${SkyzzFormatters.formatIdr(claimSuccessAmount!!)}", fontWeight = FontWeight.Bold, color = Color(0xFF15803D))
                                            }
                                        }
                                    }
                                    dg.alreadyClaimed -> {
                                        Text("Anda sudah mengklaim Daget ini (${SkyzzFormatters.formatIdr(dg.myClaimAmount)}).", color = MaterialTheme.colorScheme.primary, fontWeight = FontWeight.Bold)
                                    }
                                    !isLoggedIn -> {
                                        Button(onClick = onRequireLogin, shape = RoundedCornerShape(14.dp), modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 50.dp)) {
                                            Text("Masuk Akun untuk Klaim Daget", fontWeight = FontWeight.Bold)
                                        }
                                    }
                                    dg.status == "active" && dg.claimedCount < dg.maxClaims -> {
                                        Button(
                                            enabled = !claimLoading,
                                            onClick = {
                                                scope.launch {
                                                    claimLoading = true
                                                    val (res, err) = engine.claimDaget(dg.code, pinInput)
                                                    claimLoading = false
                                                    if (res != null) {
                                                        claimSuccessAmount = res.amount
                                                        Toast.makeText(context, res.message, Toast.LENGTH_LONG).show()
                                                        onBalanceUpdated()
                                                        loadDaget(dg.code)
                                                    } else {
                                                        Toast.makeText(context, err ?: "Gagal klaim Daget", Toast.LENGTH_LONG).show()
                                                    }
                                                }
                                            },
                                            shape = RoundedCornerShape(14.dp),
                                            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 52.dp).testTag("daget_claim_btn")
                                        ) {
                                            Text("KLAIM SEKARANG", fontWeight = FontWeight.ExtraBold)
                                        }
                                    }
                                    else -> Text("Kuota Daget ini sudah habis atau tidak aktif.", color = MaterialTheme.colorScheme.error)
                                }
                            }
                        }
                    }
                }

                1 -> {
                    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.SpaceBetween) {
                        Text("Amplop Daget Publik", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold)
                        TextButton(onClick = { loadPublicFeed() }) { Text("Segarkan") }
                    }
                    when {
                        publicLoading -> Box(Modifier.fillMaxWidth().padding(32.dp), contentAlignment = Alignment.Center) {
                            CircularProgressIndicator()
                        }
                        publicDagets.isEmpty() -> Card(shape = RoundedCornerShape(18.dp)) {
                            Column(Modifier.padding(20.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                                Text("Belum ada Skyzz Daget publik yang aktif saat ini.", color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
                            }
                        }
                        else -> publicDagets.forEach { item ->
                            val envGrad = listOf(Color(0xFFC81E1E), Color(0xFFEA580C), Color(0xFFD97706))
                            Card(
                                shape = RoundedCornerShape(20.dp),
                                modifier = Modifier.fillMaxWidth().testTag("daget_public_card_${item.code}")
                            ) {
                                Box(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .background(Brush.linearGradient(envGrad))
                                        .padding(16.dp)
                                ) {
                                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                            Surface(color = Color(0xFFFEF08A), shape = CircleShape) {
                                                Icon(
                                                    Icons.Rounded.CardGiftcard,
                                                    contentDescription = "Amplop Daget",
                                                    tint = Color(0xFFB91C1C),
                                                    modifier = Modifier.padding(8.dp).size(22.dp)
                                                )
                                            }
                                            Spacer(Modifier.width(10.dp))
                                            Column(Modifier.weight(1f)) {
                                                Text(item.title, color = Color.White, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold)
                                                Text("Dari ${item.creatorName} • Mode ${item.splitType.uppercase()}", color = Color.White.copy(alpha = 0.88f), style = MaterialTheme.typography.labelSmall)
                                            }
                                            Surface(color = Color.White.copy(alpha = 0.2f), shape = RoundedCornerShape(99.dp)) {
                                                Text(
                                                    text = "Sisa ${item.remainingSlots}/${item.maxClaims}",
                                                    color = Color.White,
                                                    style = MaterialTheme.typography.labelSmall,
                                                    fontWeight = FontWeight.Bold,
                                                    modifier = Modifier.padding(horizontal = 10.dp, vertical = 4.dp)
                                                )
                                            }
                                        }
                                        if (item.note.isNotBlank()) {
                                            Text("\"${item.note}\"", color = Color.White.copy(alpha = 0.92f), style = MaterialTheme.typography.bodySmall)
                                        }
                                        Button(
                                            onClick = {
                                                codeInput = item.code
                                                tab = 0
                                                loadDaget(item.code)
                                            },
                                            colors = ButtonDefaults.buttonColors(containerColor = Color(0xFFFEF08A), contentColor = Color(0xFF991B1B)),
                                            shape = RoundedCornerShape(14.dp),
                                            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 46.dp).testTag("daget_public_open_${item.code}")
                                        ) {
                                            Text("Buka Amplop Sekarang", fontWeight = FontWeight.ExtraBold)
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                2 -> {
                    if (!isLoggedIn) {
                        Card(shape = RoundedCornerShape(18.dp)) {
                            Column(Modifier.padding(20.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                                Text("Login Diperlukan", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                                Spacer(Modifier.height(6.dp))
                                Text("Masuk dengan akun Skyzz Pedia untuk membuat tautan saldo Skyzz Daget.", textAlign = TextAlign.Center, style = MaterialTheme.typography.bodySmall)
                                Spacer(Modifier.height(14.dp))
                                Button(onClick = onRequireLogin) { Text("Masuk Sekarang") }
                            }
                        }
                    } else {
                        OutlinedTextField(value = createTitle, onValueChange = { createTitle = it }, label = { Text("Judul Daget") }, modifier = Modifier.fillMaxWidth())
                        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            OutlinedTextField(
                                value = createAmount,
                                onValueChange = { if (it.all(Char::isDigit)) createAmount = it },
                                label = { Text("Total Saldo (Rp)") },
                                modifier = Modifier.weight(1f)
                            )
                            OutlinedTextField(
                                value = createQuota,
                                onValueChange = { if (it.all(Char::isDigit)) createQuota = it },
                                label = { Text("Kuota Penerima") },
                                modifier = Modifier.weight(1f)
                            )
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            FilterChip(selected = createSplit == "random", onClick = { createSplit = "random" }, label = { Text("Acak (Random)") })
                            FilterChip(selected = createSplit == "equal", onClick = { createSplit = "equal" }, label = { Text("Rata (Equal)") })
                        }
                        Text("Visibilitas Amplop", style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.SemiBold)
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            FilterChip(
                                selected = createVisibility == "private",
                                onClick = { createVisibility = "private" },
                                label = { Text("Privat (Via Link)") }
                            )
                            FilterChip(
                                selected = createVisibility == "public",
                                onClick = { createVisibility = "public" },
                                label = { Text("Publik (Feed Daget)") }
                            )
                        }
                        Text("Tema Kartu Daget", style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.SemiBold)
                        Row(
                            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            listOf(
                                "ocean" to "Ocean",
                                "sunset" to "Sunset",
                                "emerald" to "Emerald",
                                "royal" to "Royal",
                                "gold" to "Gold"
                            ).forEach { (styleKey, styleLabel) ->
                                FilterChip(
                                    selected = createStyle == styleKey,
                                    onClick = { createStyle = styleKey },
                                    label = { Text(styleLabel) }
                                )
                            }
                        }
                        OutlinedTextField(value = createNote, onValueChange = { createNote = it }, label = { Text("Ucapan / Catatan") }, modifier = Modifier.fillMaxWidth())
                        OutlinedTextField(
                            value = createPin,
                            onValueChange = { if (it.length <= 6 && it.all(Char::isDigit)) createPin = it },
                            label = { Text("PIN Klaim Opsional (kosongkan jika publik)") },
                            visualTransformation = PasswordVisualTransformation(),
                            modifier = Modifier.fillMaxWidth()
                        )
                        OutlinedTextField(
                            value = createTrxPin,
                            onValueChange = { if (it.length <= 6 && it.all(Char::isDigit)) createTrxPin = it },
                            label = { Text("PIN Transaksi Anda (jika aktif)") },
                            visualTransformation = PasswordVisualTransformation(),
                            modifier = Modifier.fillMaxWidth()
                        )
                        Button(
                            enabled = !claimLoading,
                            onClick = {
                                val amt = createAmount.toLongOrNull() ?: 0L
                                val q = createQuota.toIntOrNull() ?: 1
                                scope.launch {
                                    claimLoading = true
                                    val (created, err) = engine.createDaget(
                                        title = createTitle,
                                        totalAmount = amt,
                                        maxClaims = q,
                                        splitType = createSplit,
                                        note = createNote,
                                        pin = createPin,
                                        trxPin = createTrxPin,
                                        customStyle = createStyle,
                                        visibility = createVisibility
                                    )
                                    claimLoading = false
                                    if (created != null) {
                                        createdDaget = created
                                        onBalanceUpdated()
                                        Toast.makeText(context, "Skyzz Daget berhasil dibuat!", Toast.LENGTH_SHORT).show()
                                    } else {
                                        Toast.makeText(context, err ?: "Gagal membuat Daget", Toast.LENGTH_LONG).show()
                                    }
                                }
                            },
                            shape = RoundedCornerShape(14.dp),
                            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 52.dp).testTag("daget_create_btn")
                        ) {
                            Text("Buat & Potong Saldo Sekarang", fontWeight = FontWeight.Bold)
                        }

                        createdDaget?.let { cd ->
                            Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer)) {
                                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                    Text("Tautan Skyzz Daget Siap Dibagikan!", fontWeight = FontWeight.Bold)
                                    Text(cd.shareUrl, style = MaterialTheme.typography.bodySmall)
                                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                        Button(onClick = { onShare("Skyzz Daget: ${cd.title}", "Klaim saldo Skyzz Daget di sini: ${cd.shareUrl}") }, modifier = Modifier.weight(1f)) {
                                            Icon(Icons.Rounded.Share, contentDescription = null)
                                            Spacer(Modifier.width(6.dp))
                                            Text("Bagikan")
                                        }
                                        OutlinedButton(onClick = { onCopy(cd.shareUrl) }, modifier = Modifier.weight(1f)) {
                                            Icon(Icons.Rounded.ContentCopy, contentDescription = null)
                                            Spacer(Modifier.width(6.dp))
                                            Text("Salin")
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                3 -> {
                    if (!isLoggedIn) {
                        Button(onClick = onRequireLogin, modifier = Modifier.fillMaxWidth()) { Text("Masuk untuk Melihat Riwayat Daget") }
                    } else if (history.isEmpty()) {
                        Text("Belum ada riwayat klaim atau pembuatan Skyzz Daget.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                    } else {
                        history.forEach { item ->
                            Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                                Row(Modifier.fillMaxWidth().padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                                    Column(Modifier.weight(1f)) {
                                        Text(item.title, fontWeight = FontWeight.Bold)
                                        Text("${if (item.isCreator) "Dibuat" else "Diklaim"} • ${item.code} • ${item.date}", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                    }
                                    Column(horizontalAlignment = Alignment.End) {
                                        Text(SkyzzFormatters.formatIdr(item.amount), fontWeight = FontWeight.ExtraBold, color = MaterialTheme.colorScheme.primary)
                                        if (item.shareUrl.isNotBlank()) {
                                            TextButton(onClick = { onShare(item.title, item.shareUrl) }) { Text("Bagikan") }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

private fun dagetStyleColors(style: String): List<Color> {
    return when (style.lowercase()) {
        "sunset" -> listOf(Color(0xFFEA580C), Color(0xFFDB2777))
        "emerald" -> listOf(Color(0xFF059669), Color(0xFF0D9488))
        "royal" -> listOf(Color(0xFF4F46E5), Color(0xFF7C3AED))
        "gold" -> listOf(Color(0xFFB45309), Color(0xFFD97706))
        else -> listOf(Color(0xFF0284C7), Color(0xFF1D4ED8))
    }
}

@Composable
fun SuspendedAccountScreen(
    engine: SkyzzEngine,
    info: SuspendedAccountInfo,
    onContactSupport: () -> Unit,
    onLogout: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val actionGuard = rememberUiActionGuard()
    var appealMessage by remember { mutableStateOf("") }
    var submitting by remember { mutableStateOf(false) }
    var submitted by remember { mutableStateOf(false) }
    val isPermanent = info.suspensionType.equals("permanent", ignoreCase = true)

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .statusBarsPadding()
            .verticalScroll(rememberScrollState())
            .padding(20.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(14.dp)
    ) {
        Spacer(Modifier.height(12.dp))
        Box(
            modifier = Modifier.size(74.dp).clip(CircleShape).background(MaterialTheme.colorScheme.errorContainer),
            contentAlignment = Alignment.Center
        ) {
            Icon(Icons.Rounded.GppBad, contentDescription = null, tint = MaterialTheme.colorScheme.error, modifier = Modifier.size(40.dp))
        }
        Text("Akun Diblokir", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
        StatusPill(if (isPermanent) "BLOKIR PERMANEN" else "BLOKIR SEMENTARA")

        Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (info.email.isNotBlank()) {
                    Text("Email: ${info.email}", fontWeight = FontWeight.Bold)
                }
                Text("Tanggal Pemblokiran: ${info.suspendedAt.ifBlank { "-" }}", style = MaterialTheme.typography.bodySmall)
                Text("Alasan: ${info.reason}", style = MaterialTheme.typography.bodyMedium)
            }
        }

        if (!isPermanent) {
            Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text("Ajukan Banding Akun", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                    if (submitted) {
                        Text("Permintaan banding Anda telah dikirim dan sedang ditinjau oleh admin Skyzz Pedia.", color = Color(0xFF15803D), fontWeight = FontWeight.SemiBold)
                    } else {
                        OutlinedTextField(
                            value = appealMessage,
                            onValueChange = { appealMessage = it },
                            label = { Text("Jelaskan kronologi & alasan banding Anda") },
                            minLines = 3,
                            modifier = Modifier.fillMaxWidth().testTag("appeal_message_input")
                        )
                        Button(
                            enabled = !submitting && appealMessage.trim().length >= 10,
                            onClick = {
                                actionGuard.runGuarded {
                                    scope.launch {
                                        submitting = true
                                        val (ok, msg) = engine.submitAppeal(info.email, appealMessage.trim())
                                        submitting = false
                                        Toast.makeText(context, msg, Toast.LENGTH_LONG).show()
                                        if (ok) submitted = true
                                    }
                                }
                            },
                            shape = RoundedCornerShape(14.dp),
                            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("appeal_submit_btn")
                        ) {
                            Text("Kirim Banding ke Admin")
                        }
                    }
                }
            }
        } else {
            Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.errorContainer.copy(alpha = 0.45f))) {
                Text(
                    "Pemblokiran ini bersifat permanen. Silakan hubungi layanan bantuan resmi apabila memerlukan informasi lebih lanjut.",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onErrorContainer,
                    modifier = Modifier.padding(14.dp)
                )
            }
        }

        OutlinedButton(
            onClick = { actionGuard.runGuarded { onContactSupport() } },
            shape = RoundedCornerShape(14.dp),
            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp)
        ) {
            Text("Hubungi CS Skyzz Pedia")
        }
        TextButton(
            onClick = { actionGuard.runGuarded { onLogout() } },
            modifier = Modifier.testTag("suspended_logout_btn")
        ) {
            Text("Keluar Akun")
        }
    }
}

@Composable
fun PermissionsAndPrinterScreen(engine: SkyzzEngine) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val hasBluetooth = remember { BluetoothPrinterManager.isBluetoothHardwareSupported(context) }

    var notifGranted by remember {
        mutableStateOf(
            Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU ||
                ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED
        )
    }
    var cameraGranted by remember {
        mutableStateOf(ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED)
    }
    var btGranted by remember { mutableStateOf(BluetoothPrinterManager.hasConnectPermission(context)) }
    var pairedPrinters by remember { mutableStateOf<List<PairedPrinter>>(emptyList()) }
    var btError by remember { mutableStateOf<String?>(null) }
    var selectedAddr by remember { mutableStateOf(engine.getPreferredPrinterAddress()) }
    var selectedName by remember { mutableStateOf(engine.getPreferredPrinterName()) }
    var paperMm by remember { mutableIntStateOf(engine.getPreferredPaperWidth()) }
    var syncing by remember { mutableStateOf(false) }

    val notifLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { notifGranted = it }
    val camLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { cameraGranted = it }
    val btLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { res ->
        btGranted = res.values.all { it }
        if (btGranted) {
            val (list, err) = BluetoothPrinterManager.getPairedPrinters(context)
            pairedPrinters = list
            btError = err
        }
    }

    LaunchedEffect(btGranted) {
        if (hasBluetooth && btGranted) {
            val (list, err) = BluetoothPrinterManager.getPairedPrinters(context)
            pairedPrinters = list
            btError = err
        }
    }

    Column(
        modifier = Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        // Device ID & FCM Sync Card
        Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("Identitas Perangkat & FCM Push", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                Text("Device UUID: ${engine.getDeviceUuid()}", style = MaterialTheme.typography.bodySmall)
                val fcm = engine.getSavedFcmToken()
                Text(
                    text = if (fcm.isNotBlank()) "FCM Token: ${fcm.take(24)}... (Tersimpan)" else "Status FCM: Device UUID terdaftar (Token FCM aktif otomatis saat Firebase terpasang)",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
                Button(
                    enabled = !syncing,
                    onClick = {
                        scope.launch {
                            syncing = true
                            val ok = engine.syncDeviceAndFcmToken()
                            syncing = false
                            Toast.makeText(context, if (ok) "Device ID & FCM tersinkron ke server!" else "Gagal sinkronisasi", Toast.LENGTH_SHORT).show()
                        }
                    },
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.fillMaxWidth().testTag("sync_fcm_btn")
                ) {
                    Icon(Icons.Rounded.Sync, contentDescription = null)
                    Spacer(Modifier.width(8.dp))
                    Text("Sinkronkan Device ID & FCM Sekarang")
                }
            }
        }

        // Permissions Center Card
        Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text("Pusat Izin Minimal (Google Play Compliant)", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                PermissionRow("Notifikasi Push", notifGranted) {
                    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) notifLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
                }
                PermissionRow("Kamera (Scan QRIS)", cameraGranted) {
                    camLauncher.launch(Manifest.permission.CAMERA)
                }
                if (hasBluetooth) {
                    PermissionRow("Bluetooth Printer Thermal", btGranted) {
                        val perms = BluetoothPrinterManager.requiredBluetoothPermissions()
                        if (perms.isNotEmpty()) btLauncher.launch(perms)
                    }
                }
            }
        }

        // Bluetooth Thermal Printer Setup Card (hidden automatically if device lacks Bluetooth)
        if (hasBluetooth) {
            Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Icon(Icons.Rounded.Bluetooth, contentDescription = null, tint = MaterialTheme.colorScheme.primary)
                        Spacer(Modifier.width(8.dp))
                        Text("Printer Thermal Bluetooth (ESC/POS)", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        FilterChip(selected = paperMm == 58, onClick = { paperMm = 58; if (selectedAddr.isNotBlank()) engine.savePreferredPrinter(selectedAddr, selectedName, 58) }, label = { Text("Kertas 58mm") })
                        FilterChip(selected = paperMm == 80, onClick = { paperMm = 80; if (selectedAddr.isNotBlank()) engine.savePreferredPrinter(selectedAddr, selectedName, 80) }, label = { Text("Kertas 80mm") })
                    }
                    if (!btGranted) {
                        Button(onClick = {
                            val perms = BluetoothPrinterManager.requiredBluetoothPermissions()
                            if (perms.isNotEmpty()) btLauncher.launch(perms)
                        }, modifier = Modifier.fillMaxWidth()) { Text("Izinkan Akses Bluetooth") }
                    } else {
                        if (btError != null) Text(btError!!, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
                        pairedPrinters.forEach { dev ->
                            val isSel = dev.address == selectedAddr
                            OutlinedButton(
                                onClick = {
                                    selectedAddr = dev.address
                                    selectedName = dev.name
                                    engine.savePreferredPrinter(dev.address, dev.name, paperMm)
                                    Toast.makeText(context, "Printer dipilih: ${dev.name}", Toast.LENGTH_SHORT).show()
                                },
                                modifier = Modifier.fillMaxWidth()
                            ) {
                                Text(if (isSel) "✓ ${dev.name} (${dev.address})" else "${dev.name} (${dev.address})")
                            }
                        }
                        if (selectedAddr.isNotBlank()) {
                            Button(
                                onClick = {
                                    scope.launch {
                                        val (_, msg) = BluetoothPrinterManager.printTestReceipt(context, selectedAddr, paperMm)
                                        Toast.makeText(context, msg, Toast.LENGTH_LONG).show()
                                    }
                                },
                                shape = RoundedCornerShape(12.dp),
                                modifier = Modifier.fillMaxWidth().testTag("bt_test_print_btn")
                            ) {
                                Icon(Icons.Rounded.Print, contentDescription = null)
                                Spacer(Modifier.width(8.dp))
                                Text("Uji Cetak Struk ($selectedName)")
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun PermissionRow(label: String, granted: Boolean, onRequest: () -> Unit) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.SpaceBetween) {
        Text(label, style = MaterialTheme.typography.bodyMedium)
        if (granted) {
            StatusPill("DIIZINKAN")
        } else {
            OutlinedButton(onClick = onRequest, shape = RoundedCornerShape(10.dp)) { Text("Izinkan") }
        }
    }
}

@Composable
fun AutoAccountDeletionDialog(
    hasTrxPin: Boolean,
    onDismiss: () -> Unit,
    onConfirmDelete: (password: String, pin: String, reason: String) -> Unit
) {
    var password by remember { mutableStateOf("") }
    var pin by remember { mutableStateOf("") }
    var reason by remember { mutableStateOf("") }
    var confirmed by remember { mutableStateOf(false) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Hapus Akun Permanen (Otomatis)", fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.error) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(
                    "Penghapusan akun dilakukan secara otomatis dan permanen segera setelah verifikasi. Seluruh sesi login, perangkat, dan data pribadi Anda akan dihapus, sedangkan catatan transaksi keuangan dianonimkan untuk audit.",
                    style = MaterialTheme.typography.bodySmall
                )
                OutlinedTextField(
                    value = password,
                    onValueChange = { password = it },
                    label = { Text("Password Akun Anda") },
                    visualTransformation = PasswordVisualTransformation(),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth().testTag("delete_account_password")
                )
                if (hasTrxPin) {
                    OutlinedTextField(
                        value = pin,
                        onValueChange = { if (it.length <= 6 && it.all(Char::isDigit)) pin = it },
                        label = { Text("Atau PIN Transaksi (6 digit)") },
                        visualTransformation = PasswordVisualTransformation(),
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                }
                OutlinedTextField(
                    value = reason,
                    onValueChange = { reason = it },
                    label = { Text("Alasan penghapusan (opsional)") },
                    modifier = Modifier.fillMaxWidth()
                )
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Checkbox(checked = confirmed, onCheckedChange = { confirmed = it })
                    Text("Saya paham penghapusan ini permanen & tidak bisa dibatalkan.", style = MaterialTheme.typography.bodySmall)
                }
            }
        },
        confirmButton = {
            Button(
                enabled = confirmed && (password.length >= 6 || pin.length == 6),
                colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error),
                onClick = { onConfirmDelete(password, pin, reason.ifBlank { "Penghapusan akun mandiri dari aplikasi" }) },
                modifier = Modifier.testTag("delete_account_confirm_btn")
            ) { Text("Hapus Permanen") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Batal") } }
    )
}

@Composable
fun DeviceBlockedScreen(
    engine: SkyzzEngine,
    onRetryBoot: () -> Unit,
    onContactOwner: () -> Unit = {}
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val actionGuard = rememberUiActionGuard()
    var emailInput by remember { mutableStateOf("") }
    var reasonInput by remember { mutableStateOf("") }
    var submitting by remember { mutableStateOf(false) }
    var submitted by remember { mutableStateOf(false) }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .statusBarsPadding()
            .verticalScroll(rememberScrollState())
            .padding(20.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(14.dp)
    ) {
        Spacer(Modifier.height(16.dp))
        Box(
            modifier = Modifier.size(76.dp).clip(CircleShape).background(MaterialTheme.colorScheme.errorContainer),
            contentAlignment = Alignment.Center
        ) {
            Icon(Icons.Rounded.GppBad, contentDescription = "Perangkat Diblokir", tint = MaterialTheme.colorScheme.error, modifier = Modifier.size(40.dp))
        }
        Text("Perangkat Diblokir", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.ExtraBold)
        Text(
            text = "Perangkat Anda diblokir sehingga tidak dapat menggunakan aplikasi Skyzz Pedia. Silakan hubungi pemilik aplikasi untuk informasi lebih lanjut.",
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            textAlign = TextAlign.Center
        )

        Button(
            onClick = { actionGuard.runGuarded { onContactOwner() } },
            shape = RoundedCornerShape(14.dp),
            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("device_contact_owner_btn")
        ) {
            Text("Hubungi Pemilik Aplikasi", fontWeight = FontWeight.Bold)
        }

        Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text("Ajukan Banding Perangkat", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                if (submitted) {
                    Text(
                        "Banding perangkat Anda telah diterima dan sedang ditinjau oleh pemilik aplikasi.",
                        color = Color(0xFF15803D),
                        fontWeight = FontWeight.SemiBold
                    )
                } else {
                    OutlinedTextField(
                        value = emailInput,
                        onValueChange = { emailInput = it },
                        label = { Text("Email Akun (opsional)") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth().testTag("device_appeal_email_input")
                    )
                    OutlinedTextField(
                        value = reasonInput,
                        onValueChange = { reasonInput = it },
                        label = { Text("Alasan banding perangkat (min. 10 karakter)") },
                        minLines = 3,
                        modifier = Modifier.fillMaxWidth().testTag("device_appeal_reason_input")
                    )
                    Button(
                        enabled = !submitting && reasonInput.trim().length >= 10,
                        onClick = {
                            actionGuard.runGuarded {
                                scope.launch {
                                    submitting = true
                                    val (ok, msg) = engine.submitDeviceAppeal(emailInput, reasonInput)
                                    submitting = false
                                    Toast.makeText(context, msg, Toast.LENGTH_LONG).show()
                                    if (ok) submitted = true
                                }
                            }
                        },
                        shape = RoundedCornerShape(14.dp),
                        modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("device_appeal_submit_btn")
                    ) {
                        if (submitting) {
                            CircularProgressIndicator(Modifier.size(18.dp), color = Color.White, strokeWidth = 2.dp)
                        } else {
                            Text("Kirim Banding Perangkat", fontWeight = FontWeight.Bold)
                        }
                    }
                }
            }
        }

        OutlinedButton(
            onClick = { actionGuard.runGuarded { onRetryBoot() } },
            shape = RoundedCornerShape(14.dp),
            modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("device_appeal_recheck_btn")
        ) {
            Text("Periksa Status Perangkat")
        }
    }
}

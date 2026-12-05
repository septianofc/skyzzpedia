package com.example.ui.screens

import android.annotation.SuppressLint
import android.net.Uri
import android.webkit.JavascriptInterface
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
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
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.filled.Logout
import androidx.compose.material.icons.filled.Cloud
import androidx.compose.material.icons.filled.Code
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.DeleteForever
import androidx.compose.material.icons.filled.Gavel
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.PrivacyTip
import androidx.compose.material.icons.filled.Security
import androidx.compose.material.icons.filled.Stars
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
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
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalClipboardManager
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.example.R
import com.example.ui.SkyzzRoute
import com.example.ui.SkyzzUiState
import com.example.ui.theme.SkyzzOrange
import com.example.ui.theme.StatusError

@Composable
fun ProfileScreen(
    state: SkyzzUiState,
    onNavigate: (SkyzzRoute) -> Unit,
    onConvertPoints: (Int) -> Unit,
    onLogout: () -> Unit,
    onDeleteAccount: (String) -> Unit,
    onShowMessage: (String) -> Unit
) {
    val clipboard = LocalClipboardManager.current
    var showDeleteDialog by remember { mutableStateOf(false) }
    var deleteReason by remember { mutableStateOf("") }

    if (showDeleteDialog) {
        AlertDialog(
            onDismissRequest = { showDeleteDialog = false },
            title = { Text("Ajukan Penghapusan Akun") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text("Akun dan data pribadi Anda akan dijadwalkan untuk dihapus sesuai Kebijakan Privasi Skyzz Pedia.")
                    OutlinedTextField(
                        value = deleteReason,
                        onValueChange = { deleteReason = it },
                        label = { Text("Alasan (opsional)") },
                        modifier = Modifier.fillMaxWidth()
                    )
                }
            },
            confirmButton = {
                TextButton(onClick = {
                    showDeleteDialog = false
                    onDeleteAccount(deleteReason.ifBlank { "Permintaan penghapusan dari aplikasi" })
                }) { Text("Ajukan Hapus", color = StatusError) }
            },
            dismissButton = {
                TextButton(onClick = { showDeleteDialog = false }) { Text("Batal") }
            }
        )
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 110.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Card(shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                Column(modifier = Modifier.padding(18.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box(
                            modifier = Modifier.size(56.dp).clip(CircleShape).background(MaterialTheme.colorScheme.primaryContainer),
                            contentAlignment = Alignment.Center
                        ) {
                            Icon(Icons.Default.Person, contentDescription = null, tint = MaterialTheme.colorScheme.primary, modifier = Modifier.size(30.dp))
                        }
                        Spacer(modifier = Modifier.width(14.dp))
                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                text = state.member?.fullName ?: "Tamu Skyzz Pedia",
                                style = MaterialTheme.typography.titleLarge,
                                fontWeight = FontWeight.Bold
                            )
                            Text(
                                text = state.member?.email ?: "Belum login • Akses mode tamu aktif",
                                style = MaterialTheme.typography.bodyMedium,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        }
                    }

                    if (!state.isLoggedIn) {
                        Button(
                            onClick = { onNavigate(SkyzzRoute.Auth(false)) },
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier.fillMaxWidth().testTag("profile_login_btn")
                        ) { Text("Masuk / Daftar Member") }
                    } else {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Text("Referral: ${state.member?.referralCode ?: "-"}", fontWeight = FontWeight.Bold)
                            TextButton(onClick = {
                                clipboard.setText(AnnotatedString(state.member?.referralCode ?: ""))
                                onShowMessage("Kode referral disalin")
                            }) {
                                Icon(Icons.Default.ContentCopy, contentDescription = null, modifier = Modifier.size(16.dp))
                                Spacer(modifier = Modifier.width(4.dp))
                                Text("Salin")
                            }
                        }
                        if ((state.member?.points ?: 0) >= 10) {
                            Button(
                                onClick = { onConvertPoints(state.member?.points ?: 10) },
                                colors = ButtonDefaults.buttonColors(containerColor = SkyzzOrange),
                                modifier = Modifier.fillMaxWidth().testTag("profile_convert_points_btn")
                            ) {
                                Icon(Icons.Default.Stars, contentDescription = null)
                                Spacer(modifier = Modifier.width(6.dp))
                                Text("Tukar ${state.member?.points} ${state.config.features.pointName} ke Saldo")
                            }
                        }
                    }
                }
            }
        }

        item {
            ProfileMenuRow("Keamanan PIN & Biometrik", "Atur PIN Aplikasi 6 digit, PIN Transaksi & Biometrik", Icons.Default.Security, "menu_security") {
                onNavigate(SkyzzRoute.SecuritySettings)
            }
        }
        item {
            ProfileMenuRow("Server Hosting JSON API", state.session.serverBaseUrl, Icons.Default.Cloud, "menu_server") {
                onNavigate(SkyzzRoute.ServerSettings)
            }
        }
        item {
            ProfileMenuRow("Halaman Kustom Dinamis", "Buka halaman terpadu HTML/CSS/JS dari Web Admin", Icons.Default.Code, "menu_custom_page") {
                onNavigate(SkyzzRoute.CustomPage("beranda"))
            }
        }
        item {
            ProfileMenuRow("Kebijakan Privasi", "Google Play compliant privacy policy", Icons.Default.PrivacyTip, "menu_privacy") {
                onNavigate(SkyzzRoute.CustomPage("privacy-policy"))
            }
        }
        item {
            ProfileMenuRow("Kebijakan Layanan", "Ketentuan transaksi, saldo & refund", Icons.Default.Gavel, "menu_terms") {
                onNavigate(SkyzzRoute.CustomPage("kebijakan-layanan"))
            }
        }

        if (state.isLoggedIn) {
            item {
                ProfileMenuRow("Hapus Akun", "Ajukan penghapusan akun & data pribadi", Icons.Default.DeleteForever, "menu_delete_account", StatusError) {
                    showDeleteDialog = true
                }
            }
            item {
                OutlinedButton(
                    onClick = onLogout,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().height(48.dp).testTag("profile_logout_btn")
                ) {
                    Icon(Icons.AutoMirrored.Filled.Logout, contentDescription = null)
                    Spacer(modifier = Modifier.width(8.dp))
                    Text("Keluar Akun")
                }
            }
        }

        item {
            Text(
                text = "Skyzz Pedia ${state.config.app.version} • ${state.config.app.packageName}",
                style = MaterialTheme.typography.labelSmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                modifier = Modifier.padding(top = 6.dp)
            )
        }
    }
}

@Composable
private fun ProfileMenuRow(
    title: String,
    subtitle: String,
    icon: ImageVector,
    tag: String,
    tint: Color = MaterialTheme.colorScheme.primary,
    onClick: () -> Unit
) {
    Card(
        modifier = Modifier.fillMaxWidth().clickable(onClick = onClick).testTag(tag),
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)
    ) {
        Row(modifier = Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
            Icon(icon, contentDescription = null, tint = tint, modifier = Modifier.size(24.dp))
            Spacer(modifier = Modifier.width(12.dp))
            Column(modifier = Modifier.weight(1f)) {
                Text(title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                Text(subtitle, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1)
            }
            Icon(Icons.AutoMirrored.Filled.KeyboardArrowRight, contentDescription = null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

/**
 * Unified Custom Page Engine (renders single HTML+CSS+JS code block from hosting JSON)
 * with strictly scoped SkyzzBridge — NEVER exposes auth tokens or balance mutations.
 */
@OptIn(ExperimentalMaterial3Api::class)
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun CustomPageScreen(
    state: SkyzzUiState,
    onBack: () -> Unit,
    onNavigate: (SkyzzRoute) -> Unit,
    onHandleDeeplink: (Uri) -> Unit
) {
    BackHandler(onBack = onBack)
    val page = state.activeCustomPage

    Column(modifier = Modifier.fillMaxSize()) {
        TopAppBar(
            title = { Text(page?.name ?: "Halaman Kustom") },
            navigationIcon = {
                IconButton(onClick = onBack) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali")
                }
            }
        )
        if (page == null) {
            Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                Text("Memuat halaman kustom dari server JSON...")
            }
        } else {
            val fullHtml = remember(page.code, page.version) {
                """
                <!doctype html>
                <html lang="id">
                <head>
                  <meta charset="utf-8">
                  <meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
                </head>
                <body>${page.code}</body>
                </html>
                """.trimIndent()
            }

            AndroidView(
                modifier = Modifier.fillMaxSize().testTag("custom_page_webview"),
                factory = { ctx ->
                    WebView(ctx).apply {
                        settings.javaScriptEnabled = true
                        settings.domStorageEnabled = false
                        settings.allowFileAccess = false
                        settings.allowContentAccess = false
                        addJavascriptInterface(
                            object {
                                @JavascriptInterface fun openCategory(id: Int) { post { onNavigate(SkyzzRoute.CategoryProducts(id)) } }
                                @JavascriptInterface fun openTopup() { post { onNavigate(SkyzzRoute.Topup()) } }
                                @JavascriptInterface fun openQris() { post { onNavigate(SkyzzRoute.Qris) } }
                                @JavascriptInterface fun openHistory() { post { onNavigate(SkyzzRoute.History) } }
                                @JavascriptInterface fun openLogin() { post { onNavigate(SkyzzRoute.Auth(false)) } }
                                @JavascriptInterface fun openCustomPage(slug: String) { post { onNavigate(SkyzzRoute.CustomPage(slug)) } }
                            },
                            "SkyzzBridge"
                        )
                        webViewClient = object : WebViewClient() {
                            override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                                val u = request?.url ?: return false
                                if (u.scheme == "skyzzpedia") {
                                    onHandleDeeplink(u)
                                    return true
                                }
                                return false
                            }
                        }
                        loadDataWithBaseURL(state.config.app.websiteUrl, fullHtml, "text/html", "UTF-8", null)
                    }
                },
                update = { wv ->
                    wv.loadDataWithBaseURL(state.config.app.websiteUrl, fullHtml, "text/html", "UTF-8", null)
                }
            )
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AuthScreen(
    initialRegister: Boolean,
    isLoading: Boolean,
    onBack: () -> Unit,
    onLogin: (String, String) -> Unit,
    onRegister: (String, String, String, String, String) -> Unit
) {
    BackHandler(onBack = onBack)
    var isRegister by remember { mutableStateOf(initialRegister) }
    var fullName by remember { mutableStateOf("") }
    var emailOrPhone by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var referral by remember { mutableStateOf("") }

    Column(modifier = Modifier.fillMaxSize()) {
        TopAppBar(
            title = { Text(if (isRegister) "Daftar Member Skyzz Pedia" else "Masuk Member") },
            navigationIcon = {
                IconButton(onClick = onBack) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali")
                }
            }
        )
        LazyColumn(
            contentPadding = PaddingValues(20.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            item {
                Image(
                    painter = painterResource(R.drawable.logo_skyzz_pedia),
                    contentDescription = "Logo Skyzz Pedia",
                    modifier = Modifier.size(72.dp).clip(RoundedCornerShape(18.dp))
                )
            }
            if (isRegister) {
                item {
                    OutlinedTextField(
                        value = fullName,
                        onValueChange = { fullName = it },
                        label = { Text("Nama Lengkap") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth().testTag("auth_name_input")
                    )
                }
            }
            item {
                OutlinedTextField(
                    value = emailOrPhone,
                    onValueChange = { emailOrPhone = it },
                    label = { Text(if (isRegister) "Email" else "Email atau Nomor HP") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth().testTag("auth_identifier_input")
                )
            }
            if (isRegister) {
                item {
                    OutlinedTextField(
                        value = phone,
                        onValueChange = { phone = it },
                        label = { Text("Nomor WhatsApp / HP") },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth().testTag("auth_phone_input")
                    )
                }
            }
            item {
                OutlinedTextField(
                    value = password,
                    onValueChange = { password = it },
                    label = { Text("Kata Sandi") },
                    visualTransformation = PasswordVisualTransformation(),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth().testTag("auth_password_input")
                )
            }
            if (isRegister) {
                item {
                    OutlinedTextField(
                        value = referral,
                        onValueChange = { referral = it },
                        label = { Text("Kode Referral (Opsional)") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                }
            }
            item {
                Button(
                    onClick = {
                        if (isRegister) onRegister(fullName, emailOrPhone, phone, password, referral)
                        else onLogin(emailOrPhone, password)
                    },
                    enabled = !isLoading && emailOrPhone.isNotBlank() && password.length >= 6,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().height(50.dp).testTag("auth_submit_btn")
                ) {
                    Text(if (isLoading) "Menghubungkan..." else if (isRegister) "Buat Akun Member" else "Masuk Sekarang", fontWeight = FontWeight.Bold)
                }
            }
            item {
                TextButton(onClick = { isRegister = !isRegister }) {
                    Text(if (isRegister) "Sudah punya akun? Masuk di sini" else "Belum punya akun? Daftar sekarang")
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun NotificationsScreen(state: SkyzzUiState, onBack: () -> Unit) {
    BackHandler(onBack = onBack)
    Column(modifier = Modifier.fillMaxSize()) {
        TopAppBar(
            title = { Text("Notifikasi") },
            navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali") } }
        )
        LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            items(state.notifications, key = { it.id }) { n ->
                Card(shape = RoundedCornerShape(16.dp)) {
                    Row(modifier = Modifier.padding(14.dp), verticalAlignment = Alignment.Top) {
                        Icon(Icons.Default.Notifications, contentDescription = null, tint = MaterialTheme.colorScheme.primary)
                        Spacer(modifier = Modifier.width(12.dp))
                        Column {
                            Text(n.title, fontWeight = FontWeight.Bold)
                            Text(n.body, style = MaterialTheme.typography.bodyMedium)
                            Text(n.createdAt, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ServerSettingsScreen(
    state: SkyzzUiState,
    onBack: () -> Unit,
    onSaveUrl: (String) -> Unit
) {
    BackHandler(onBack = onBack)
    var url by remember { mutableStateOf(state.session.serverBaseUrl) }

    Column(modifier = Modifier.fillMaxSize()) {
        TopAppBar(
            title = { Text("Pengaturan Server Hosting") },
            navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali") } }
        )
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Text(
                "Arahkan URL di bawah ke folder /hosting/api/v1/ pada domain shared hosting Anda. Semua respon server wajib berformat JSON.",
                style = MaterialTheme.typography.bodyMedium
            )
            OutlinedTextField(
                value = url,
                onValueChange = { url = it },
                label = { Text("Base URL JSON API v1") },
                singleLine = true,
                modifier = Modifier.fillMaxWidth().testTag("server_url_input")
            )
            Text("Status: ${state.serverStatusText}", style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
            Text("Cache-ID Aktif: ${state.config.app.cacheId}", style = MaterialTheme.typography.labelSmall)
            Button(
                onClick = { onSaveUrl(url) },
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.fillMaxWidth().height(50.dp).testTag("server_url_save_btn")
            ) {
                Text("Simpan & Sinkronkan Server JSON", fontWeight = FontWeight.Bold)
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun SecuritySettingsScreen(
    state: SkyzzUiState,
    onBack: () -> Unit,
    onSaveAppPin: (String) -> Unit,
    onSaveTrxPin: (String) -> Unit,
    onToggleBiometric: (Boolean) -> Unit
) {
    BackHandler(onBack = onBack)
    var appPin by remember { mutableStateOf("") }
    var trxPin by remember { mutableStateOf("") }

    Column(modifier = Modifier.fillMaxSize()) {
        TopAppBar(
            title = { Text("Keamanan PIN & Biometrik") },
            navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Kembali") } }
        )
        LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
            item {
                Card(shape = RoundedCornerShape(16.dp)) {
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(16.dp),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text("Kunci Sidik Jari / Biometrik", fontWeight = FontWeight.Bold)
                            Text("Gunakan BiometricPrompt Android untuk membuka aplikasi & konfirmasi transaksi.", style = MaterialTheme.typography.labelSmall)
                        }
                        Switch(
                            checked = state.session.biometricEnabled,
                            onCheckedChange = onToggleBiometric,
                            modifier = Modifier.testTag("biometric_switch")
                        )
                    }
                }
            }
            item {
                Card(shape = RoundedCornerShape(16.dp)) {
                    Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Text("PIN Kunci Aplikasi (6 Digit)", fontWeight = FontWeight.Bold)
                        OutlinedTextField(
                            value = appPin,
                            onValueChange = { if (it.length <= 6) appPin = it.filter(Char::isDigit) },
                            label = { Text("Masukkan 6 digit PIN baru") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword),
                            visualTransformation = PasswordVisualTransformation(),
                            singleLine = true,
                            modifier = Modifier.fillMaxWidth()
                        )
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Button(onClick = { if (appPin.length == 6) { onSaveAppPin(appPin); appPin = "" } }, enabled = appPin.length == 6) {
                                Text("Simpan PIN App")
                            }
                            if (state.session.appPinHash.isNotBlank()) {
                                OutlinedButton(onClick = { onSaveAppPin("") }) { Text("Nonaktifkan") }
                            }
                        }
                    }
                }
            }
            item {
                Card(shape = RoundedCornerShape(16.dp)) {
                    Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Text("PIN Transaksi Saldo (6 Digit)", fontWeight = FontWeight.Bold)
                        OutlinedTextField(
                            value = trxPin,
                            onValueChange = { if (it.length <= 6) trxPin = it.filter(Char::isDigit) },
                            label = { Text("Masukkan 6 digit PIN transaksi") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword),
                            visualTransformation = PasswordVisualTransformation(),
                            singleLine = true,
                            modifier = Modifier.fillMaxWidth()
                        )
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Button(onClick = { if (trxPin.length == 6) { onSaveTrxPin(trxPin); trxPin = "" } }, enabled = trxPin.length == 6) {
                                Text("Simpan PIN Transaksi")
                            }
                            if (state.session.trxPinHash.isNotBlank()) {
                                OutlinedButton(onClick = { onSaveTrxPin("") }) { Text("Nonaktifkan") }
                            }
                        }
                    }
                }
            }
        }
    }
}

package com.example.ui

import android.net.Uri
import android.os.Build
import android.widget.Toast
import android.widget.VideoView
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.expandVertically
import androidx.compose.animation.shrinkVertically
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Image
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
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.Warning
import com.example.ui.theme.MarkEmailRead
import com.example.ui.theme.PlayCircle
import com.example.ui.theme.WifiOff
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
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
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.scale
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import coil.compose.AsyncImage
import com.example.R
import com.example.SkyzzApplication
import com.example.core.ConnectionError
import com.example.core.LoadingOverlayConfig
import com.example.core.OfflineStatus
import com.example.core.SkyzzEngine
import com.example.core.VersionControlConfig
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/**
 * Visible Offline Mode Alert Banner shown whenever internet/server connection drops
 * while cached server data remains displayed.
 */
@Composable
fun OfflineAlertBanner(
    offlineStatus: OfflineStatus,
    dismissed: Boolean,
    isRetrying: Boolean,
    onRetry: () -> Unit,
    onDismiss: () -> Unit
) {
    AnimatedVisibility(
        visible = offlineStatus.isOffline && !dismissed,
        enter = expandVertically(),
        exit = shrinkVertically()
    ) {
        Surface(
            color = Color(0xFFFFF4E5),
            contentColor = Color(0xFF7C2D12),
            tonalElevation = 2.dp,
            modifier = Modifier
                .fillMaxWidth()
                .testTag("offline_alert_banner")
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 12.dp, vertical = 6.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Icon(
                    imageVector = Icons.Rounded.WifiOff,
                    contentDescription = "Mode Offline",
                    tint = Color(0xFFC2410C),
                    modifier = Modifier.size(20.dp)
                )
                Spacer(Modifier.width(8.dp))
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        text = "Koneksi Terputus (Mode Offline)",
                        style = MaterialTheme.typography.labelMedium,
                        fontWeight = FontWeight.Bold,
                        color = Color(0xFF9A3412)
                    )
                    Text(
                        text = offlineStatus.reason.ifBlank { "Menampilkan data tersimpan dari cache." },
                        style = MaterialTheme.typography.bodySmall,
                        color = Color(0xFF7C2D12)
                    )
                }
                TextButton(
                    onClick = onRetry,
                    enabled = !isRetrying,
                    modifier = Modifier.testTag("offline_banner_retry_btn")
                ) {
                    Text(
                        text = if (isRetrying) "..." else "Hubungkan",
                        fontWeight = FontWeight.Bold,
                        color = Color(0xFFC2410C)
                    )
                }
                IconButton(
                    onClick = onDismiss,
                    modifier = Modifier.size(36.dp)
                ) {
                    Icon(
                        imageVector = Icons.Rounded.Close,
                        contentDescription = "Tutup peringatan offline",
                        tint = Color(0xFF9A3412),
                        modifier = Modifier.size(18.dp)
                    )
                }
            }
        }
    }
}

/**
 * Animated Material 3 Boot Loading Skeleton (only shown on very first launch before any cache exists).
 */
@Composable
fun BootSkeletonScreen(statusMessage: String) {
    val pulse = rememberInfiniteTransition(label = "skeleton_pulse")
    val alpha by pulse.animateFloat(
        initialValue = 0.35f,
        targetValue = 0.85f,
        animationSpec = infiniteRepeatable(tween(850), RepeatMode.Reverse),
        label = "pulse_alpha"
    )
    val shimmerColor = MaterialTheme.colorScheme.surfaceVariant

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .statusBarsPadding()
            .navigationBarsPadding()
            .padding(20.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Spacer(Modifier.height(16.dp))
        Row(
            modifier = Modifier.fillMaxWidth().widthIn(max = 600.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Surface(
                shape = RoundedCornerShape(14.dp),
                color = Color(0xFFFDFDFD),
                tonalElevation = 2.dp,
                modifier = Modifier.size(48.dp)
            ) {
                Image(
                    painter = painterResource(R.drawable.logo_skyzz_pedia),
                    contentDescription = "Logo Skyzz Pedia",
                    contentScale = ContentScale.Fit,
                    modifier = Modifier.padding(6.dp)
                )
            }
            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = "Skyzz Pedia",
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.ExtraBold
                )
                Text(
                    text = statusMessage,
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.primary
                )
            }
            CircularProgressIndicator(
                modifier = Modifier.size(22.dp),
                strokeWidth = 2.5.dp,
                color = MaterialTheme.colorScheme.primary
            )
        }

        Spacer(Modifier.height(22.dp))
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .widthIn(max = 600.dp)
                .height(144.dp)
                .alpha(alpha)
                .clip(RoundedCornerShape(22.dp))
                .background(shimmerColor)
        )
        Spacer(Modifier.height(16.dp))
        Row(
            modifier = Modifier.fillMaxWidth().widthIn(max = 600.dp),
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            repeat(4) {
                Box(
                    modifier = Modifier
                        .weight(1f)
                        .height(74.dp)
                        .alpha(alpha)
                        .clip(RoundedCornerShape(16.dp))
                        .background(shimmerColor)
                )
            }
        }
        Spacer(Modifier.height(18.dp))
        repeat(3) {
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .widthIn(max = 600.dp)
                    .height(66.dp)
                    .padding(vertical = 5.dp)
                    .alpha(alpha)
                    .clip(RoundedCornerShape(16.dp))
                    .background(shimmerColor)
            )
        }
    }
}

/**
 * Professional Strict Online Connection Error Screen with exact Section C messages and Coba Lagi button.
 */
@Composable
fun ConnectionErrorScreen(
    error: ConnectionError,
    isRetrying: Boolean,
    onRetry: () -> Unit
) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .statusBarsPadding()
            .navigationBarsPadding()
            .padding(24.dp),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(24.dp),
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 2.dp,
            shadowElevation = 4.dp,
            modifier = Modifier.fillMaxWidth().widthIn(max = 460.dp)
        ) {
            Column(
                modifier = Modifier.padding(26.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Box(
                    modifier = Modifier
                        .size(76.dp)
                        .clip(CircleShape)
                        .background(MaterialTheme.colorScheme.errorContainer.copy(alpha = 0.35f)),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        imageVector = Icons.Rounded.Warning,
                        contentDescription = error.title,
                        tint = MaterialTheme.colorScheme.error,
                        modifier = Modifier.size(38.dp)
                    )
                }
                Spacer(Modifier.height(18.dp))
                Text(
                    text = error.title,
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.Bold,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.testTag("connection_error_title")
                )
                Spacer(Modifier.height(8.dp))
                Text(
                    text = error.detail,
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    textAlign = TextAlign.Center
                )
                Spacer(Modifier.height(12.dp))
                Surface(
                    shape = RoundedCornerShape(99.dp),
                    color = MaterialTheme.colorScheme.surfaceVariant
                ) {
                    Text(
                        text = "Kode: ${error.code}",
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                        modifier = Modifier.padding(horizontal = 12.dp, vertical = 4.dp)
                    )
                }
                Spacer(Modifier.height(22.dp))
                Button(
                    onClick = onRetry,
                    enabled = !isRetrying,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier
                        .fillMaxWidth()
                        .defaultMinSize(minHeight = 52.dp)
                        .testTag("retry_connection_button")
                ) {
                    if (isRetrying) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(20.dp),
                            strokeWidth = 2.dp,
                            color = MaterialTheme.colorScheme.onPrimary
                        )
                        Spacer(Modifier.width(10.dp))
                        Text("Menghubungkan...")
                    } else {
                        Icon(Icons.Rounded.Refresh, contentDescription = null)
                        Spacer(Modifier.width(8.dp))
                        Text("Coba Lagi", fontWeight = FontWeight.Bold)
                    }
                }
            }
        }
    }
}

@Composable
fun MaintenanceScreen(message: String, onRetry: () -> Unit) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .padding(24.dp),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(24.dp),
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 2.dp,
            modifier = Modifier.fillMaxWidth().widthIn(max = 460.dp)
        ) {
            Column(
                modifier = Modifier.padding(26.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Image(
                    painter = painterResource(R.drawable.logo_skyzz_pedia),
                    contentDescription = "Skyzz Pedia",
                    modifier = Modifier.size(64.dp)
                )
                Spacer(Modifier.height(16.dp))
                Text("Pemeliharaan Sistem", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                Spacer(Modifier.height(8.dp))
                Text(
                    text = message.ifBlank { "Server Skyzz Pedia sedang dalam pemeliharaan berkala." },
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    textAlign = TextAlign.Center
                )
                Spacer(Modifier.height(20.dp))
                Button(
                    onClick = onRetry,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 50.dp).testTag("maintenance_retry_button")
                ) {
                    Text("Periksa Lagi")
                }
            }
        }
    }
}

@Composable
fun ForceUpdateScreen(version: VersionControlConfig, onOpenUrl: (String) -> Unit) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .padding(24.dp),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(24.dp),
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 2.dp,
            modifier = Modifier.fillMaxWidth().widthIn(max = 460.dp)
        ) {
            Column(
                modifier = Modifier.padding(26.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Image(
                    painter = painterResource(R.drawable.logo_skyzz_pedia),
                    contentDescription = "Skyzz Pedia",
                    modifier = Modifier.size(64.dp)
                )
                Spacer(Modifier.height(14.dp))
                Text("Pembaruan Wajib (${version.latestVersion})", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, textAlign = TextAlign.Center)
                Spacer(Modifier.height(8.dp))
                Text(version.message, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
                if (version.changelog.isNotEmpty()) {
                    Spacer(Modifier.height(12.dp))
                    Column(modifier = Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        version.changelog.forEach { item ->
                            Text("• $item", style = MaterialTheme.typography.bodySmall)
                        }
                    }
                }
                Spacer(Modifier.height(20.dp))
                val targetUrl = version.playStoreUrl.ifBlank { version.downloadUrl }
                Button(
                    onClick = { onOpenUrl(targetUrl) },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 52.dp).testTag("force_update_button")
                ) {
                    Text("Perbarui Aplikasi Sekarang", fontWeight = FontWeight.Bold)
                }
            }
        }
    }
}

@Composable
fun TopPullRefreshBar(visible: Boolean) {
    AnimatedVisibility(
        visible = visible,
        enter = expandVertically(),
        exit = shrinkVertically()
    ) {
        LinearProgressIndicator(
            modifier = Modifier
                .fillMaxWidth()
                .height(3.dp)
                .testTag("top_pull_refresh_bar")
        )
    }
}

@Composable
fun GlobalLoadingOverlay(
    config: LoadingOverlayConfig,
    visible: Boolean
) {
    if (!visible) return
    val context = LocalContext.current
    val pulse = rememberInfiniteTransition(label = "loading_overlay_pulse")
    val scale by pulse.animateFloat(
        initialValue = 0.92f,
        targetValue = 1.06f,
        animationSpec = infiniteRepeatable(tween(750), RepeatMode.Reverse),
        label = "loading_scale"
    )
    val gifImageLoader = remember(context) {
        SkyzzApplication.getSharedImageLoader(context)
    }

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background.copy(alpha = 0.86f))
            .testTag("global_loading_overlay"),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(22.dp),
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 4.dp,
            shadowElevation = 6.dp,
            modifier = Modifier.padding(24.dp).widthIn(min = 180.dp, max = 300.dp)
        ) {
            Column(
                modifier = Modifier.padding(24.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                val safeMedia = config.mediaUrl.trim()
                when (config.type.lowercase()) {
                    "logo" -> {
                        Image(
                            painter = painterResource(R.drawable.logo_skyzz_pedia),
                            contentDescription = "Memuat Skyzz Pedia",
                            modifier = Modifier.size(64.dp).scale(scale)
                        )
                        CircularProgressIndicator(modifier = Modifier.size(22.dp), strokeWidth = 2.5.dp)
                    }
                    "gif" -> {
                        if (safeMedia.startsWith("https://", ignoreCase = true)) {
                            AsyncImage(
                                model = safeMedia,
                                imageLoader = gifImageLoader,
                                contentDescription = config.text,
                                contentScale = ContentScale.Fit,
                                modifier = Modifier.size(88.dp).clip(RoundedCornerShape(14.dp))
                            )
                        } else {
                            CircularProgressIndicator(modifier = Modifier.size(36.dp))
                        }
                    }
                    "video" -> {
                        if (safeMedia.startsWith("https://", ignoreCase = true)) {
                            var videoReady by remember(safeMedia) { mutableStateOf(false) }
                            var videoFailed by remember(safeMedia) { mutableStateOf(false) }
                            var videoRef by remember(safeMedia) { mutableStateOf<VideoView?>(null) }

                            DisposableEffect(safeMedia) {
                                onDispose {
                                    runCatching { videoRef?.stopPlayback() }
                                    videoRef = null
                                }
                            }

                            if (!videoFailed) {
                                Box(
                                    modifier = Modifier
                                        .size(112.dp)
                                        .clip(RoundedCornerShape(16.dp))
                                        .background(MaterialTheme.colorScheme.surfaceVariant),
                                    contentAlignment = Alignment.Center
                                ) {
                                    AndroidView(
                                        modifier = Modifier.fillMaxSize(),
                                        factory = { ctx ->
                                            VideoView(ctx).apply {
                                                setOnPreparedListener { mp ->
                                                    mp.isLooping = true
                                                    runCatching { mp.setVolume(0f, 0f) }
                                                    videoReady = true
                                                    runCatching { start() }
                                                }
                                                setOnErrorListener { _, _, _ ->
                                                    videoFailed = true
                                                    true
                                                }
                                                runCatching {
                                                    setVideoURI(Uri.parse(safeMedia))
                                                }.onFailure {
                                                    videoFailed = true
                                                }
                                            }.also { videoRef = it }
                                        }
                                    )
                                    if (!videoReady) {
                                        CircularProgressIndicator(modifier = Modifier.size(32.dp), strokeWidth = 3.dp)
                                    }
                                }
                            } else {
                                CircularProgressIndicator(modifier = Modifier.size(36.dp))
                            }
                        } else {
                            Box(
                                modifier = Modifier
                                    .size(76.dp)
                                    .clip(CircleShape)
                                    .background(MaterialTheme.colorScheme.primaryContainer.copy(alpha = 0.55f)),
                                contentAlignment = Alignment.Center
                            ) {
                                CircularProgressIndicator(modifier = Modifier.size(66.dp), strokeWidth = 3.dp)
                                Icon(
                                    Icons.Rounded.PlayCircle,
                                    contentDescription = null,
                                    tint = MaterialTheme.colorScheme.primary,
                                    modifier = Modifier.size(34.dp).scale(scale)
                                )
                            }
                        }
                    }
                    else -> {
                        CircularProgressIndicator(modifier = Modifier.size(36.dp))
                    }
                }
                Text(
                    text = config.text.ifBlank { "Memuat..." },
                    style = MaterialTheme.typography.bodyMedium,
                    fontWeight = FontWeight.SemiBold,
                    textAlign = TextAlign.Center
                )
            }
        }
    }
}

@Composable
fun EmailOtpDialog(
    email: String,
    purpose: String,
    engine: SkyzzEngine,
    onDismiss: () -> Unit,
    onVerified: (otpCode: String) -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var otpCode by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var cooldown by remember { mutableIntStateOf(0) }
    var statusMsg by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(cooldown) {
        while (cooldown > 0) {
            delay(1_000L)
            cooldown--
        }
    }

    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        icon = { Icon(Icons.Rounded.MarkEmailRead, contentDescription = null, tint = MaterialTheme.colorScheme.primary) },
        title = { Text("Verifikasi OTP Email", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(
                    "Masukkan kode OTP 6 digit yang dikirim ke ${email.ifBlank { "email akun Anda" }}.",
                    style = MaterialTheme.typography.bodySmall
                )
                OutlinedTextField(
                    value = otpCode,
                    onValueChange = { v -> if (v.length <= 6 && v.all(Char::isDigit)) otpCode = v },
                    label = { Text("Kode OTP (6 digit)") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth().testTag("otp_code_input")
                )
                if (statusMsg != null) {
                    Text(statusMsg!!, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.primary)
                }
                OutlinedButton(
                    enabled = !busy && cooldown == 0 && email.isNotBlank(),
                    onClick = {
                        scope.launch {
                            busy = true
                            val (ok, msg) = engine.sendEmailOtp(email, purpose)
                            busy = false
                            statusMsg = msg
                            if (ok) cooldown = 30
                            Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                        }
                    },
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 44.dp).testTag("otp_send_btn")
                ) {
                    Text(if (cooldown > 0) "Kirim Ulang ($cooldown dtk)" else "Kirim Kode OTP ke Email")
                }
            }
        },
        confirmButton = {
            Button(
                enabled = !busy && otpCode.length == 6 && email.isNotBlank(),
                onClick = {
                    scope.launch {
                        busy = true
                        val (ok, msg) = engine.verifyEmailOtp(email, otpCode, purpose)
                        busy = false
                        if (ok) {
                            Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                            onVerified(otpCode)
                        } else {
                            statusMsg = msg
                            Toast.makeText(context, msg, Toast.LENGTH_LONG).show()
                        }
                    }
                },
                modifier = Modifier.testTag("otp_verify_btn")
            ) {
                if (busy) CircularProgressIndicator(Modifier.size(16.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                else Text("Verifikasi")
            }
        },
        dismissButton = {
            TextButton(enabled = !busy, onClick = onDismiss) { Text("Batal") }
        }
    )
}

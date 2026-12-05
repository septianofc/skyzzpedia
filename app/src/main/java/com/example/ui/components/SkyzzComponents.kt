package com.example.ui.components

import android.content.Context
import android.hardware.biometrics.BiometricPrompt
import android.os.Build
import android.os.CancellationSignal
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ReceiptLong
import androidx.compose.material.icons.filled.AccountBalanceWallet
import androidx.compose.material.icons.filled.Apps
import androidx.compose.material.icons.filled.Backspace
import androidx.compose.material.icons.filled.BarChart
import androidx.compose.material.icons.filled.Bolt
import androidx.compose.material.icons.filled.Fingerprint
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.QrCode2
import androidx.compose.material.icons.filled.Receipt
import androidx.compose.material.icons.filled.Smartphone
import androidx.compose.material.icons.filled.SportsEsports
import androidx.compose.material.icons.filled.Wifi
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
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
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.example.data.model.NavMenuItem
import com.example.ui.SkyzzRoute
import com.example.ui.theme.SkyzzBlue
import com.example.ui.theme.SkyzzCobalt
import com.example.ui.theme.SkyzzOrange
import com.example.ui.theme.StatusError
import com.example.ui.theme.StatusErrorBg
import com.example.ui.theme.StatusSuccess
import com.example.ui.theme.StatusSuccessBg
import com.example.ui.theme.StatusWarning
import com.example.ui.theme.StatusWarningBg
import java.text.NumberFormat
import java.util.Locale

fun formatRupiah(amount: Long): String {
    val nf = NumberFormat.getNumberInstance(Locale("in", "ID"))
    return "Rp ${nf.format(amount)}"
}

fun mapMaterialIcon(name: String): ImageVector = when (name.lowercase()) {
    "home" -> Icons.Default.Home
    "receipt_long" -> Icons.AutoMirrored.Filled.ReceiptLong
    "qr_code_2", "qris" -> Icons.Default.QrCode2
    "bar_chart", "recap" -> Icons.Default.BarChart
    "person", "profile" -> Icons.Default.Person
    "smartphone", "pulsa" -> Icons.Default.Smartphone
    "wifi", "paket-data" -> Icons.Default.Wifi
    "bolt", "token-pln" -> Icons.Default.Bolt
    "account_balance_wallet", "ewallet" -> Icons.Default.AccountBalanceWallet
    "sports_esports", "topup-game" -> Icons.Default.SportsEsports
    "receipt", "ppob" -> Icons.Default.Receipt
    else -> Icons.Default.Apps
}

@Composable
fun StatusPill(status: String, modifier: Modifier = Modifier) {
    val normalized = status.lowercase()
    val (label, fg, bg) = when (normalized) {
        "success", "approved" -> Triple("Sukses", StatusSuccess, StatusSuccessBg)
        "failed", "rejected", "cancelled", "expired" -> Triple("Gagal", StatusError, StatusErrorBg)
        "refunded" -> Triple("Refund", SkyzzBlue, MaterialTheme.colorScheme.primaryContainer)
        "waiting_payment" -> Triple("Menunggu Bayar", StatusWarning, StatusWarningBg)
        "waiting_confirmation" -> Triple("Menunggu ACC", StatusWarning, StatusWarningBg)
        "pending_review" -> Triple("Ditinjau Admin", StatusWarning, StatusWarningBg)
        else -> Triple("Diproses", StatusWarning, StatusWarningBg)
    }
    Box(
        modifier = modifier
            .clip(RoundedCornerShape(99.dp))
            .background(bg)
            .padding(horizontal = 10.dp, vertical = 4.dp)
    ) {
        Text(
            text = label,
            color = fg,
            style = MaterialTheme.typography.labelSmall,
            fontWeight = FontWeight.Bold
        )
    }
}

/**
 * Dynamic 5-Item Bottom Navigation with Elevated Circular Center QRIS Button.
 * Explicitly respects WindowInsets.navigationBars via navigationBarsPadding().
 */
@Composable
fun SkyzzBottomNavigationBar(
    items: List<NavMenuItem>,
    currentRoute: SkyzzRoute,
    onSelect: (NavMenuItem) -> Unit
) {
    val navItems = items.ifEmpty {
        listOf(
            NavMenuItem("nav_home", "Beranda", "home", position = "normal", shape = "default", type = "native", target = "home"),
            NavMenuItem("nav_history", "Riwayat", "receipt_long", position = "normal", shape = "default", type = "native", target = "history"),
            NavMenuItem("nav_qris", "QRIS", "qr_code_2", position = "center", shape = "circle_elevated", type = "native", target = "qris"),
            NavMenuItem("nav_recap", "Rekap", "bar_chart", position = "normal", shape = "default", type = "native", target = "recap"),
            NavMenuItem("nav_profile", "Profil", "person", position = "normal", shape = "default", type = "native", target = "profile")
        )
    }

    fun isRouteActive(item: NavMenuItem): Boolean = when (item.target) {
        "home" -> currentRoute is SkyzzRoute.Home
        "history" -> currentRoute is SkyzzRoute.History
        "qris" -> currentRoute is SkyzzRoute.Qris
        "recap" -> currentRoute is SkyzzRoute.Recap
        "profile" -> currentRoute is SkyzzRoute.Profile
        else -> currentRoute is SkyzzRoute.CustomPage && currentRoute.pageId == item.target
    }

    Box(
        modifier = Modifier
            .fillMaxWidth()
            .background(Color.Transparent)
    ) {
        // Base navigation surface
        Surface(
            modifier = Modifier
                .fillMaxWidth()
                .align(Alignment.BottomCenter)
                .shadow(12.dp, RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp)),
            shape = RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp),
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 4.dp
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .navigationBarsPadding()
                    .padding(horizontal = 8.dp, vertical = 8.dp),
                horizontalArrangement = Arrangement.SpaceAround,
                verticalAlignment = Alignment.CenterVertically
            ) {
                navItems.forEach { item ->
                    val isCenterElevated = item.position == "center" || item.shape == "circle_elevated"
                    val selected = isRouteActive(item)

                    if (isCenterElevated) {
                        // Reserve center slot space; floating circular button rendered above
                        Column(
                            modifier = Modifier
                                .width(72.dp)
                                .height(48.dp)
                                .clickable { onSelect(item) }
                                .testTag("nav_${item.id}"),
                            horizontalAlignment = Alignment.CenterHorizontally,
                            verticalArrangement = Arrangement.Bottom
                        ) {
                            Text(
                                text = item.label,
                                style = MaterialTheme.typography.labelSmall,
                                fontWeight = FontWeight.Bold,
                                color = if (selected) MaterialTheme.colorScheme.secondary else MaterialTheme.colorScheme.primary,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                        }
                    } else {
                        val tint = if (selected) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant
                        Column(
                            modifier = Modifier
                                .clip(RoundedCornerShape(14.dp))
                                .clickable { onSelect(item) }
                                .padding(horizontal = 10.dp, vertical = 4.dp)
                                .testTag("nav_${item.id}"),
                            horizontalAlignment = Alignment.CenterHorizontally,
                            verticalArrangement = Arrangement.Center
                        ) {
                            Box(
                                modifier = Modifier
                                    .clip(RoundedCornerShape(12.dp))
                                    .background(if (selected) MaterialTheme.colorScheme.primaryContainer else Color.Transparent)
                                    .padding(horizontal = 12.dp, vertical = 4.dp)
                            ) {
                                Icon(
                                    imageVector = mapMaterialIcon(item.iconName),
                                    contentDescription = item.label,
                                    tint = tint,
                                    modifier = Modifier.size(22.dp)
                                )
                            }
                            Spacer(modifier = Modifier.height(2.dp))
                            Text(
                                text = item.label,
                                style = MaterialTheme.typography.labelSmall,
                                fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
                                color = tint,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                        }
                    }
                }
            }
        }

        // Elevated circular QRIS center button (distinct floating non-merged ring)
        val centerItem = navItems.firstOrNull { it.position == "center" || it.shape == "circle_elevated" }
        if (centerItem != null) {
            val active = isRouteActive(centerItem)
            Box(
                modifier = Modifier
                    .align(Alignment.TopCenter)
                    .offset(y = (-22).dp)
                    .size(62.dp)
                    .shadow(14.dp, CircleShape)
                    .clip(CircleShape)
                    .background(MaterialTheme.colorScheme.surface)
                    .padding(4.dp)
                    .clip(CircleShape)
                    .background(
                        Brush.linearGradient(
                            colors = if (active) listOf(SkyzzOrange, Color(0xFFFF8F00))
                            else listOf(SkyzzBlue, SkyzzCobalt)
                        )
                    )
                    .border(2.dp, Color.White.copy(alpha = 0.7f), CircleShape)
                    .clickable { onSelect(centerItem) }
                    .testTag("nav_center_qris_button"),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = mapMaterialIcon(centerItem.iconName),
                    contentDescription = centerItem.label,
                    tint = Color.White,
                    modifier = Modifier.size(28.dp)
                )
            }
        }
    }
}

fun triggerNativeBiometric(
    context: Context,
    title: String,
    subtitle: String,
    onSuccess: () -> Unit,
    onError: (String) -> Unit
) {
    if (Build.VERSION.SDK_INT < Build.VERSION_CODES.P) {
        onError("Biometrik membutuhkan Android 9 atau lebih baru.")
        return
    }
    try {
        val prompt = BiometricPrompt.Builder(context)
            .setTitle(title)
            .setSubtitle(subtitle)
            .setNegativeButton("Gunakan PIN", context.mainExecutor) { _, _ -> }
            .build()
        prompt.authenticate(
            CancellationSignal(),
            context.mainExecutor,
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult?) {
                    onSuccess()
                }
                override fun onAuthenticationError(errorCode: Int, errString: CharSequence?) {
                    onError(errString?.toString() ?: "Autentikasi biometrik dibatalkan.")
                }
            }
        )
    } catch (e: Exception) {
        onError("Sensor biometrik tidak tersedia di perangkat ini.")
    }
}

@Composable
fun PinLockOverlay(
    title: String,
    subtitle: String,
    biometricEnabled: Boolean,
    allowCancel: Boolean = false,
    onVerifyPin: (String) -> Boolean,
    onBiometricSuccess: () -> Unit,
    onCancel: (() -> Unit)? = null
) {
    val context = LocalContext.current
    var pin by remember { mutableStateOf("") }
    var errorText by remember { mutableStateOf<String?>(null) }

    Surface(
        modifier = Modifier.fillMaxSize(),
        color = MaterialTheme.colorScheme.background
    ) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(24.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.SpaceBetween
        ) {
            Spacer(modifier = Modifier.height(24.dp))
            Column(horizontalAlignment = Alignment.CenterHorizontally) {
                Box(
                    modifier = Modifier
                        .size(64.dp)
                        .clip(CircleShape)
                        .background(MaterialTheme.colorScheme.primaryContainer),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(Icons.Default.Lock, contentDescription = title, tint = MaterialTheme.colorScheme.primary, modifier = Modifier.size(30.dp))
                }
                Spacer(modifier = Modifier.height(16.dp))
                Text(title, style = MaterialTheme.typography.headlineSmall)
                Spacer(modifier = Modifier.height(6.dp))
                Text(subtitle, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Spacer(modifier = Modifier.height(24.dp))

                Row(horizontalArrangement = Arrangement.spacedBy(14.dp)) {
                    repeat(6) { idx ->
                        val filled = idx < pin.length
                        Box(
                            modifier = Modifier
                                .size(16.dp)
                                .clip(CircleShape)
                                .background(
                                    if (filled) MaterialTheme.colorScheme.primary
                                    else MaterialTheme.colorScheme.outline
                                )
                        )
                    }
                }
                if (errorText != null) {
                    Spacer(modifier = Modifier.height(12.dp))
                    Text(errorText!!, color = StatusError, style = MaterialTheme.typography.bodyMedium)
                }
            }

            // Keypad
            Column(verticalArrangement = Arrangement.spacedBy(12.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                val rows = listOf(listOf("1", "2", "3"), listOf("4", "5", "6"), listOf("7", "8", "9"))
                rows.forEach { row ->
                    Row(horizontalArrangement = Arrangement.spacedBy(24.dp)) {
                        row.forEach { digit ->
                            PinKeyButton(label = digit) {
                                if (pin.length < 6) {
                                    pin += digit
                                    errorText = null
                                    if (pin.length == 6) {
                                        if (!onVerifyPin(pin)) {
                                            errorText = "PIN tidak sesuai. Silakan coba lagi."
                                            pin = ""
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(24.dp), verticalAlignment = Alignment.CenterVertically) {
                    if (biometricEnabled) {
                        Box(
                            modifier = Modifier
                                .size(68.dp)
                                .clip(CircleShape)
                                .background(MaterialTheme.colorScheme.primaryContainer)
                                .clickable {
                                    triggerNativeBiometric(
                                        context,
                                        title,
                                        subtitle,
                                        onSuccess = onBiometricSuccess,
                                        onError = { errorText = it }
                                    )
                                }
                                .testTag("pin_biometric_btn"),
                            contentAlignment = Alignment.Center
                        ) {
                            Icon(Icons.Default.Fingerprint, contentDescription = "Buka dengan Biometrik", tint = MaterialTheme.colorScheme.primary, modifier = Modifier.size(30.dp))
                        }
                    } else {
                        Spacer(modifier = Modifier.size(68.dp))
                    }
                    PinKeyButton(label = "0") {
                        if (pin.length < 6) {
                            pin += "0"
                            errorText = null
                            if (pin.length == 6) {
                                if (!onVerifyPin(pin)) {
                                    errorText = "PIN tidak sesuai. Silakan coba lagi."
                                    pin = ""
                                }
                            }
                        }
                    }
                    Box(
                        modifier = Modifier
                            .size(68.dp)
                            .clip(CircleShape)
                            .clickable { if (pin.isNotEmpty()) pin = pin.dropLast(1) }
                            .testTag("pin_backspace_btn"),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(Icons.Default.Backspace, contentDescription = "Hapus digit", tint = MaterialTheme.colorScheme.onSurface)
                    }
                }
                if (allowCancel && onCancel != null) {
                    TextButton(onClick = onCancel, modifier = Modifier.testTag("pin_cancel_btn")) {
                        Text("Batalkan Transaksi")
                    }
                }
            }
        }
    }
}

@Composable
private fun PinKeyButton(label: String, onClick: () -> Unit) {
    Box(
        modifier = Modifier
            .size(68.dp)
            .clip(CircleShape)
            .background(MaterialTheme.colorScheme.surface)
            .border(1.dp, MaterialTheme.colorScheme.outline, CircleShape)
            .clickable(onClick = onClick)
            .testTag("pin_key_$label"),
        contentAlignment = Alignment.Center
    ) {
        Text(text = label, fontSize = 22.sp, fontWeight = FontWeight.Bold)
    }
}

package com.example.ui.dialogs

import androidx.compose.foundation.background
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
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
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
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

/**
 * 6-Digit PIN & Biometric Lock Screen + PIN/Deletion Dialogs.
 */
@Composable
fun PinLockScreen(
    title: String,
    subtitle: String,
    errorText: String?,
    showBiometric: Boolean,
    onBiometricClick: () -> Unit,
    onPinComplete: (String) -> Unit
) {
    var pin by remember { mutableStateOf("") }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .statusBarsPadding()
            .navigationBarsPadding()
            .padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Icon(
            Icons.Rounded.Lock,
            contentDescription = title,
            tint = MaterialTheme.colorScheme.primary,
            modifier = Modifier.size(44.dp)
        )
        Spacer(Modifier.height(12.dp))
        Text(title, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        Spacer(Modifier.height(4.dp))
        Text(subtitle, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
        Spacer(Modifier.height(22.dp))

        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            repeat(6) { idx ->
                val filled = idx < pin.length
                Box(
                    modifier = Modifier
                        .size(16.dp)
                        .clip(CircleShape)
                        .background(if (filled) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.surfaceVariant)
                )
            }
        }
        if (!errorText.isNullOrBlank()) {
            Spacer(Modifier.height(10.dp))
            Text(errorText, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
        }
        Spacer(Modifier.height(28.dp))

        val rows = listOf(listOf("1", "2", "3"), listOf("4", "5", "6"), listOf("7", "8", "9"), listOf("C", "0", "⌫"))
        rows.forEach { row ->
            Row(
                horizontalArrangement = Arrangement.spacedBy(18.dp),
                modifier = Modifier.padding(vertical = 6.dp)
            ) {
                row.forEach { key ->
                    OutlinedButton(
                        onClick = {
                            when (key) {
                                "C" -> pin = ""
                                "⌫" -> if (pin.isNotEmpty()) pin = pin.dropLast(1)
                                else -> if (pin.length < 6) {
                                    pin += key
                                    if (pin.length == 6) {
                                        val done = pin
                                        pin = ""
                                        onPinComplete(done)
                                    }
                                }
                            }
                        },
                        shape = CircleShape,
                        contentPadding = PaddingValues(0.dp),
                        modifier = Modifier.size(66.dp).testTag("pin_key_$key")
                    ) {
                        Text(key, fontSize = 20.sp, fontWeight = FontWeight.Bold)
                    }
                }
            }
        }

        if (showBiometric) {
            Spacer(Modifier.height(16.dp))
            TextButton(onClick = onBiometricClick, modifier = Modifier.defaultMinSize(minHeight = 48.dp)) {
                Text("Buka dengan Biometrik", fontWeight = FontWeight.Bold)
            }
        }
    }
}

@Composable
fun PinSetupDialog(
    hasAppPin: Boolean,
    hasTrxPin: Boolean = false,
    biometricEnabled: Boolean,
    onDismiss: () -> Unit,
    onSaveAppPin: (String, String) -> Unit,
    onSaveTrxPin: (String, String) -> Unit,
    onToggleBiometric: (Boolean) -> Unit
) {
    var appPin by remember { mutableStateOf("") }
    var trxPin by remember { mutableStateOf("") }
    var currentCredential by remember { mutableStateOf("") }
    var errorMsg by remember { mutableStateOf<String?>(null) }
    var bio by remember { mutableStateOf(biometricEnabled) }
    val needsReauth = hasAppPin || hasTrxPin

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Keamanan PIN & Biometrik", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (needsReauth) {
                    OutlinedTextField(
                        value = currentCredential,
                        onValueChange = {
                            currentCredential = it
                            errorMsg = null
                        },
                        label = { Text("PIN Lama (6 digit) atau Password Akun") },
                        visualTransformation = PasswordVisualTransformation(),
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth().testTag("pin_setup_reauth_input")
                    )
                }
                OutlinedTextField(
                    value = appPin,
                    onValueChange = {
                        if (it.length <= 6 && it.all(Char::isDigit)) {
                            appPin = it
                            errorMsg = null
                        }
                    },
                    label = { Text(if (hasAppPin) "Ganti PIN Aplikasi (6 digit)" else "Buat PIN Aplikasi (6 digit)") },
                    visualTransformation = PasswordVisualTransformation(),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth().testTag("pin_setup_app_input")
                )
                OutlinedTextField(
                    value = trxPin,
                    onValueChange = {
                        if (it.length <= 6 && it.all(Char::isDigit)) {
                            trxPin = it
                            errorMsg = null
                        }
                    },
                    label = { Text(if (hasTrxPin) "Ganti PIN Transaksi Saldo (6 digit)" else "PIN Transaksi Saldo (6 digit)") },
                    visualTransformation = PasswordVisualTransformation(),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth().testTag("pin_setup_trx_input")
                )
                if (!errorMsg.isNullOrBlank()) {
                    Text(
                        text = errorMsg!!,
                        color = MaterialTheme.colorScheme.error,
                        style = MaterialTheme.typography.bodySmall
                    )
                }
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.SpaceBetween
                ) {
                    Text("Aktifkan Biometrik", style = MaterialTheme.typography.bodyMedium)
                    Switch(checked = bio, onCheckedChange = { bio = it; onToggleBiometric(it) })
                }
            }
        },
        confirmButton = {
            Button(onClick = {
                if (appPin.isNotEmpty() && appPin.length != 6) {
                    errorMsg = "PIN Aplikasi harus 6 digit angka."
                    return@Button
                }
                if (trxPin.isNotEmpty() && trxPin.length != 6) {
                    errorMsg = "PIN Transaksi harus 6 digit angka."
                    return@Button
                }
                if (((hasAppPin && appPin.length == 6) || (hasTrxPin && trxPin.length == 6)) && currentCredential.isBlank()) {
                    errorMsg = "Masukkan PIN lama atau password akun untuk verifikasi."
                    return@Button
                }
                val cred = currentCredential.trim()
                if (appPin.length == 6) onSaveAppPin(appPin, cred)
                if (trxPin.length == 6) onSaveTrxPin(trxPin, cred)
                onDismiss()
            }) { Text("Simpan") }
        },
        dismissButton = {
            Row {
                if (hasAppPin) {
                    TextButton(onClick = {
                        if (currentCredential.isBlank()) {
                            errorMsg = "Masukkan PIN lama atau password akun untuk menghapus PIN."
                            return@TextButton
                        }
                        onSaveAppPin("", currentCredential.trim())
                        onDismiss()
                    }) { Text("Hapus PIN") }
                }
                TextButton(onClick = onDismiss) { Text("Tutup") }
            }
        }
    )
}

@Composable
fun TrxPinDialog(
    onDismiss: () -> Unit,
    onConfirm: (String) -> Unit
) {
    var pin by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Verifikasi PIN Transaksi", fontWeight = FontWeight.Bold) },
        text = {
            OutlinedTextField(
                value = pin,
                onValueChange = { if (it.length <= 6 && it.all(Char::isDigit)) pin = it },
                label = { Text("Masukkan 6 Digit PIN Transaksi") },
                visualTransformation = PasswordVisualTransformation(),
                singleLine = true,
                modifier = Modifier.fillMaxWidth().testTag("trx_pin_input")
            )
        },
        confirmButton = {
            Button(
                enabled = pin.length == 6,
                onClick = { onConfirm(pin) },
                modifier = Modifier.testTag("trx_pin_confirm_button")
            ) { Text("Verifikasi") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Batal") } }
    )
}

@Composable
fun AccountDeletionDialog(
    onDismiss: () -> Unit,
    onSubmit: (String) -> Unit
) {
    var reason by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Ajukan Penghapusan Akun", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(
                    "Permintaan penghapusan akun akan diproses oleh tim Skyzz Pedia sesuai kebijakan privasi Google Play. Pastikan saldo Anda sudah dikosongkan.",
                    style = MaterialTheme.typography.bodySmall
                )
                OutlinedTextField(
                    value = reason,
                    onValueChange = { reason = it },
                    label = { Text("Alasan penghapusan akun") },
                    modifier = Modifier.fillMaxWidth()
                )
            }
        },
        confirmButton = {
            Button(
                colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error),
                onClick = { onSubmit(reason.ifBlank { "Permintaan pengguna dari aplikasi" }) }
            ) { Text("Kirim Permintaan") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Batal") } }
    )
}

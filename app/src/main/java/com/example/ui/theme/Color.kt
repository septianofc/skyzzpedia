package com.example.ui.theme

import androidx.compose.ui.graphics.Color

// Skyzz Pedia Minimalist iPhone Palette (iOS Grouped Light + OLED Dark + System Blue Fallback)
val SkyzzNavy = Color(0xFF0A2540)
val SkyzzBlue = Color(0xFF007AFF)
val SkyzzSky = Color(0xFF5AC8FA)
val SkyzzIce = Color(0xFFEAF3FF)
val SkyzzOrange = Color(0xFFFF9500)
val SkyzzOrangeSoft = Color(0xFFFFF4E5)

val SurfaceLight = Color(0xFFF2F2F7)
val CardWhite = Color(0xFFFFFFFF)
val InkDark = Color(0xFF1C1C1E)
val InkMuted = Color(0xFF6E6E73)
val BorderSoft = Color(0xFFD1D1D6)

val SurfaceDark = Color(0xFF000000)
val CardDark = Color(0xFF1C1C1E)
val InkLight = Color(0xFFF5F5F7)

val StatusSuccess = Color(0xFF34C759)
val StatusSuccessBg = Color(0xFFEAFBF0)
val StatusWarning = Color(0xFFFF9F0A)
val StatusWarningBg = Color(0xFFFFF7E6)
val StatusError = Color(0xFFFF3B30)
val StatusErrorBg = Color(0xFFFFECEB)

fun parseHexColor(hex: String?, fallback: Color): Color {
    if (hex.isNullOrBlank()) return fallback
    val cleaned = hex.trim().removePrefix("#")
    return try {
        when (cleaned.length) {
            6 -> Color(("FF$cleaned").toLong(16))
            8 -> Color(cleaned.toLong(16))
            else -> fallback
        }
    } catch (_: Exception) {
        fallback
    }
}

package com.example.ui.theme

import androidx.compose.ui.graphics.Color

// Skyzz Pedia Modern Fintech Palette (Navy + Electric Blue + Sky Accent + Clean Neutral Surfaces)
val SkyzzNavy = Color(0xFF0A2540)
val SkyzzBlue = Color(0xFF1B8EF2)
val SkyzzSky = Color(0xFF0EA5E9)
val SkyzzIce = Color(0xFFE6F4FE)
val SkyzzOrange = Color(0xFFFF6B00)
val SkyzzOrangeSoft = Color(0xFFFFF2E8)

val SurfaceLight = Color(0xFFF3F6FA)
val CardWhite = Color(0xFFFFFFFF)
val InkDark = Color(0xFF0A1929)
val InkMuted = Color(0xFF52657A)
val BorderSoft = Color(0xFFDFE7F1)

val SurfaceDark = Color(0xFF06111F)
val CardDark = Color(0xFF0E1F35)
val InkLight = Color(0xFFF1F6FC)

val StatusSuccess = Color(0xFF10B981)
val StatusSuccessBg = Color(0xFFECFDF5)
val StatusWarning = Color(0xFFF59E0B)
val StatusWarningBg = Color(0xFFFFFBEB)
val StatusError = Color(0xFFEF4444)
val StatusErrorBg = Color(0xFFFEF2F2)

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

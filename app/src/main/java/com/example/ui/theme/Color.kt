package com.example.ui.theme

import androidx.compose.ui.graphics.Color

// Skyzz Pedia SP Brand Palette (derived from SP Blue & Orange Logo)
val SkyzzBlue = Color(0xFF1B8EF2)
val SkyzzCobalt = Color(0xFF0B4D8C)
val SkyzzIce = Color(0xFFE8F4FE)
val SkyzzOrange = Color(0xFFFF6B00)
val SkyzzOrangeSoft = Color(0xFFFFF1E6)

val SurfaceLight = Color(0xFFF4F8FC)
val CardWhite = Color(0xFFFFFFFF)
val InkDark = Color(0xFF0F1F33)
val InkMuted = Color(0xFF5A6D82)
val BorderSoft = Color(0xFFE1EBF5)

val SurfaceDark = Color(0xFF091422)
val CardDark = Color(0xFF102236)
val InkLight = Color(0xFFF0F6FC)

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

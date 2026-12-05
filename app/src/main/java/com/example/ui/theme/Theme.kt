package com.example.ui.theme

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

@Composable
fun SkyzzPediaTheme(
    primaryHex: String? = null,
    darkHex: String? = null,
    lightHex: String? = null,
    accentHex: String? = null,
    darkTheme: Boolean = isSystemInDarkTheme(),
    content: @Composable () -> Unit
) {
    val primary = parseHexColor(primaryHex, SkyzzBlue)
    val secondary = parseHexColor(accentHex, SkyzzOrange)
    val primaryContainer = parseHexColor(lightHex, SkyzzIce)
    val darkPrimary = parseHexColor(darkHex, SkyzzCobalt)

    val colorScheme = if (darkTheme) {
        darkColorScheme(
            primary = primary,
            onPrimary = Color.White,
            primaryContainer = darkPrimary,
            onPrimaryContainer = Color.White,
            secondary = secondary,
            onSecondary = Color.White,
            secondaryContainer = Color(0xFF3E220D),
            onSecondaryContainer = SkyzzOrangeSoft,
            background = SurfaceDark,
            onBackground = InkLight,
            surface = CardDark,
            onSurface = InkLight,
            surfaceVariant = Color(0xFF172D46),
            onSurfaceVariant = Color(0xFFA7BBD0),
            outline = Color(0xFF28425E)
        )
    } else {
        lightColorScheme(
            primary = primary,
            onPrimary = Color.White,
            primaryContainer = primaryContainer,
            onPrimaryContainer = darkPrimary,
            secondary = secondary,
            onSecondary = Color.White,
            secondaryContainer = SkyzzOrangeSoft,
            onSecondaryContainer = Color(0xFF9A3E00),
            background = SurfaceLight,
            onBackground = InkDark,
            surface = CardWhite,
            onSurface = InkDark,
            surfaceVariant = Color(0xFFEAF1F8),
            onSurfaceVariant = InkMuted,
            outline = BorderSoft
        )
    }

    MaterialTheme(
        colorScheme = colorScheme,
        typography = SkyzzTypography,
        content = content
    )
}

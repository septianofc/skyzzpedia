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
    val secondary = parseHexColor(accentHex, SkyzzSky)
    val primaryContainer = parseHexColor(lightHex, SkyzzIce)
    val darkPrimary = parseHexColor(darkHex, SkyzzNavy)

    val colorScheme = if (darkTheme) {
        darkColorScheme(
            primary = primary,
            onPrimary = Color.White,
            primaryContainer = darkPrimary,
            onPrimaryContainer = Color.White,
            secondary = secondary,
            onSecondary = Color.White,
            secondaryContainer = Color(0xFF132D46),
            onSecondaryContainer = SkyzzIce,
            tertiary = SkyzzOrange,
            background = SurfaceDark,
            onBackground = InkLight,
            surface = CardDark,
            onSurface = InkLight,
            surfaceVariant = Color(0xFF142A44),
            onSurfaceVariant = Color(0xFFA7BBD0),
            outline = Color(0xFF243F5C)
        )
    } else {
        lightColorScheme(
            primary = primary,
            onPrimary = Color.White,
            primaryContainer = primaryContainer,
            onPrimaryContainer = darkPrimary,
            secondary = secondary,
            onSecondary = Color.White,
            secondaryContainer = Color(0xFFE0F2FE),
            onSecondaryContainer = SkyzzNavy,
            tertiary = SkyzzOrange,
            background = SurfaceLight,
            onBackground = InkDark,
            surface = CardWhite,
            onSurface = InkDark,
            surfaceVariant = Color(0xFFE9F0F8),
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

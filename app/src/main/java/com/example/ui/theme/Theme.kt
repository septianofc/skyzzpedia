package com.example.ui.theme

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Shapes
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp

private val SkyzzShapes = Shapes(
    extraSmall = RoundedCornerShape(8.dp),
    small = RoundedCornerShape(12.dp),
    medium = RoundedCornerShape(16.dp),
    large = RoundedCornerShape(20.dp),
    extraLarge = RoundedCornerShape(26.dp)
)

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
            secondaryContainer = Color(0xFF2C2C2E),
            onSecondaryContainer = SkyzzIce,
            tertiary = SkyzzOrange,
            background = SurfaceDark,
            onBackground = InkLight,
            surface = CardDark,
            onSurface = InkLight,
            surfaceVariant = Color(0xFF2C2C2E),
            onSurfaceVariant = Color(0xFF98989D),
            outline = Color(0xFF38383A)
        )
    } else {
        lightColorScheme(
            primary = primary,
            onPrimary = Color.White,
            primaryContainer = primaryContainer,
            onPrimaryContainer = darkPrimary,
            secondary = secondary,
            onSecondary = Color.White,
            secondaryContainer = Color(0xFFE5E5EA),
            onSecondaryContainer = InkDark,
            tertiary = SkyzzOrange,
            background = SurfaceLight,
            onBackground = InkDark,
            surface = CardWhite,
            onSurface = InkDark,
            surfaceVariant = Color(0xFFE5E5EA),
            onSurfaceVariant = InkMuted,
            outline = BorderSoft
        )
    }

    MaterialTheme(
        colorScheme = colorScheme,
        typography = SkyzzTypography,
        shapes = SkyzzShapes,
        content = content
    )
}

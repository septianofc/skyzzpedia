package com.example.ui.navigation

import android.graphics.Bitmap
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.defaultMinSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.List
import androidx.compose.material.icons.rounded.Home
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.Notifications
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material.icons.rounded.Settings
import androidx.compose.material.icons.rounded.ShoppingCart
import androidx.compose.material.icons.rounded.Star
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.example.core.NavItemConfig
import com.example.core.SkyzzEngine
import com.example.ui.theme.parseHexColor

/**
 * Dynamic Server-Driven Bottom Navigation Bar with unclipped elevated center circular button.
 */
@Composable
fun DynamicBottomBar(
    items: List<NavItemConfig>,
    activeNavKey: String,
    engine: SkyzzEngine,
    onSelect: (NavItemConfig) -> Unit
) {
    if (items.isEmpty()) return
    var lastTapMs by remember { mutableLongStateOf(0L) }
    fun handleTabTap(item: NavItemConfig) {
        if (item.navKey == activeNavKey) return
        val now = System.currentTimeMillis()
        if (now - lastTapMs < 250L) return
        lastTapMs = now
        onSelect(item)
    }
    Box(
        modifier = Modifier.fillMaxWidth(),
        contentAlignment = Alignment.BottomCenter
    ) {
        Surface(
            color = MaterialTheme.colorScheme.surface.copy(alpha = 0.96f),
            tonalElevation = 0.dp,
            shadowElevation = 2.dp,
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .fillMaxWidth()
        ) {
            Column(modifier = Modifier.fillMaxWidth()) {
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(0.5.dp)
                        .background(MaterialTheme.colorScheme.outline.copy(alpha = 0.45f))
                )
                Spacer(
                    modifier = Modifier
                        .fillMaxWidth()
                        .navigationBarsPadding()
                        .height(62.dp)
                )
            }
        }

        Row(
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .fillMaxWidth()
                .navigationBarsPadding()
                .padding(horizontal = 6.dp),
            horizontalArrangement = Arrangement.SpaceAround,
            verticalAlignment = Alignment.Bottom
        ) {
            items.forEach { item ->
                val isSelected = item.navKey == activeNavKey
                val isCenterCircle = item.position == "center" || item.shape == "circle_elevated"
                val activeTint = parseHexColor(item.activeColor, MaterialTheme.colorScheme.primary)
                val inactiveTint = parseHexColor(item.inactiveColor, MaterialTheme.colorScheme.onSurfaceVariant)

                if (isCenterCircle) {
                    Column(
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.Bottom,
                        modifier = Modifier
                            .weight(1f)
                            .defaultMinSize(minWidth = 60.dp, minHeight = 76.dp)
                            .clickable { handleTabTap(item) }
                            .padding(top = 2.dp, bottom = 6.dp)
                            .testTag("nav_item_${item.navKey}")
                    ) {
                        Box(
                            modifier = Modifier
                                .size(54.dp)
                                .shadow(8.dp, CircleShape)
                                .clip(CircleShape)
                                .background(
                                    Brush.linearGradient(
                                        listOf(activeTint, MaterialTheme.colorScheme.secondary)
                                    )
                                )
                                .border(3.dp, MaterialTheme.colorScheme.surface, CircleShape),
                            contentAlignment = Alignment.Center
                        ) {
                            DynamicNavIcon(
                                iconName = item.iconName,
                                iconUrl = item.iconUrl,
                                tint = Color.White,
                                size = 25.dp,
                                engine = engine,
                                contentDescription = item.label
                            )
                        }
                        Spacer(Modifier.height(3.dp))
                        Text(
                            text = item.label,
                            fontSize = 10.sp,
                            fontWeight = if (isSelected) FontWeight.Bold else FontWeight.SemiBold,
                            color = if (isSelected) activeTint else inactiveTint,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )
                    }
                } else {
                    Column(
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.Center,
                        modifier = Modifier
                            .weight(1f)
                            .height(64.dp)
                            .defaultMinSize(minHeight = 52.dp)
                            .clip(RoundedCornerShape(14.dp))
                            .clickable { handleTabTap(item) }
                            .padding(vertical = 4.dp)
                            .testTag("nav_item_${item.navKey}")
                    ) {
                        DynamicNavIcon(
                            iconName = item.iconName,
                            iconUrl = item.iconUrl,
                            tint = if (isSelected) activeTint else inactiveTint,
                            size = 22.dp,
                            engine = engine,
                            contentDescription = item.label
                        )
                        Spacer(Modifier.height(3.dp))
                        Text(
                            text = item.label,
                            fontSize = 11.sp,
                            fontWeight = if (isSelected) FontWeight.Bold else FontWeight.Medium,
                            color = if (isSelected) activeTint else inactiveTint,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun DynamicNavIcon(
    iconName: String,
    iconUrl: String?,
    tint: Color,
    size: Dp,
    engine: SkyzzEngine,
    contentDescription: String
) {
    var remoteBitmap by remember(iconUrl) { mutableStateOf<Bitmap?>(null) }
    LaunchedEffect(iconUrl) {
        if (!iconUrl.isNullOrBlank()) {
            remoteBitmap = engine.loadNavIconBitmap(iconUrl)
        }
    }
    val bmp = remoteBitmap
    if (bmp != null) {
        Image(
            bitmap = bmp.asImageBitmap(),
            contentDescription = contentDescription,
            modifier = Modifier.size(size),
            contentScale = ContentScale.Fit
        )
        return
    }
    val lower = iconName.lowercase()
    when {
        lower.contains("qr") || lower.contains("scan") -> QrisVectorIcon(tint = tint, size = size)
        lower.contains("chart") || lower.contains("rekap") || lower.contains("recap") -> ChartVectorIcon(tint = tint, size = size)
        lower.contains("clock") || lower.contains("history") || lower.contains("list") -> Icon(Icons.AutoMirrored.Rounded.List, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("user") || lower.contains("person") || lower.contains("profil") -> Icon(Icons.Rounded.Person, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("bell") || lower.contains("notif") -> Icon(Icons.Rounded.Notifications, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("cart") || lower.contains("shop") || lower.contains("store") -> Icon(Icons.Rounded.ShoppingCart, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("star") || lower.contains("poin") -> Icon(Icons.Rounded.Star, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("gear") || lower.contains("setting") -> Icon(Icons.Rounded.Settings, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("info") -> Icon(Icons.Rounded.Info, contentDescription, tint = tint, modifier = Modifier.size(size))
        else -> Icon(Icons.Rounded.Home, contentDescription, tint = tint, modifier = Modifier.size(size))
    }
}

@Composable
private fun QrisVectorIcon(tint: Color, size: Dp) {
    Canvas(modifier = Modifier.size(size)) {
        val w = this.size.width
        val h = this.size.height
        val s = w * 0.1f
        val box = w * 0.34f
        val stroke = Stroke(width = s)
        drawRoundRect(tint, Offset(s, s), Size(box, box), CornerRadius(3f, 3f), style = stroke)
        drawRoundRect(tint, Offset(w - box - s, s), Size(box, box), CornerRadius(3f, 3f), style = stroke)
        drawRoundRect(tint, Offset(s, h - box - s), Size(box, box), CornerRadius(3f, 3f), style = stroke)
        drawRect(tint, Offset(w * 0.58f, h * 0.58f), Size(w * 0.14f, h * 0.14f))
        drawRect(tint, Offset(w * 0.76f, h * 0.76f), Size(w * 0.14f, h * 0.14f))
        drawRect(tint, Offset(w * 0.76f, h * 0.58f), Size(w * 0.14f, h * 0.12f))
    }
}

@Composable
private fun ChartVectorIcon(tint: Color, size: Dp) {
    Canvas(modifier = Modifier.size(size)) {
        val w = this.size.width
        val h = this.size.height
        val barW = w * 0.2f
        val r = CornerRadius(4f, 4f)
        drawRoundRect(tint, Offset(w * 0.1f, h * 0.52f), Size(barW, h * 0.38f), r)
        drawRoundRect(tint, Offset(w * 0.4f, h * 0.22f), Size(barW, h * 0.68f), r)
        drawRoundRect(tint, Offset(w * 0.7f, h * 0.38f), Size(barW, h * 0.52f), r)
    }
}

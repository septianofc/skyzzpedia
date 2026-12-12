package com.example.ui

import android.os.SystemClock
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.example.R
import kotlinx.coroutines.delay

/**
 * Guards UI buttons, cards, and navigation taps against rapid accidental double-clicks.
 */
@Stable
class UiActionGuard(private val minIntervalMs: Long = 500L) {
    private var lastAllowedAtMs: Long = -minIntervalMs

    fun allow(nowMs: Long = safeNowMs()): Boolean {
        if (lastAllowedAtMs < 0L || nowMs < lastAllowedAtMs || (nowMs - lastAllowedAtMs) >= minIntervalMs) {
            lastAllowedAtMs = nowMs
            return true
        }
        return false
    }

    inline fun runGuarded(nowMs: Long = safeNowMs(), action: () -> Unit) {
        if (allow(nowMs)) {
            action()
        }
    }

    companion object {
        fun safeNowMs(): Long {
            return try {
                SystemClock.elapsedRealtime()
            } catch (_: Throwable) {
                System.currentTimeMillis()
            }
        }
    }
}

@Composable
fun rememberUiActionGuard(minIntervalMs: Long = 500L): UiActionGuard {
    return remember(minIntervalMs) { UiActionGuard(minIntervalMs) }
}

/**
 * Shopee-style 3-second hold Pull-to-Refresh state machine.
 * Only activates when scrollY == 0 and finger drags downward past [downThresholdPx],
 * then requires holding continuously for [holdDurationMs] (3000 ms) before triggering refresh.
 */
@Stable
class PullHoldRefreshController(
    val holdDurationMs: Long = 3_000L,
    val downThresholdPx: Float = 140f
) {
    var isHolding by mutableStateOf(false)
        private set

    var elapsedMs by mutableLongStateOf(0L)
        private set

    var triggered by mutableStateOf(false)
        private set

    val progress: Float
        get() = if (holdDurationMs <= 0L) 1f else (elapsedMs.toFloat() / holdDurationMs.toFloat()).coerceIn(0f, 1f)

    val remainingSeconds: Int
        get() = (((holdDurationMs - elapsedMs).coerceAtLeast(0L) + 999L) / 1000L).toInt().coerceAtLeast(0)

    private var downY: Float = 0f
    private var holdStartedAtMs: Long = 0L

    fun onTouchDown(scrollY: Int, y: Float) {
        downY = y
        reset()
    }

    fun onTouchMove(
        scrollY: Int,
        y: Float,
        nowMs: Long = System.currentTimeMillis()
    ): Boolean {
        if (scrollY > 0) {
            if (isHolding) reset()
            return false
        }
        if (triggered) return false
        val deltaY = y - downY
        if (!isHolding) {
            if (deltaY >= downThresholdPx) {
                isHolding = true
                holdStartedAtMs = nowMs
                elapsedMs = 0L
            }
            return false
        }
        // User slid back up sharply -> cancel hold
        if (deltaY < downThresholdPx * 0.4f) {
            reset()
            return false
        }
        return tick(nowMs)
    }

    fun tick(nowMs: Long = System.currentTimeMillis()): Boolean {
        if (!isHolding || triggered) return false
        val elapsed = (nowMs - holdStartedAtMs).coerceAtLeast(0L)
        elapsedMs = elapsed.coerceAtMost(holdDurationMs)
        if (elapsed >= holdDurationMs) {
            triggered = true
            isHolding = false
            return true
        }
        return false
    }

    fun onTouchRelease() {
        reset()
    }

    fun reset() {
        isHolding = false
        elapsedMs = 0L
        triggered = false
        holdStartedAtMs = 0L
    }
}

@Composable
fun PullHoldTickerEffect(
    controller: PullHoldRefreshController,
    onTriggerRefresh: () -> Unit
) {
    LaunchedEffect(controller.isHolding) {
        while (controller.isHolding) {
            if (controller.tick(System.currentTimeMillis())) {
                onTriggerRefresh()
                break
            }
            delay(50L)
        }
    }
}

@Composable
fun PullHoldRefreshOverlay(
    controller: PullHoldRefreshController,
    modifier: Modifier = Modifier
) {
    AnimatedVisibility(
        visible = controller.isHolding,
        enter = fadeIn(),
        exit = fadeOut(),
        modifier = modifier
    ) {
        Surface(
            shape = RoundedCornerShape(99.dp),
            color = MaterialTheme.colorScheme.surface.copy(alpha = 0.97f),
            tonalElevation = 6.dp,
            shadowElevation = 8.dp,
            modifier = Modifier
                .padding(top = 18.dp)
                .testTag("pull_hold_refresh_overlay")
        ) {
            Row(
                modifier = Modifier.padding(horizontal = 14.dp, vertical = 10.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                Box(
                    modifier = Modifier.size(38.dp),
                    contentAlignment = Alignment.Center
                ) {
                    CircularProgressIndicator(
                        progress = { controller.progress },
                        modifier = Modifier.size(38.dp),
                        strokeWidth = 3.dp,
                        color = MaterialTheme.colorScheme.primary,
                        trackColor = MaterialTheme.colorScheme.primary.copy(alpha = 0.16f)
                    )
                    Image(
                        painter = painterResource(R.drawable.logo_skyzz_pedia),
                        contentDescription = "Logo Skyzz Pedia",
                        contentScale = ContentScale.Crop,
                        modifier = Modifier
                            .size(26.dp)
                            .clip(CircleShape)
                    )
                }
                Text(
                    text = if (controller.remainingSeconds > 0) {
                        "Tahan ${controller.remainingSeconds} dtk untuk muat ulang..."
                    } else {
                        "Memuat ulang..."
                    },
                    style = MaterialTheme.typography.labelMedium,
                    fontWeight = FontWeight.Bold,
                    color = MaterialTheme.colorScheme.onSurface
                )
            }
        }
    }
}

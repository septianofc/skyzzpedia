package com.example.ui.theme

import androidx.compose.material.icons.Icons
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.graphics.vector.PathBuilder
import androidx.compose.ui.graphics.vector.path
import androidx.compose.ui.unit.dp

/**
 * Lightweight local Material Rounded vector definitions for the 34 extended icons
 * actually used by Skyzz Pedia, avoiding the ~30 MB material-icons-extended artifact.
 */
private inline fun buildIcon(
    name: String,
    autoMirror: Boolean = false,
    block: ImageVector.Builder.() -> Unit
): ImageVector = ImageVector.Builder(
    name = name,
    defaultWidth = 24.dp,
    defaultHeight = 24.dp,
    viewportWidth = 24f,
    viewportHeight = 24f,
    autoMirror = autoMirror
).apply(block).build()

private inline fun ImageVector.Builder.p(block: PathBuilder.() -> Unit) {
    path(fill = SolidColor(Color.Black), pathBuilder = block)
}

private var _openInNew: ImageVector? = null
val Icons.AutoMirrored.Rounded.OpenInNew: ImageVector
    get() = _openInNew ?: buildIcon("OpenInNew", autoMirror = true) {
        p { moveTo(18.0f,19.0f); horizontalLineTo(6.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); verticalLineTo(6.0f); curveToRelative(0f,-0.55f,0.45f,-1.0f,1f,-1.0f); horizontalLineToRelative(5.0f); curveToRelative(0.55f,0f,1f,-0.45f,1f,-1.0f); reflectiveCurveToRelative(-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineTo(5.0f); curveToRelative(-1.11f,0f,-2.0f,0.9f,-2.0f,2f); verticalLineToRelative(14.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(14.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); verticalLineToRelative(-6.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); reflectiveCurveToRelative(-1.0f,0.45f,-1.0f,1f); verticalLineToRelative(5.0f); curveToRelative(0f,0.55f,-0.45f,1f,-1.0f,1f); close(); moveTo(14.0f,4.0f); curveToRelative(0f,0.55f,0.45f,1f,1f,1f); horizontalLineToRelative(2.59f); lineToRelative(-9.13f,9.13f); curveToRelative(-0.39f,0.39f,-0.39f,1.02f,0f,1.41f); curveToRelative(0.39f,0.39f,1.02f,0.39f,1.41f,0f); lineTo(19.0f,6.41f); verticalLineTo(9.0f); curveToRelative(0f,0.55f,0.45f,1f,1f,1f); reflectiveCurveToRelative(1f,-0.45f,1f,-1.0f); verticalLineTo(4.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineToRelative(-5.0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); close() }
    }.also { _openInNew = it }

private var _accountBalanceWallet: ImageVector? = null
val Icons.Rounded.AccountBalanceWallet: ImageVector
    get() = _accountBalanceWallet ?: buildIcon("AccountBalanceWallet") {
        p { moveTo(10.0f,16.0f); lineTo(10.0f,8.0f); curveToRelative(0f,-1.1f,0.89f,-2.0f,2f,-2.0f); horizontalLineToRelative(9.0f); lineTo(21.0f,5.0f); curveToRelative(0f,-1.1f,-0.9f,-2.0f,-2.0f,-2.0f); lineTo(5.0f,3.0f); curveToRelative(-1.11f,0f,-2.0f,0.9f,-2.0f,2f); verticalLineToRelative(14.0f); curveToRelative(0f,1.1f,0.89f,2f,2f,2f); horizontalLineToRelative(14.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); verticalLineToRelative(-1.0f); horizontalLineToRelative(-9.0f); curveToRelative(-1.11f,0f,-2.0f,-0.9f,-2.0f,-2.0f); close(); moveTo(13.0f,8.0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); verticalLineToRelative(6.0f); curveToRelative(0f,0.55f,0.45f,1f,1f,1f); horizontalLineToRelative(9.0f); lineTo(22.0f,8.0f); horizontalLineToRelative(-9.0f); close(); moveTo(16.0f,13.5f); curveToRelative(-0.83f,0f,-1.5f,-0.67f,-1.5f,-1.5f); reflectiveCurveToRelative(0.67f,-1.5f,1.5f,-1.5f); reflectiveCurveToRelative(1.5f,0.67f,1.5f,1.5f); reflectiveCurveToRelative(-0.67f,1.5f,-1.5f,1.5f); close() }
    }.also { _accountBalanceWallet = it }

private var _arrowDownward: ImageVector? = null
val Icons.Rounded.ArrowDownward: ImageVector
    get() = _arrowDownward ?: buildIcon("ArrowDownward") {
        p { moveTo(11.0f,5.0f); verticalLineToRelative(11.17f); lineToRelative(-4.88f,-4.88f); curveToRelative(-0.39f,-0.39f,-1.03f,-0.39f,-1.42f,0f); curveToRelative(-0.39f,0.39f,-0.39f,1.02f,0f,1.41f); lineToRelative(6.59f,6.59f); curveToRelative(0.39f,0.39f,1.02f,0.39f,1.41f,0f); lineToRelative(6.59f,-6.59f); curveToRelative(0.39f,-0.39f,0.39f,-1.02f,0f,-1.41f); curveToRelative(-0.39f,-0.39f,-1.02f,-0.39f,-1.41f,0f); lineTo(13.0f,16.17f); verticalLineTo(5.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); reflectiveCurveToRelative(-1.0f,0.45f,-1.0f,1f); close() }
    }.also { _arrowDownward = it }

private var _arrowUpward: ImageVector? = null
val Icons.Rounded.ArrowUpward: ImageVector
    get() = _arrowUpward ?: buildIcon("ArrowUpward") {
        p { moveTo(13.0f,19.0f); verticalLineTo(7.83f); lineToRelative(4.88f,4.88f); curveToRelative(0.39f,0.39f,1.03f,0.39f,1.42f,0f); curveToRelative(0.39f,-0.39f,0.39f,-1.02f,0f,-1.41f); lineToRelative(-6.59f,-6.59f); curveToRelative(-0.39f,-0.39f,-1.02f,-0.39f,-1.41f,0f); lineToRelative(-6.6f,6.58f); curveToRelative(-0.39f,0.39f,-0.39f,1.02f,0f,1.41f); curveToRelative(0.39f,0.39f,1.02f,0.39f,1.41f,0f); lineTo(11.0f,7.83f); verticalLineTo(19.0f); curveToRelative(0f,0.55f,0.45f,1f,1f,1f); reflectiveCurveToRelative(1f,-0.45f,1f,-1.0f); close() }
    }.also { _arrowUpward = it }

private var _autoAwesome: ImageVector? = null
val Icons.Rounded.AutoAwesome: ImageVector
    get() = _autoAwesome ?: buildIcon("AutoAwesome") {
        p { moveTo(19.46f,8.0f); lineToRelative(0.79f,-1.75f); lineTo(22.0f,5.46f); curveToRelative(0.39f,-0.18f,0.39f,-0.73f,0f,-0.91f); lineToRelative(-1.75f,-0.79f); lineTo(19.46f,2f); curveToRelative(-0.18f,-0.39f,-0.73f,-0.39f,-0.91f,0f); lineToRelative(-0.79f,1.75f); lineTo(16.0f,4.54f); curveToRelative(-0.39f,0.18f,-0.39f,0.73f,0f,0.91f); lineToRelative(1.75f,0.79f); lineTo(18.54f,8.0f); curveTo(18.72f,8.39f,19.28f,8.39f,19.46f,8.0f); close(); moveTo(11.5f,9.5f); lineTo(9.91f,6.0f); curveTo(9.56f,5.22f,8.44f,5.22f,8.09f,6.0f); lineTo(6.5f,9.5f); lineTo(3.0f,11.09f); curveToRelative(-0.78f,0.36f,-0.78f,1.47f,0f,1.82f); lineToRelative(3.5f,1.59f); lineTo(8.09f,18.0f); curveToRelative(0.36f,0.78f,1.47f,0.78f,1.82f,0f); lineToRelative(1.59f,-3.5f); lineToRelative(3.5f,-1.59f); curveToRelative(0.78f,-0.36f,0.78f,-1.47f,0f,-1.82f); lineTo(11.5f,9.5f); close(); moveTo(18.54f,16.0f); lineToRelative(-0.79f,1.75f); lineTo(16.0f,18.54f); curveToRelative(-0.39f,0.18f,-0.39f,0.73f,0f,0.91f); lineToRelative(1.75f,0.79f); lineTo(18.54f,22.0f); curveToRelative(0.18f,0.39f,0.73f,0.39f,0.91f,0f); lineToRelative(0.79f,-1.75f); lineTo(22.0f,19.46f); curveToRelative(0.39f,-0.18f,0.39f,-0.73f,0f,-0.91f); lineToRelative(-1.75f,-0.79f); lineTo(19.46f,16.0f); curveTo(19.28f,15.61f,18.72f,15.61f,18.54f,16.0f); close() }
    }.also { _autoAwesome = it }

private var _bluetooth: ImageVector? = null
val Icons.Rounded.Bluetooth: ImageVector
    get() = _bluetooth ?: buildIcon("Bluetooth") {
        p { moveTo(17.0f,7.0f); lineToRelative(-4.29f,-4.29f); curveToRelative(-0.63f,-0.63f,-1.71f,-0.19f,-1.71f,0.7f); verticalLineToRelative(6.18f); lineTo(7.11f,5.7f); curveToRelative(-0.39f,-0.39f,-1.02f,-0.39f,-1.41f,0f); curveToRelative(-0.39f,0.39f,-0.39f,1.02f,0f,1.41f); lineTo(10.59f,12.0f); lineTo(5.7f,16.89f); curveToRelative(-0.39f,0.39f,-0.39f,1.02f,0f,1.41f); curveToRelative(0.39f,0.39f,1.02f,0.39f,1.41f,0f); lineTo(11.0f,14.41f); verticalLineToRelative(6.18f); curveToRelative(0f,0.89f,1.08f,1.34f,1.71f,0.71f); lineTo(17.0f,17.0f); curveToRelative(0.39f,-0.39f,0.39f,-1.02f,0f,-1.41f); lineTo(13.41f,12.0f); lineTo(17.0f,8.42f); curveToRelative(0.39f,-0.39f,0.39f,-1.03f,0f,-1.42f); close(); moveTo(13.0f,5.83f); lineToRelative(1.88f,1.88f); lineTo(13.0f,9.59f); lineTo(13.0f,5.83f); close(); moveTo(14.88f,16.29f); lineTo(13.0f,18.17f); verticalLineToRelative(-3.76f); lineToRelative(1.88f,1.88f); close() }
    }.also { _bluetooth = it }

private var _bolt: ImageVector? = null
val Icons.Rounded.Bolt: ImageVector
    get() = _bolt ?: buildIcon("Bolt") {
        p { moveTo(10.67f,21.0f); lineTo(10.67f,21.0f); curveToRelative(-0.35f,0f,-0.62f,-0.31f,-0.57f,-0.66f); lineTo(11.0f,14.0f); horizontalLineTo(7.5f); curveToRelative(-0.88f,0f,-0.33f,-0.75f,-0.31f,-0.78f); curveToRelative(1.26f,-2.23f,3.15f,-5.53f,5.65f,-9.93f); curveToRelative(0.1f,-0.18f,0.3f,-0.29f,0.5f,-0.29f); horizontalLineToRelative(0f); curveToRelative(0.35f,0f,0.62f,0.31f,0.57f,0.66f); lineTo(13.01f,10.0f); horizontalLineToRelative(3.51f); curveToRelative(0.4f,0f,0.62f,0.19f,0.4f,0.66f); curveToRelative(-3.29f,5.74f,-5.2f,9.09f,-5.75f,10.05f); curveTo(11.07f,20.89f,10.88f,21.0f,10.67f,21.0f); close() }
    }.also { _bolt = it }

private var _cameraAlt: ImageVector? = null
val Icons.Rounded.CameraAlt: ImageVector
    get() = _cameraAlt ?: buildIcon("CameraAlt") {
        p { moveTo(12.0f,12.0f); moveToRelative(-3.0f,0f); arcToRelative(3.0f,3.0f,0f,true,true,6.0f,0f); arcToRelative(3.0f,3.0f,0f,true,true,-6.0f,0f) }
        p { moveTo(20.0f,4.0f); horizontalLineToRelative(-3.17f); lineToRelative(-1.24f,-1.35f); curveToRelative(-0.37f,-0.41f,-0.91f,-0.65f,-1.47f,-0.65f); lineTo(9.88f,2f); curveToRelative(-0.56f,0f,-1.1f,0.24f,-1.48f,0.65f); lineTo(7.17f,4.0f); lineTo(4.0f,4.0f); curveToRelative(-1.1f,0f,-2.0f,0.9f,-2.0f,2f); verticalLineToRelative(12.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(16.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); lineTo(22.0f,6.0f); curveToRelative(0f,-1.1f,-0.9f,-2.0f,-2.0f,-2.0f); close(); moveTo(12.0f,17.0f); curveToRelative(-2.76f,0f,-5.0f,-2.24f,-5.0f,-5.0f); reflectiveCurveToRelative(2.24f,-5.0f,5.0f,-5.0f); reflectiveCurveToRelative(5.0f,2.24f,5.0f,5.0f); reflectiveCurveToRelative(-2.24f,5.0f,-5.0f,5.0f); close() }
    }.also { _cameraAlt = it }

private var _cancel: ImageVector? = null
val Icons.Rounded.Cancel: ImageVector
    get() = _cancel ?: buildIcon("Cancel") {
        p { moveTo(12.0f,2f); curveTo(6.47f,2f,2f,6.47f,2f,12.0f); reflectiveCurveToRelative(4.47f,10.0f,10.0f,10.0f); reflectiveCurveToRelative(10.0f,-4.47f,10.0f,-10.0f); reflectiveCurveTo(17.53f,2f,12.0f,2f); close(); moveTo(16.3f,16.3f); curveToRelative(-0.39f,0.39f,-1.02f,0.39f,-1.41f,0f); lineTo(12.0f,13.41f); lineTo(9.11f,16.3f); curveToRelative(-0.39f,0.39f,-1.02f,0.39f,-1.41f,0f); curveToRelative(-0.39f,-0.39f,-0.39f,-1.02f,0f,-1.41f); lineTo(10.59f,12.0f); lineTo(7.7f,9.11f); curveToRelative(-0.39f,-0.39f,-0.39f,-1.02f,0f,-1.41f); curveToRelative(0.39f,-0.39f,1.02f,-0.39f,1.41f,0f); lineTo(12.0f,10.59f); lineToRelative(2.89f,-2.89f); curveToRelative(0.39f,-0.39f,1.02f,-0.39f,1.41f,0f); curveToRelative(0.39f,0.39f,0.39f,1.02f,0f,1.41f); lineTo(13.41f,12.0f); lineToRelative(2.89f,2.89f); curveToRelative(0.38f,0.38f,0.38f,1.02f,0f,1.41f); close() }
    }.also { _cancel = it }

private var _cardGiftcard: ImageVector? = null
val Icons.Rounded.CardGiftcard: ImageVector
    get() = _cardGiftcard ?: buildIcon("CardGiftcard") {
        p { moveTo(20.0f,6.0f); horizontalLineToRelative(-2.18f); curveToRelative(0.11f,-0.31f,0.18f,-0.65f,0.18f,-1.0f); curveToRelative(0f,-1.66f,-1.34f,-3.0f,-3.0f,-3.0f); curveToRelative(-1.05f,0f,-1.96f,0.54f,-2.5f,1.35f); lineToRelative(-0.5f,0.67f); lineToRelative(-0.5f,-0.68f); curveTo(10.96f,2.54f,10.05f,2f,9.0f,2f); curveTo(7.34f,2f,6.0f,3.34f,6.0f,5.0f); curveToRelative(0f,0.35f,0.07f,0.69f,0.18f,1f); lineTo(4.0f,6.0f); curveToRelative(-1.11f,0f,-1.99f,0.89f,-1.99f,2f); lineTo(2f,19.0f); curveToRelative(0f,1.11f,0.89f,2f,2f,2f); horizontalLineToRelative(16.0f); curveToRelative(1.11f,0f,2f,-0.89f,2f,-2.0f); lineTo(22.0f,8.0f); curveToRelative(0f,-1.11f,-0.89f,-2.0f,-2.0f,-2.0f); close(); moveTo(15.0f,4.0f); curveToRelative(0.55f,0f,1f,0.45f,1f,1f); reflectiveCurveToRelative(-0.45f,1f,-1.0f,1f); reflectiveCurveToRelative(-1.0f,-0.45f,-1.0f,-1.0f); reflectiveCurveToRelative(0.45f,-1.0f,1f,-1.0f); close(); moveTo(9.0f,4.0f); curveToRelative(0.55f,0f,1f,0.45f,1f,1f); reflectiveCurveToRelative(-0.45f,1f,-1.0f,1f); reflectiveCurveToRelative(-1.0f,-0.45f,-1.0f,-1.0f); reflectiveCurveToRelative(0.45f,-1.0f,1f,-1.0f); close(); moveTo(20.0f,19.0f); lineTo(4.0f,19.0f); verticalLineToRelative(-2.0f); horizontalLineToRelative(16.0f); verticalLineToRelative(2f); close(); moveTo(20.0f,14.0f); lineTo(4.0f,14.0f); lineTo(4.0f,9.0f); curveToRelative(0f,-0.55f,0.45f,-1.0f,1f,-1.0f); horizontalLineToRelative(4.08f); lineTo(7.6f,10.02f); curveToRelative(-0.33f,0.45f,-0.23f,1.08f,0.22f,1.4f); curveToRelative(0.44f,0.32f,1.07f,0.22f,1.39f,-0.22f); lineTo(12.0f,7.4f); lineToRelative(2.79f,3.8f); curveToRelative(0.32f,0.44f,0.95f,0.54f,1.39f,0.22f); curveToRelative(0.45f,-0.32f,0.55f,-0.95f,0.22f,-1.4f); lineTo(14.92f,8.0f); lineTo(19.0f,8.0f); curveToRelative(0.55f,0f,1f,0.45f,1f,1f); verticalLineToRelative(5.0f); close() }
    }.also { _cardGiftcard = it }

private var _confirmationNumber: ImageVector? = null
val Icons.Rounded.ConfirmationNumber: ImageVector
    get() = _confirmationNumber ?: buildIcon("ConfirmationNumber") {
        p { moveTo(22.0f,8.54f); lineTo(22.0f,6.0f); curveToRelative(0f,-1.1f,-0.9f,-2.0f,-2.0f,-2.0f); lineTo(4.0f,4.0f); curveToRelative(-1.1f,0f,-1.99f,0.89f,-1.99f,2f); verticalLineToRelative(2.54f); curveToRelative(0f,0.69f,0.33f,1.37f,0.94f,1.69f); curveTo(3.58f,10.58f,4.0f,11.24f,4.0f,12.0f); reflectiveCurveToRelative(-0.43f,1.43f,-1.06f,1.76f); curveToRelative(-0.6f,0.33f,-0.94f,1.01f,-0.94f,1.7f); lineTo(2f,18.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(16.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); verticalLineToRelative(-2.54f); curveToRelative(0f,-0.69f,-0.34f,-1.37f,-0.94f,-1.7f); curveToRelative(-0.63f,-0.34f,-1.06f,-1.0f,-1.06f,-1.76f); reflectiveCurveToRelative(0.43f,-1.42f,1.06f,-1.76f); curveToRelative(0.6f,-0.33f,0.94f,-1.01f,0.94f,-1.7f); close(); moveTo(13.0f,17.5f); horizontalLineToRelative(-2.0f); verticalLineToRelative(-2.0f); horizontalLineToRelative(2f); verticalLineToRelative(2f); close(); moveTo(13.0f,13.0f); horizontalLineToRelative(-2.0f); verticalLineToRelative(-2.0f); horizontalLineToRelative(2f); verticalLineToRelative(2f); close(); moveTo(13.0f,8.5f); horizontalLineToRelative(-2.0f); verticalLineToRelative(-2.0f); horizontalLineToRelative(2f); verticalLineToRelative(2f); close() }
    }.also { _confirmationNumber = it }

private var _contentCopy: ImageVector? = null
val Icons.Rounded.ContentCopy: ImageVector
    get() = _contentCopy ?: buildIcon("ContentCopy") {
        p { moveTo(15.0f,20.0f); horizontalLineTo(5.0f); verticalLineTo(7.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineToRelative(0f); curveTo(3.45f,6.0f,3.0f,6.45f,3.0f,7.0f); verticalLineToRelative(13.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(10.0f); curveToRelative(0.55f,0f,1f,-0.45f,1f,-1.0f); verticalLineToRelative(0f); curveTo(16.0f,20.45f,15.55f,20.0f,15.0f,20.0f); close(); moveTo(20.0f,16.0f); verticalLineTo(4.0f); curveToRelative(0f,-1.1f,-0.9f,-2.0f,-2.0f,-2.0f); horizontalLineTo(9.0f); curveTo(7.9f,2f,7.0f,2.9f,7.0f,4.0f); verticalLineToRelative(12.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(9.0f); curveTo(19.1f,18.0f,20.0f,17.1f,20.0f,16.0f); close(); moveTo(18.0f,16.0f); horizontalLineTo(9.0f); verticalLineTo(4.0f); horizontalLineToRelative(9.0f); verticalLineTo(16.0f); close() }
    }.also { _contentCopy = it }

private var _deleteOutline: ImageVector? = null
val Icons.Rounded.DeleteOutline: ImageVector
    get() = _deleteOutline ?: buildIcon("DeleteOutline") {
        p { moveTo(6.0f,19.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(8.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); lineTo(18.0f,9.0f); curveToRelative(0f,-1.1f,-0.9f,-2.0f,-2.0f,-2.0f); lineTo(8.0f,7.0f); curveToRelative(-1.1f,0f,-2.0f,0.9f,-2.0f,2f); verticalLineToRelative(10.0f); close(); moveTo(9.0f,9.0f); horizontalLineToRelative(6.0f); curveToRelative(0.55f,0f,1f,0.45f,1f,1f); verticalLineToRelative(8.0f); curveToRelative(0f,0.55f,-0.45f,1f,-1.0f,1f); lineTo(9.0f,19.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); verticalLineToRelative(-8.0f); curveToRelative(0f,-0.55f,0.45f,-1.0f,1f,-1.0f); close(); moveTo(15.5f,4.0f); lineToRelative(-0.71f,-0.71f); curveToRelative(-0.18f,-0.18f,-0.44f,-0.29f,-0.7f,-0.29f); lineTo(9.91f,3.0f); curveToRelative(-0.26f,0f,-0.52f,0.11f,-0.7f,0.29f); lineTo(8.5f,4.0f); lineTo(6.0f,4.0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); reflectiveCurveToRelative(0.45f,1f,1f,1f); horizontalLineToRelative(12.0f); curveToRelative(0.55f,0f,1f,-0.45f,1f,-1.0f); reflectiveCurveToRelative(-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineToRelative(-2.5f); close() }
    }.also { _deleteOutline = it }

private var _download: ImageVector? = null
val Icons.Rounded.Download: ImageVector
    get() = _download ?: buildIcon("Download") {
        p { moveTo(16.59f,9.0f); horizontalLineTo(15.0f); verticalLineTo(4.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineToRelative(-4.0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); verticalLineToRelative(5.0f); horizontalLineTo(7.41f); curveToRelative(-0.89f,0f,-1.34f,1.08f,-0.71f,1.71f); lineToRelative(4.59f,4.59f); curveToRelative(0.39f,0.39f,1.02f,0.39f,1.41f,0f); lineToRelative(4.59f,-4.59f); curveToRelative(0.63f,-0.63f,0.19f,-1.71f,-0.7f,-1.71f); close(); moveTo(5.0f,19.0f); curveToRelative(0f,0.55f,0.45f,1f,1f,1f); horizontalLineToRelative(12.0f); curveToRelative(0.55f,0f,1f,-0.45f,1f,-1.0f); reflectiveCurveToRelative(-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineTo(6.0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); close() }
    }.also { _download = it }

private var _errorOutline: ImageVector? = null
val Icons.Rounded.ErrorOutline: ImageVector
    get() = _errorOutline ?: buildIcon("ErrorOutline") {
        p { moveTo(12.0f,7.0f); curveToRelative(0.55f,0f,1f,0.45f,1f,1f); verticalLineToRelative(4.0f); curveToRelative(0f,0.55f,-0.45f,1f,-1.0f,1f); reflectiveCurveToRelative(-1.0f,-0.45f,-1.0f,-1.0f); lineTo(11.0f,8.0f); curveToRelative(0f,-0.55f,0.45f,-1.0f,1f,-1.0f); close(); moveTo(11.99f,2f); curveTo(6.47f,2f,2f,6.48f,2f,12.0f); reflectiveCurveToRelative(4.47f,10.0f,9.99f,10.0f); curveTo(17.52f,22.0f,22.0f,17.52f,22.0f,12.0f); reflectiveCurveTo(17.52f,2f,11.99f,2f); close(); moveTo(12.0f,20.0f); curveToRelative(-4.42f,0f,-8.0f,-3.58f,-8.0f,-8.0f); reflectiveCurveToRelative(3.58f,-8.0f,8.0f,-8.0f); reflectiveCurveToRelative(8.0f,3.58f,8.0f,8.0f); reflectiveCurveToRelative(-3.58f,8.0f,-8.0f,8.0f); close(); moveTo(13.0f,17.0f); horizontalLineToRelative(-2.0f); verticalLineToRelative(-2.0f); horizontalLineToRelative(2f); verticalLineToRelative(2f); close() }
    }.also { _errorOutline = it }

private var _flashlightOff: ImageVector? = null
val Icons.Rounded.FlashlightOff: ImageVector
    get() = _flashlightOff ?: buildIcon("FlashlightOff") {
        p { moveTo(18.0f,5.0f); verticalLineTo(4.0f); curveToRelative(0f,-1.1f,-0.9f,-2.0f,-2.0f,-2.0f); horizontalLineTo(8.0f); curveTo(7.14f,2f,6.42f,2.54f,6.13f,3.3f); lineTo(7.83f,5.0f); horizontalLineTo(18.0f); close() }
        p { moveTo(16.0f,11.0f); lineToRelative(2f,-3.0f); lineToRelative(0f,-1.0f); lineToRelative(-8.17f,0f); lineToRelative(6.17f,6.17f); close() }
        p { moveTo(2.1f,3.51f); lineTo(2.1f,3.51f); curveToRelative(-0.39f,0.39f,-0.39f,1.02f,0f,1.41f); lineToRelative(5.9f,5.9f); lineTo(8.0f,20.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(4.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); verticalLineToRelative(-1.17f); lineToRelative(3.07f,3.07f); curveToRelative(0.39f,0.39f,1.02f,0.39f,1.41f,0f); lineToRelative(0f,0f); curveToRelative(0.39f,-0.39f,0.39f,-1.02f,0f,-1.41f); lineTo(3.51f,3.51f); curveTo(3.12f,3.12f,2.49f,3.12f,2.1f,3.51f); close() }
    }.also { _flashlightOff = it }

private var _flashlightOn: ImageVector? = null
val Icons.Rounded.FlashlightOn: ImageVector
    get() = _flashlightOn ?: buildIcon("FlashlightOn") {
        p { moveTo(6.0f,4.0f); verticalLineToRelative(1f); horizontalLineToRelative(12.0f); verticalLineTo(4.0f); curveToRelative(0f,-1.1f,-0.9f,-2.0f,-2.0f,-2.0f); horizontalLineTo(8.0f); curveTo(6.9f,2f,6.0f,2.9f,6.0f,4.0f); close() }
        p { moveTo(6.0f,7.0f); verticalLineToRelative(1f); lineToRelative(2f,3.0f); verticalLineToRelative(9.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(4.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); verticalLineToRelative(-9.0f); lineToRelative(2f,-3.0f); verticalLineTo(7.0f); horizontalLineTo(6.0f); close(); moveTo(12.0f,15.5f); curveToRelative(-0.83f,0f,-1.5f,-0.67f,-1.5f,-1.5f); reflectiveCurveToRelative(0.67f,-1.5f,1.5f,-1.5f); reflectiveCurveToRelative(1.5f,0.67f,1.5f,1.5f); reflectiveCurveTo(12.83f,15.5f,12.0f,15.5f); close() }
    }.also { _flashlightOn = it }

private var _gppBad: ImageVector? = null
val Icons.Rounded.GppBad: ImageVector
    get() = _gppBad ?: buildIcon("GppBad") {
        p { moveTo(18.7f,4.51f); lineToRelative(-6.0f,-2.25f); curveToRelative(-0.45f,-0.17f,-0.95f,-0.17f,-1.4f,0f); lineToRelative(-6.0f,2.25f); curveTo(4.52f,4.81f,4.0f,5.55f,4.0f,6.39f); verticalLineToRelative(4.7f); curveToRelative(0f,4.94f,3.27f,9.57f,7.71f,10.83f); curveToRelative(0.19f,0.05f,0.39f,0.05f,0.57f,0f); curveTo(16.73f,20.66f,20.0f,16.03f,20.0f,11.09f); verticalLineToRelative(-4.7f); curveTo(20.0f,5.55f,19.48f,4.81f,18.7f,4.51f); close(); moveTo(14.8f,14.79f); lineTo(14.8f,14.79f); curveToRelative(-0.39f,0.39f,-1.02f,0.39f,-1.41f,0.01f); lineTo(12.0f,13.42f); lineToRelative(-1.39f,1.38f); curveToRelative(-0.39f,0.39f,-1.02f,0.39f,-1.41f,0f); lineToRelative(0f,0f); curveToRelative(-0.39f,-0.39f,-0.39f,-1.02f,0f,-1.41f); lineTo(10.59f,12.0f); lineTo(9.2f,10.61f); curveToRelative(-0.39f,-0.39f,-0.39f,-1.02f,0f,-1.41f); curveToRelative(0.39f,-0.39f,1.02f,-0.39f,1.41f,0f); lineTo(12.0f,10.59f); lineToRelative(1.39f,-1.39f); curveToRelative(0.39f,-0.39f,1.02f,-0.39f,1.41f,0f); lineToRelative(0f,0f); curveToRelative(0.39f,0.39f,0.39f,1.02f,0f,1.41f); lineTo(13.42f,12.0f); lineToRelative(1.38f,1.38f); curveTo(15.19f,13.77f,15.19f,14.4f,14.8f,14.79f); close() }
    }.also { _gppBad = it }

private var _history: ImageVector? = null
val Icons.Rounded.History: ImageVector
    get() = _history ?: buildIcon("History") {
        p { moveTo(13.26f,3.0f); curveTo(8.17f,2.86f,4.0f,6.95f,4.0f,12.0f); lineTo(2.21f,12.0f); curveToRelative(-0.45f,0f,-0.67f,0.54f,-0.35f,0.85f); lineToRelative(2.79f,2.8f); curveToRelative(0.2f,0.2f,0.51f,0.2f,0.71f,0f); lineToRelative(2.79f,-2.8f); curveToRelative(0.31f,-0.31f,0.09f,-0.85f,-0.36f,-0.85f); lineTo(6.0f,12.0f); curveToRelative(0f,-3.9f,3.18f,-7.05f,7.1f,-7.0f); curveToRelative(3.72f,0.05f,6.85f,3.18f,6.9f,6.9f); curveToRelative(0.05f,3.91f,-3.1f,7.1f,-7.0f,7.1f); curveToRelative(-1.61f,0f,-3.1f,-0.55f,-4.28f,-1.48f); curveToRelative(-0.4f,-0.31f,-0.96f,-0.28f,-1.32f,0.08f); curveToRelative(-0.42f,0.42f,-0.39f,1.13f,0.08f,1.49f); curveTo(9.0f,20.29f,10.91f,21.0f,13.0f,21.0f); curveToRelative(5.05f,0f,9.14f,-4.17f,9.0f,-9.26f); curveToRelative(-0.13f,-4.69f,-4.05f,-8.61f,-8.74f,-8.74f); close(); moveTo(12.75f,8.0f); curveToRelative(-0.41f,0f,-0.75f,0.34f,-0.75f,0.75f); verticalLineToRelative(3.68f); curveToRelative(0f,0.35f,0.19f,0.68f,0.49f,0.86f); lineToRelative(3.12f,1.85f); curveToRelative(0.36f,0.21f,0.82f,0.09f,1.03f,-0.26f); curveToRelative(0.21f,-0.36f,0.09f,-0.82f,-0.26f,-1.03f); lineToRelative(-2.88f,-1.71f); verticalLineToRelative(-3.4f); curveToRelative(0f,-0.4f,-0.34f,-0.74f,-0.75f,-0.74f); close() }
    }.also { _history = it }

private var _hourglassTop: ImageVector? = null
val Icons.Rounded.HourglassTop: ImageVector
    get() = _hourglassTop ?: buildIcon("HourglassTop") {
        p { moveTo(8.0f,2f); curveTo(6.9f,2f,6.0f,2.9f,6.0f,4.0f); lineToRelative(0.01f,3.18f); curveToRelative(0f,0.53f,0.21f,1.03f,0.58f,1.41f); lineTo(10.0f,12.0f); lineToRelative(-3.41f,3.43f); curveToRelative(-0.37f,0.37f,-0.58f,0.88f,-0.58f,1.41f); lineTo(6.0f,20.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(8.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); verticalLineToRelative(-3.16f); curveToRelative(0f,-0.53f,-0.21f,-1.04f,-0.58f,-1.41f); lineTo(14.0f,12.0f); lineToRelative(3.41f,-3.4f); curveTo(17.79f,8.22f,18.0f,7.71f,18.0f,7.18f); verticalLineTo(4.0f); curveToRelative(0f,-1.1f,-0.9f,-2.0f,-2.0f,-2.0f); horizontalLineTo(8.0f); close(); moveTo(16.0f,16.91f); verticalLineTo(19.0f); curveToRelative(0f,0.55f,-0.45f,1f,-1.0f,1f); horizontalLineTo(9.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); verticalLineToRelative(-2.09f); curveToRelative(0f,-0.27f,0.11f,-0.52f,0.29f,-0.71f); lineTo(12.0f,12.5f); lineToRelative(3.71f,3.71f); curveTo(15.89f,16.39f,16.0f,16.65f,16.0f,16.91f); close() }
    }.also { _hourglassTop = it }

private var _image: ImageVector? = null
val Icons.Rounded.Image: ImageVector
    get() = _image ?: buildIcon("Image") {
        p { moveTo(21.0f,19.0f); verticalLineTo(5.0f); curveToRelative(0f,-1.1f,-0.9f,-2.0f,-2.0f,-2.0f); horizontalLineTo(5.0f); curveToRelative(-1.1f,0f,-2.0f,0.9f,-2.0f,2f); verticalLineToRelative(14.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(14.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); close(); moveTo(8.9f,13.98f); lineToRelative(2.1f,2.53f); lineToRelative(3.1f,-3.99f); curveToRelative(0.2f,-0.26f,0.6f,-0.26f,0.8f,0.01f); lineToRelative(3.51f,4.68f); curveToRelative(0.25f,0.33f,0.01f,0.8f,-0.4f,0.8f); horizontalLineTo(6.02f); curveToRelative(-0.42f,0f,-0.65f,-0.48f,-0.39f,-0.81f); lineTo(8.12f,14.0f); curveToRelative(0.19f,-0.26f,0.57f,-0.27f,0.78f,-0.02f); close() }
    }.also { _image = it }

private var _markEmailRead: ImageVector? = null
val Icons.Rounded.MarkEmailRead: ImageVector
    get() = _markEmailRead ?: buildIcon("MarkEmailRead") {
        p { moveTo(18.05f,21.29f); curveToRelative(-0.39f,0.39f,-1.02f,0.39f,-1.41f,0f); lineToRelative(-2.12f,-2.12f); curveToRelative(-0.39f,-0.39f,-0.39f,-1.02f,0f,-1.41f); horizontalLineToRelative(0f); curveToRelative(0.39f,-0.39f,1.02f,-0.39f,1.41f,0f); lineToRelative(1.41f,1.41f); lineToRelative(3.54f,-3.54f); curveToRelative(0.39f,-0.39f,1.02f,-0.39f,1.41f,0f); lineToRelative(0f,0f); curveToRelative(0.39f,0.39f,0.39f,1.02f,0f,1.41f); lineTo(18.05f,21.29f); close(); moveTo(12.08f,20.0f); horizontalLineTo(4.0f); curveToRelative(-1.1f,0f,-2.0f,-0.9f,-2.0f,-2.0f); verticalLineTo(6.0f); curveToRelative(0f,-1.1f,0.9f,-2.0f,2f,-2.0f); horizontalLineToRelative(16.0f); curveToRelative(1.1f,0f,2f,0.9f,2f,2f); verticalLineToRelative(6.68f); curveTo(21.09f,12.25f,20.08f,12.0f,19.0f,12.0f); curveToRelative(-3.87f,0f,-7.0f,3.13f,-7.0f,7.0f); curveTo(12.0f,19.34f,12.03f,19.67f,12.08f,20.0f); close(); moveTo(11.47f,12.67f); curveToRelative(0.32f,0.2f,0.74f,0.2f,1.06f,0f); lineToRelative(7.07f,-4.42f); curveTo(19.85f,8.09f,20.0f,7.82f,20.0f,7.53f); curveToRelative(0f,-0.67f,-0.73f,-1.07f,-1.3f,-0.72f); lineTo(12.0f,11.0f); lineTo(5.3f,6.81f); curveTo(4.73f,6.46f,4.0f,6.86f,4.0f,7.53f); curveToRelative(0f,0.29f,0.15f,0.56f,0.4f,0.72f); lineTo(11.47f,12.67f); close() }
    }.also { _markEmailRead = it }

private var _payment: ImageVector? = null
val Icons.Rounded.Payment: ImageVector
    get() = _payment ?: buildIcon("Payment") {
        p { moveTo(20.0f,4.0f); lineTo(4.0f,4.0f); curveToRelative(-1.11f,0f,-1.99f,0.89f,-1.99f,2f); lineTo(2f,18.0f); curveToRelative(0f,1.11f,0.89f,2f,2f,2f); horizontalLineToRelative(16.0f); curveToRelative(1.11f,0f,2f,-0.89f,2f,-2.0f); lineTo(22.0f,6.0f); curveToRelative(0f,-1.11f,-0.89f,-2.0f,-2.0f,-2.0f); close(); moveTo(19.0f,18.0f); lineTo(5.0f,18.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); verticalLineToRelative(-5.0f); horizontalLineToRelative(16.0f); verticalLineToRelative(5.0f); curveToRelative(0f,0.55f,-0.45f,1f,-1.0f,1f); close(); moveTo(20.0f,8.0f); lineTo(4.0f,8.0f); lineTo(4.0f,7.0f); curveToRelative(0f,-0.55f,0.45f,-1.0f,1f,-1.0f); horizontalLineToRelative(14.0f); curveToRelative(0.55f,0f,1f,0.45f,1f,1f); verticalLineToRelative(1f); close() }
    }.also { _payment = it }

private var _pictureAsPdf: ImageVector? = null
val Icons.Rounded.PictureAsPdf: ImageVector
    get() = _pictureAsPdf ?: buildIcon("PictureAsPdf") {
        p { moveTo(20.0f,2f); lineTo(8.0f,2f); curveToRelative(-1.1f,0f,-2.0f,0.9f,-2.0f,2f); verticalLineToRelative(12.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(12.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); lineTo(22.0f,4.0f); curveToRelative(0f,-1.1f,-0.9f,-2.0f,-2.0f,-2.0f); close(); moveTo(11.5f,9.5f); curveToRelative(0f,0.83f,-0.67f,1.5f,-1.5f,1.5f); lineTo(9.0f,11.0f); verticalLineToRelative(1.25f); curveToRelative(0f,0.41f,-0.34f,0.75f,-0.75f,0.75f); reflectiveCurveToRelative(-0.75f,-0.34f,-0.75f,-0.75f); lineTo(7.5f,8.0f); curveToRelative(0f,-0.55f,0.45f,-1.0f,1f,-1.0f); lineTo(10.0f,7.0f); curveToRelative(0.83f,0f,1.5f,0.67f,1.5f,1.5f); verticalLineToRelative(1f); close(); moveTo(16.5f,11.5f); curveToRelative(0f,0.83f,-0.67f,1.5f,-1.5f,1.5f); horizontalLineToRelative(-2.0f); curveToRelative(-0.28f,0f,-0.5f,-0.22f,-0.5f,-0.5f); verticalLineToRelative(-5.0f); curveToRelative(0f,-0.28f,0.22f,-0.5f,0.5f,-0.5f); horizontalLineToRelative(2f); curveToRelative(0.83f,0f,1.5f,0.67f,1.5f,1.5f); verticalLineToRelative(3.0f); close(); moveTo(20.5f,7.75f); curveToRelative(0f,0.41f,-0.34f,0.75f,-0.75f,0.75f); lineTo(19.0f,8.5f); verticalLineToRelative(1f); horizontalLineToRelative(0.75f); curveToRelative(0.41f,0f,0.75f,0.34f,0.75f,0.75f); reflectiveCurveToRelative(-0.34f,0.75f,-0.75f,0.75f); lineTo(19.0f,11.0f); verticalLineToRelative(1.25f); curveToRelative(0f,0.41f,-0.34f,0.75f,-0.75f,0.75f); reflectiveCurveToRelative(-0.75f,-0.34f,-0.75f,-0.75f); lineTo(17.5f,8.0f); curveToRelative(0f,-0.55f,0.45f,-1.0f,1f,-1.0f); horizontalLineToRelative(1.25f); curveToRelative(0.41f,0f,0.75f,0.34f,0.75f,0.75f); close(); moveTo(9.0f,9.5f); horizontalLineToRelative(1f); verticalLineToRelative(-1.0f); lineTo(9.0f,8.5f); verticalLineToRelative(1f); close(); moveTo(3.0f,6.0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); verticalLineToRelative(13.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(13.0f); curveToRelative(0.55f,0f,1f,-0.45f,1f,-1.0f); reflectiveCurveToRelative(-0.45f,-1.0f,-1.0f,-1.0f); lineTo(5.0f,20.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); lineTo(4.0f,7.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); close(); moveTo(14.0f,11.5f); horizontalLineToRelative(1f); verticalLineToRelative(-3.0f); horizontalLineToRelative(-1.0f); verticalLineToRelative(3.0f); close() }
    }.also { _pictureAsPdf = it }

private var _playCircle: ImageVector? = null
val Icons.Rounded.PlayCircle: ImageVector
    get() = _playCircle ?: buildIcon("PlayCircle") {
        p { moveTo(12.0f,2f); curveTo(6.48f,2f,2f,6.48f,2f,12.0f); reflectiveCurveToRelative(4.48f,10.0f,10.0f,10.0f); reflectiveCurveToRelative(10.0f,-4.48f,10.0f,-10.0f); reflectiveCurveTo(17.52f,2f,12.0f,2f); close(); moveTo(9.5f,14.67f); verticalLineTo(9.33f); curveToRelative(0f,-0.79f,0.88f,-1.27f,1.54f,-0.84f); lineToRelative(4.15f,2.67f); curveToRelative(0.61f,0.39f,0.61f,1.29f,0f,1.68f); lineToRelative(-4.15f,2.67f); curveTo(10.38f,15.94f,9.5f,15.46f,9.5f,14.67f); close() }
    }.also { _playCircle = it }

private var _print: ImageVector? = null
val Icons.Rounded.Print: ImageVector
    get() = _print ?: buildIcon("Print") {
        p { moveTo(19.0f,8.0f); lineTo(5.0f,8.0f); curveToRelative(-1.66f,0f,-3.0f,1.34f,-3.0f,3.0f); verticalLineToRelative(4.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(2f); verticalLineToRelative(2f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(8.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); verticalLineToRelative(-2.0f); horizontalLineToRelative(2f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); verticalLineToRelative(-4.0f); curveToRelative(0f,-1.66f,-1.34f,-3.0f,-3.0f,-3.0f); close(); moveTo(15.0f,19.0f); lineTo(9.0f,19.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); verticalLineToRelative(-4.0f); horizontalLineToRelative(8.0f); verticalLineToRelative(4.0f); curveToRelative(0f,0.55f,-0.45f,1f,-1.0f,1f); close(); moveTo(19.0f,12.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); reflectiveCurveToRelative(0.45f,-1.0f,1f,-1.0f); reflectiveCurveToRelative(1f,0.45f,1f,1f); reflectiveCurveToRelative(-0.45f,1f,-1.0f,1f); close(); moveTo(17.0f,3.0f); lineTo(7.0f,3.0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); verticalLineToRelative(2f); curveToRelative(0f,0.55f,0.45f,1f,1f,1f); horizontalLineToRelative(10.0f); curveToRelative(0.55f,0f,1f,-0.45f,1f,-1.0f); lineTo(18.0f,4.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); close() }
    }.also { _print = it }

private var _qrCodeScanner: ImageVector? = null
val Icons.Rounded.QrCodeScanner: ImageVector
    get() = _qrCodeScanner ?: buildIcon("QrCodeScanner") {
        p { moveTo(9.5f,6.5f); verticalLineToRelative(3.0f); horizontalLineToRelative(-3.0f); verticalLineToRelative(-3.0f); horizontalLineTo(9.5f); moveTo(11.0f,5.0f); horizontalLineTo(5.0f); verticalLineToRelative(6.0f); horizontalLineToRelative(6.0f); verticalLineTo(5.0f); lineTo(11.0f,5.0f); close(); moveTo(9.5f,14.5f); verticalLineToRelative(3.0f); horizontalLineToRelative(-3.0f); verticalLineToRelative(-3.0f); horizontalLineTo(9.5f); moveTo(11.0f,13.0f); horizontalLineTo(5.0f); verticalLineToRelative(6.0f); horizontalLineToRelative(6.0f); verticalLineTo(13.0f); lineTo(11.0f,13.0f); close(); moveTo(17.5f,6.5f); verticalLineToRelative(3.0f); horizontalLineToRelative(-3.0f); verticalLineToRelative(-3.0f); horizontalLineTo(17.5f); moveTo(19.0f,5.0f); horizontalLineToRelative(-6.0f); verticalLineToRelative(6.0f); horizontalLineToRelative(6.0f); verticalLineTo(5.0f); lineTo(19.0f,5.0f); close(); moveTo(13.0f,13.0f); horizontalLineToRelative(1.5f); verticalLineToRelative(1.5f); horizontalLineTo(13.0f); verticalLineTo(13.0f); close(); moveTo(14.5f,14.5f); horizontalLineTo(16.0f); verticalLineTo(16.0f); horizontalLineToRelative(-1.5f); verticalLineTo(14.5f); close(); moveTo(16.0f,13.0f); horizontalLineToRelative(1.5f); verticalLineToRelative(1.5f); horizontalLineTo(16.0f); verticalLineTo(13.0f); close(); moveTo(13.0f,16.0f); horizontalLineToRelative(1.5f); verticalLineToRelative(1.5f); horizontalLineTo(13.0f); verticalLineTo(16.0f); close(); moveTo(14.5f,17.5f); horizontalLineTo(16.0f); verticalLineTo(19.0f); horizontalLineToRelative(-1.5f); verticalLineTo(17.5f); close(); moveTo(16.0f,16.0f); horizontalLineToRelative(1.5f); verticalLineToRelative(1.5f); horizontalLineTo(16.0f); verticalLineTo(16.0f); close(); moveTo(17.5f,14.5f); horizontalLineTo(19.0f); verticalLineTo(16.0f); horizontalLineToRelative(-1.5f); verticalLineTo(14.5f); close(); moveTo(17.5f,17.5f); horizontalLineTo(19.0f); verticalLineTo(19.0f); horizontalLineToRelative(-1.5f); verticalLineTo(17.5f); close(); moveTo(21.0f,7.0f); lineTo(21.0f,7.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); verticalLineTo(4.0f); horizontalLineToRelative(-2.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); verticalLineToRelative(0f); curveToRelative(0f,-0.55f,0.45f,-1.0f,1f,-1.0f); horizontalLineToRelative(3.0f); curveToRelative(0.55f,0f,1f,0.45f,1f,1f); verticalLineToRelative(3.0f); curveTo(22.0f,6.55f,21.55f,7.0f,21.0f,7.0f); close(); moveTo(22.0f,21.0f); verticalLineToRelative(-3.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineToRelative(0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); verticalLineToRelative(2f); horizontalLineToRelative(-2.0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); verticalLineToRelative(0f); curveToRelative(0f,0.55f,0.45f,1f,1f,1f); horizontalLineToRelative(3.0f); curveTo(21.55f,22.0f,22.0f,21.55f,22.0f,21.0f); close(); moveTo(3.0f,22.0f); horizontalLineToRelative(3.0f); curveToRelative(0.55f,0f,1f,-0.45f,1f,-1.0f); verticalLineToRelative(0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineTo(4.0f); verticalLineToRelative(-2.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineToRelative(0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); verticalLineToRelative(3.0f); curveTo(2f,21.55f,2.45f,22.0f,3.0f,22.0f); close(); moveTo(2f,3.0f); verticalLineToRelative(3.0f); curveToRelative(0f,0.55f,0.45f,1f,1f,1f); horizontalLineToRelative(0f); curveToRelative(0.55f,0f,1f,-0.45f,1f,-1.0f); verticalLineTo(4.0f); horizontalLineToRelative(2f); curveToRelative(0.55f,0f,1f,-0.45f,1f,-1.0f); verticalLineToRelative(0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineTo(3.0f); curveTo(2.45f,2f,2f,2.45f,2f,3.0f); close() }
    }.also { _qrCodeScanner = it }

private var _receiptLong: ImageVector? = null
val Icons.Rounded.ReceiptLong: ImageVector
    get() = _receiptLong ?: buildIcon("ReceiptLong") {
        p { moveTo(14.0f,9.0f); horizontalLineToRelative(-4.0f); curveTo(9.45f,9.0f,9.0f,8.55f,9.0f,8.0f); verticalLineToRelative(0f); curveToRelative(0f,-0.55f,0.45f,-1.0f,1f,-1.0f); horizontalLineToRelative(4.0f); curveToRelative(0.55f,0f,1f,0.45f,1f,1f); verticalLineToRelative(0f); curveTo(15.0f,8.55f,14.55f,9.0f,14.0f,9.0f); close() }
        p { moveTo(14.0f,12.0f); horizontalLineToRelative(-4.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); verticalLineToRelative(0f); curveToRelative(0f,-0.55f,0.45f,-1.0f,1f,-1.0f); horizontalLineToRelative(4.0f); curveToRelative(0.55f,0f,1f,0.45f,1f,1f); verticalLineToRelative(0f); curveTo(15.0f,11.55f,14.55f,12.0f,14.0f,12.0f); close() }
        p { moveTo(19.5f,3.5f); lineTo(18.0f,2f); lineToRelative(-1.5f,1.5f); lineTo(15.0f,2f); lineToRelative(-1.5f,1.5f); lineTo(12.0f,2f); lineToRelative(-1.5f,1.5f); lineTo(9.0f,2f); lineTo(7.5f,3.5f); lineTo(6.0f,2f); verticalLineToRelative(14.0f); horizontalLineTo(4.0f); curveToRelative(-0.55f,0f,-1.0f,0.45f,-1.0f,1f); verticalLineToRelative(2f); curveToRelative(0f,1.66f,1.34f,3.0f,3.0f,3.0f); horizontalLineToRelative(12.0f); curveToRelative(1.66f,0f,3.0f,-1.34f,3.0f,-3.0f); verticalLineTo(2f); lineTo(19.5f,3.5f); close(); moveTo(15.0f,20.0f); horizontalLineTo(6.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); verticalLineToRelative(-1.0f); horizontalLineToRelative(3.0f); horizontalLineToRelative(4.0f); horizontalLineToRelative(3.0f); verticalLineTo(20.0f); close(); moveTo(19.0f,19.0f); curveToRelative(0f,0.55f,-0.45f,1f,-1.0f,1f); reflectiveCurveToRelative(-1.0f,-0.45f,-1.0f,-1.0f); verticalLineToRelative(-2.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); horizontalLineToRelative(-2.0f); horizontalLineToRelative(-2.0f); horizontalLineTo(8.0f); verticalLineTo(5.0f); horizontalLineToRelative(11.0f); verticalLineTo(19.0f); close() }
        p { moveTo(17.0f,8.0f); moveToRelative(-1.0f,0f); arcToRelative(1f,1f,0f,true,true,2f,0f); arcToRelative(1f,1f,0f,true,true,-2.0f,0f) }
        p { moveTo(17.0f,11.0f); moveToRelative(-1.0f,0f); arcToRelative(1f,1f,0f,true,true,2f,0f); arcToRelative(1f,1f,0f,true,true,-2.0f,0f) }
    }.also { _receiptLong = it }

private var _storefront: ImageVector? = null
val Icons.Rounded.Storefront: ImageVector
    get() = _storefront ?: buildIcon("Storefront") {
        p { moveTo(21.9f,7.89f); lineToRelative(-1.05f,-3.37f); curveToRelative(-0.22f,-0.9f,-1.0f,-1.52f,-1.91f,-1.52f); horizontalLineTo(5.05f); curveToRelative(-0.9f,0f,-1.69f,0.63f,-1.9f,1.52f); lineTo(2.1f,7.89f); curveTo(1.64f,9.86f,2.95f,11.0f,3.0f,11.06f); verticalLineTo(19.0f); curveToRelative(0f,1.1f,0.9f,2f,2f,2f); horizontalLineToRelative(14.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); verticalLineToRelative(-7.94f); curveTo(22.12f,9.94f,22.09f,8.65f,21.9f,7.89f); close(); moveTo(13.0f,5.0f); horizontalLineToRelative(1.96f); lineToRelative(0.54f,3.52f); curveTo(15.59f,9.23f,15.11f,10.0f,14.22f,10.0f); curveTo(13.55f,10.0f,13.0f,9.41f,13.0f,8.69f); verticalLineTo(5.0f); close(); moveTo(6.44f,8.86f); curveTo(6.36f,9.51f,5.84f,10.0f,5.23f,10.0f); curveTo(4.3f,10.0f,3.88f,9.03f,4.04f,8.36f); lineTo(5.05f,5.0f); horizontalLineToRelative(1.97f); lineTo(6.44f,8.86f); close(); moveTo(11.0f,8.69f); curveTo(11.0f,9.41f,10.45f,10.0f,9.71f,10.0f); curveToRelative(-0.75f,0f,-1.3f,-0.7f,-1.22f,-1.48f); lineTo(9.04f,5.0f); horizontalLineTo(11.0f); verticalLineTo(8.69f); close(); moveTo(18.77f,10.0f); curveToRelative(-0.61f,0f,-1.14f,-0.49f,-1.21f,-1.14f); lineTo(16.98f,5.0f); lineToRelative(1.93f,-0.01f); lineToRelative(1.05f,3.37f); curveTo(20.12f,9.03f,19.71f,10.0f,18.77f,10.0f); close() }
    }.also { _storefront = it }

private var _sync: ImageVector? = null
val Icons.Rounded.Sync: ImageVector
    get() = _sync ?: buildIcon("Sync") {
        p { moveTo(12.0f,4.0f); lineTo(12.0f,2.21f); curveToRelative(0f,-0.45f,-0.54f,-0.67f,-0.85f,-0.35f); lineToRelative(-2.8f,2.79f); curveToRelative(-0.2f,0.2f,-0.2f,0.51f,0f,0.71f); lineToRelative(2.79f,2.79f); curveToRelative(0.32f,0.31f,0.86f,0.09f,0.86f,-0.36f); lineTo(12.0f,6.0f); curveToRelative(3.31f,0f,6.0f,2.69f,6.0f,6.0f); curveToRelative(0f,0.79f,-0.15f,1.56f,-0.44f,2.25f); curveToRelative(-0.15f,0.36f,-0.04f,0.77f,0.23f,1.04f); curveToRelative(0.51f,0.51f,1.37f,0.33f,1.64f,-0.34f); curveToRelative(0.37f,-0.91f,0.57f,-1.91f,0.57f,-2.95f); curveToRelative(0f,-4.42f,-3.58f,-8.0f,-8.0f,-8.0f); close(); moveTo(12.0f,18.0f); curveToRelative(-3.31f,0f,-6.0f,-2.69f,-6.0f,-6.0f); curveToRelative(0f,-0.79f,0.15f,-1.56f,0.44f,-2.25f); curveToRelative(0.15f,-0.36f,0.04f,-0.77f,-0.23f,-1.04f); curveToRelative(-0.51f,-0.51f,-1.37f,-0.33f,-1.64f,0.34f); curveTo(4.2f,9.96f,4.0f,10.96f,4.0f,12.0f); curveToRelative(0f,4.42f,3.58f,8.0f,8.0f,8.0f); verticalLineToRelative(1.79f); curveToRelative(0f,0.45f,0.54f,0.67f,0.85f,0.35f); lineToRelative(2.79f,-2.79f); curveToRelative(0.2f,-0.2f,0.2f,-0.51f,0f,-0.71f); lineToRelative(-2.79f,-2.79f); curveToRelative(-0.31f,-0.31f,-0.85f,-0.09f,-0.85f,0.36f); lineTo(12.0f,18.0f); close() }
    }.also { _sync = it }

private var _uploadFile: ImageVector? = null
val Icons.Rounded.UploadFile: ImageVector
    get() = _uploadFile ?: buildIcon("UploadFile") {
        p { moveTo(19.41f,7.41f); lineToRelative(-4.83f,-4.83f); curveTo(14.21f,2.21f,13.7f,2f,13.17f,2f); horizontalLineTo(6.0f); curveTo(4.9f,2f,4.01f,2.9f,4.01f,4.0f); lineTo(4.0f,20.0f); curveToRelative(0f,1.1f,0.89f,2f,1.99f,2f); horizontalLineTo(18.0f); curveToRelative(1.1f,0f,2f,-0.9f,2f,-2.0f); verticalLineTo(8.83f); curveTo(20.0f,8.3f,19.79f,7.79f,19.41f,7.41f); close(); moveTo(14.8f,15.0f); horizontalLineTo(13.0f); verticalLineToRelative(3.0f); curveToRelative(0f,0.55f,-0.45f,1f,-1.0f,1f); reflectiveCurveToRelative(-1.0f,-0.45f,-1.0f,-1.0f); verticalLineToRelative(-3.0f); horizontalLineTo(9.21f); curveToRelative(-0.45f,0f,-0.67f,-0.54f,-0.35f,-0.85f); lineToRelative(2.8f,-2.79f); curveToRelative(0.2f,-0.19f,0.51f,-0.19f,0.71f,0f); lineToRelative(2.79f,2.79f); curveTo(15.46f,14.46f,15.24f,15.0f,14.8f,15.0f); close(); moveTo(14.0f,9.0f); curveToRelative(-0.55f,0f,-1.0f,-0.45f,-1.0f,-1.0f); verticalLineTo(3.5f); lineTo(18.5f,9.0f); horizontalLineTo(14.0f); close() }
    }.also { _uploadFile = it }

private var _warningAmber: ImageVector? = null
val Icons.Rounded.WarningAmber: ImageVector
    get() = _warningAmber ?: buildIcon("WarningAmber") {
        p { moveTo(12.0f,5.99f); lineTo(19.53f,19.0f); lineTo(4.47f,19.0f); lineTo(12.0f,5.99f); moveTo(2.74f,18.0f); curveToRelative(-0.77f,1.33f,0.19f,3.0f,1.73f,3.0f); horizontalLineToRelative(15.06f); curveToRelative(1.54f,0f,2.5f,-1.67f,1.73f,-3.0f); lineTo(13.73f,4.99f); curveToRelative(-0.77f,-1.33f,-2.69f,-1.33f,-3.46f,0f); lineTo(2.74f,18.0f); close(); moveTo(11.0f,11.0f); verticalLineToRelative(2f); curveToRelative(0f,0.55f,0.45f,1f,1f,1f); reflectiveCurveToRelative(1f,-0.45f,1f,-1.0f); verticalLineToRelative(-2.0f); curveToRelative(0f,-0.55f,-0.45f,-1.0f,-1.0f,-1.0f); reflectiveCurveToRelative(-1.0f,0.45f,-1.0f,1f); close(); moveTo(11.0f,16.0f); horizontalLineToRelative(2f); verticalLineToRelative(2f); horizontalLineToRelative(-2.0f); close() }
    }.also { _warningAmber = it }

private var _wifiOff: ImageVector? = null
val Icons.Rounded.WifiOff: ImageVector
    get() = _wifiOff ?: buildIcon("WifiOff") {
        p { moveTo(20.06f,10.14f); curveToRelative(0.56f,0.46f,1.38f,0.42f,1.89f,-0.09f); curveToRelative(0.59f,-0.59f,0.55f,-1.57f,-0.1f,-2.1f); curveToRelative(-3.59f,-2.94f,-8.2f,-4.03f,-12.55f,-3.26f); lineToRelative(2.59f,2.59f); curveToRelative(2.89f,-0.03f,5.8f,0.92f,8.17f,2.86f); close(); moveTo(17.79f,11.97f); curveToRelative(-0.78f,-0.57f,-1.63f,-1.0f,-2.52f,-1.3f); lineToRelative(2.95f,2.95f); curveToRelative(0.24f,-0.58f,0.1f,-1.27f,-0.43f,-1.65f); close(); moveTo(13.95f,16.23f); curveToRelative(-1.22f,-0.63f,-2.68f,-0.63f,-3.91f,0f); curveToRelative(-0.59f,0.31f,-0.7f,1.12f,-0.23f,1.59f); lineToRelative(1.47f,1.47f); curveToRelative(0.39f,0.39f,1.02f,0.39f,1.41f,0f); lineToRelative(1.47f,-1.47f); curveToRelative(0.49f,-0.47f,0.39f,-1.28f,-0.21f,-1.59f); close(); moveTo(19.68f,17.9f); lineTo(4.12f,2.34f); curveToRelative(-0.39f,-0.39f,-1.02f,-0.39f,-1.41f,0f); curveToRelative(-0.39f,0.39f,-0.39f,1.02f,0f,1.41f); lineTo(5.05f,6.1f); curveToRelative(-1.01f,0.5f,-1.99f,1.11f,-2.89f,1.85f); curveToRelative(-0.65f,0.53f,-0.69f,1.51f,-0.1f,2.1f); curveToRelative(0.51f,0.51f,1.32f,0.56f,1.87f,0.1f); curveToRelative(1f,-0.82f,2.1f,-1.46f,3.25f,-1.93f); lineToRelative(2.23f,2.23f); curveToRelative(-1.13f,0.3f,-2.21f,0.8f,-3.19f,1.51f); curveToRelative(-0.69f,0.5f,-0.73f,1.51f,-0.13f,2.11f); lineToRelative(0.01f,0.01f); curveToRelative(0.49f,0.49f,1.26f,0.54f,1.83f,0.13f); curveToRelative(1.19f,-0.84f,2.58f,-1.26f,3.97f,-1.29f); lineToRelative(6.37f,6.37f); curveToRelative(0.39f,0.39f,1.02f,0.39f,1.41f,0f); curveToRelative(0.39f,-0.37f,0.39f,-1.0f,0f,-1.39f); close() }
    }.also { _wifiOff = it }

private var _workspacePremium: ImageVector? = null
val Icons.Rounded.WorkspacePremium: ImageVector
    get() = _workspacePremium ?: buildIcon("WorkspacePremium") {
        p { moveTo(10.92f,12.75f); lineTo(12.0f,11.93f); lineToRelative(1.07f,0.81f); curveToRelative(0.39f,0.29f,0.92f,-0.08f,0.78f,-0.55f); lineToRelative(-0.42f,-1.36f); lineToRelative(1.2f,-0.95f); curveTo(15.0f,9.6f,14.79f,9.0f,14.31f,9.0f); horizontalLineToRelative(-1.4f); lineToRelative(-0.43f,-1.34f); curveToRelative(-0.15f,-0.46f,-0.8f,-0.46f,-0.95f,0f); lineTo(11.09f,9.0f); horizontalLineTo(9.68f); curveTo(9.21f,9.0f,9.0f,9.6f,9.37f,9.89f); lineToRelative(1.19f,0.95f); lineToRelative(-0.42f,1.36f); curveTo(10.0f,12.67f,10.53f,13.04f,10.92f,12.75f); close(); moveTo(6.0f,21.61f); curveToRelative(0f,0.68f,0.67f,1.16f,1.32f,0.95f); lineTo(12.0f,21.0f); lineToRelative(4.68f,1.56f); curveTo(17.33f,22.78f,18.0f,22.3f,18.0f,21.61f); verticalLineToRelative(-6.33f); curveToRelative(1.24f,-1.41f,2f,-3.25f,2f,-5.28f); curveToRelative(0f,-4.42f,-3.58f,-8.0f,-8.0f,-8.0f); reflectiveCurveToRelative(-8.0f,3.58f,-8.0f,8.0f); curveToRelative(0f,2.03f,0.76f,3.87f,2f,5.28f); verticalLineTo(21.61f); close(); moveTo(12.0f,4.0f); curveToRelative(3.31f,0f,6.0f,2.69f,6.0f,6.0f); reflectiveCurveToRelative(-2.69f,6.0f,-6.0f,6.0f); reflectiveCurveToRelative(-6.0f,-2.69f,-6.0f,-6.0f); reflectiveCurveTo(8.69f,4.0f,12.0f,4.0f); close() }
    }.also { _workspacePremium = it }

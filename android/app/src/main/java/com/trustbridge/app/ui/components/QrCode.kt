package com.trustbridge.app.ui.components

import android.content.Context
import android.graphics.Bitmap
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.FilterQuality
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.unit.dp
import com.google.mlkit.vision.barcode.common.Barcode
import com.google.mlkit.vision.codescanner.GmsBarcodeScannerOptions
import com.google.mlkit.vision.codescanner.GmsBarcodeScanning
import com.google.zxing.BarcodeFormat
import com.google.zxing.EncodeHintType
import com.google.zxing.qrcode.QRCodeWriter

/**
 * Draws [text] as a QR code (black squares on white). zxing gives a grid of true/false,
 * we turn it into a small bitmap, and Compose scales it up without blurring (FilterQuality.None).
 */
@Composable
fun QrCode(text: String, sizeDp: Int = 220) {
    val bitmap = remember(text) {
        val matrix = QRCodeWriter().encode(text, BarcodeFormat.QR_CODE, 0, 0, mapOf(EncodeHintType.MARGIN to 1))
        val pixels = IntArray(matrix.width * matrix.height) { i ->
            if (matrix.get(i % matrix.width, i / matrix.width)) android.graphics.Color.BLACK else android.graphics.Color.WHITE
        }
        Bitmap.createBitmap(pixels, matrix.width, matrix.height, Bitmap.Config.ARGB_8888).asImageBitmap()
    }
    Image(
        bitmap, contentDescription = "QR code to join this deal",
        filterQuality = FilterQuality.None,
        // White frame so phones can scan it in dark mode too
        modifier = Modifier.background(Color.White, RoundedCornerShape(12.dp)).padding(8.dp).size(sizeDp.dp),
    )
}

/**
 * Opens Google's QR scanner (part of Google Play services: no camera permission needed in our app,
 * the scanner screen is Google's). Calls [onResult] with the text inside the QR, or [onError].
 */
fun scanQrCode(context: Context, onResult: (String) -> Unit, onError: (String) -> Unit) {
    val options = GmsBarcodeScannerOptions.Builder().setBarcodeFormats(Barcode.FORMAT_QR_CODE).build()
    GmsBarcodeScanning.getClient(context, options).startScan()
        .addOnSuccessListener { barcode -> barcode.rawValue?.let(onResult) ?: onError("This QR code is empty.") }
        .addOnCanceledListener { } // user pressed back: nothing to do
        .addOnFailureListener { onError("Could not open the QR scanner. Please type the code instead.") }
}

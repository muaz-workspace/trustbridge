package com.trustbridge.app.ui.verify

import android.content.Context
import android.graphics.BitmapFactory
import android.graphics.Color
import com.google.mlkit.vision.common.InputImage
import com.google.mlkit.vision.text.TextRecognition
import com.google.mlkit.vision.text.latin.TextRecognizerOptions
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withContext
import java.io.File
import kotlin.coroutines.resume

/**
 * Reads the IC front photo ON THE PHONE with ML Kit text recognition (the model is inside the app:
 * no internet, nothing sent to Google or anyone else), then [IcNumberReader] finds the MyKad number.
 * If there is none, [PhotoQuality] says why (dark, glare, blurry), so the user can retake a better photo.
 */
object IcTextReader {

    suspend fun check(context: Context, photo: File, typedIcNumber: String): IcPhotoResult {
        val read = recognise(context, photo)?.let(IcNumberReader::findIcNumber)
        val problem = if (read == null) qualityProblem(photo) else IcPhotoProblem.NOT_FOUND // only used when nothing was read
        return IcNumberReader.compare(read, typedIcNumber) { problem }
    }

    /** All the text ML Kit finds in the photo, or null if it failed. */
    private suspend fun recognise(context: Context, photo: File): String? = suspendCancellableCoroutine { cont ->
        val recognizer = TextRecognition.getClient(TextRecognizerOptions.DEFAULT_OPTIONS)
        val image = runCatching { InputImage.fromFilePath(context, android.net.Uri.fromFile(photo)) }.getOrNull()
        if (image == null) { cont.resume(null); return@suspendCancellableCoroutine }
        recognizer.process(image)
            .addOnSuccessListener { cont.resume(it.text) }
            .addOnFailureListener { cont.resume(null) }
            .addOnCompleteListener { recognizer.close() }
    }

    /** A ~400 px wide grayscale copy of the photo for the quality checks. */
    private suspend fun qualityProblem(photo: File): IcPhotoProblem = withContext(Dispatchers.Default) {
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        BitmapFactory.decodeFile(photo.path, bounds)
        var sample = 1
        while (bounds.outWidth / (sample * 2) >= 400) sample *= 2
        val bitmap = BitmapFactory.decodeFile(photo.path, BitmapFactory.Options().apply { inSampleSize = sample })
            ?: return@withContext IcPhotoProblem.NOT_FOUND
        val w = bitmap.width
        val h = bitmap.height
        val pixels = IntArray(w * h).also { bitmap.getPixels(it, 0, w, 0, 0, w, h) }
        bitmap.recycle()
        val gray = IntArray(pixels.size) { i ->
            val p = pixels[i]
            (0.299 * Color.red(p) + 0.587 * Color.green(p) + 0.114 * Color.blue(p)).toInt()
        }
        PhotoQuality.problem(gray, w, h)
    }
}

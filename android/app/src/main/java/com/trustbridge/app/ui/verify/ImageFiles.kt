package com.trustbridge.app.ui.verify

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.ImageDecoder
import android.net.Uri
import android.os.Build
import androidx.core.content.FileProvider
import java.io.File
import kotlin.math.max

/** Files for the verification request live in the app's private cache: cache/verification/ */
object ImageFiles {

    internal fun folder(context: Context) = File(context.cacheDir, "verification").apply { mkdirs() }

    fun newFile(context: Context, name: String): File = File(folder(context), name).apply { delete() }

    /** A content:// link the camera app may write the photo into (see res/xml/file_paths.xml). */
    fun uriFor(context: Context, file: File): Uri =
        FileProvider.getUriForFile(context, "${context.packageName}.files", file)

    /**
     * Phone photos can be 4-8 MB; the server accepts max 5 MB per IC image.
     * Shrink to at most 1600 px on the long side, JPEG quality 85 (about 200-500 KB, still sharp
     * enough to read an IC). ImageDecoder also turns the photo upright (EXIF rotation).
     */
    fun shrinkPhoto(context: Context, file: File, maxSide: Int = 1600) {
        val bitmap: Bitmap = if (Build.VERSION.SDK_INT >= 28) {
            ImageDecoder.decodeBitmap(ImageDecoder.createSource(file)) { decoder, info, _ ->
                val scale = maxSide.toFloat() / max(info.size.width, info.size.height)
                if (scale < 1f) decoder.setTargetSize((info.size.width * scale).toInt(), (info.size.height * scale).toInt())
                decoder.allocator = ImageDecoder.ALLOCATOR_SOFTWARE
            }
        } else {
            val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
            BitmapFactory.decodeFile(file.path, bounds)
            var sample = 1
            while (max(bounds.outWidth, bounds.outHeight) / (sample * 2) >= maxSide) sample *= 2
            BitmapFactory.decodeFile(file.path, BitmapFactory.Options().apply { inSampleSize = sample })
        }
        file.outputStream().use { bitmap.compress(Bitmap.CompressFormat.JPEG, 85, it) }
        bitmap.recycle()
    }

    /** Copy a picked photo (content:// from the photo picker) into our cache, then shrink it. */
    fun importPhoto(context: Context, uri: Uri, name: String): File {
        val file = newFile(context, name)
        context.contentResolver.openInputStream(uri)!!.use { input -> file.outputStream().use { input.copyTo(it) } }
        shrinkPhoto(context, file)
        return file
    }

    /** Small preview for the form (decoded at low resolution to save memory). */
    fun thumbnail(file: File): Bitmap? {
        if (!file.exists() || file.length() == 0L) return null
        return BitmapFactory.decodeFile(file.path, BitmapFactory.Options().apply { inSampleSize = 4 })
    }
}

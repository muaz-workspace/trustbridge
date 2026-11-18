package com.trustbridge.app.ui.components

import android.content.ActivityNotFoundException
import android.content.ContentValues
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Environment
import android.provider.MediaStore
import android.widget.Toast
import androidx.core.content.FileProvider
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.OkHttpClient
import okhttp3.Request
import java.io.File

/**
 * Downloads a PDF (the deal receipt) with the APP's own connection, saves it to Downloads and opens it.
 *
 * Why not Android's DownloadManager? It is a separate system app: on Android 17 it may not reach the
 * local development server (no "local network" permission). Doing it ourselves works for both the
 * local server and the public demo address. The URL is a signed link, so no login token is needed.
 *
 * @return null on success, or an error message
 */
suspend fun downloadAndOpenPdf(context: Context, url: String, fileName: String): String? = withContext(Dispatchers.IO) {
    val bytes = runCatching {
        OkHttpClient().newCall(Request.Builder().url(url).build()).execute().use { response ->
            if (!response.isSuccessful) return@withContext "Could not download the receipt (HTTP ${response.code})."
            response.body.bytes()
        }
    }.getOrElse { return@withContext "Could not download the receipt. Check your connection." }

    // Android 10+: put it in the public Downloads folder (no permission needed). Older: app cache.
    val uri: Uri = if (Build.VERSION.SDK_INT >= 29) {
        val values = ContentValues().apply {
            put(MediaStore.Downloads.DISPLAY_NAME, fileName)
            put(MediaStore.Downloads.MIME_TYPE, "application/pdf")
            put(MediaStore.Downloads.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS)
        }
        val resolver = context.contentResolver
        val saved = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values)
            ?: return@withContext "Could not save the receipt."
        resolver.openOutputStream(saved)!!.use { it.write(bytes) }
        saved
    } else {
        val file = File(context.cacheDir, "receipts").apply { mkdirs() }.resolve(fileName)
        file.writeBytes(bytes)
        FileProvider.getUriForFile(context, "${context.packageName}.files", file)
    }

    withContext(Dispatchers.Main) {
        Toast.makeText(context, "Saved $fileName to Downloads", Toast.LENGTH_SHORT).show()
        val open = Intent(Intent.ACTION_VIEW).setDataAndType(uri, "application/pdf")
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
        try {
            context.startActivity(open)
        } catch (e: ActivityNotFoundException) {
            Toast.makeText(context, "No PDF viewer installed. The receipt is in Downloads.", Toast.LENGTH_LONG).show()
        }
    }
    null
}

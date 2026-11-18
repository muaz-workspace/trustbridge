package com.trustbridge.app.ui.components

import android.Manifest
import android.content.pm.PackageManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.PhotoCamera
import androidx.compose.material.icons.filled.PhotoLibrary
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import com.trustbridge.app.ui.verify.ImageFiles
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

/**
 * "Camera" + "Gallery" buttons and thumbnails with a remove (X) button.
 * Used for the shipping proof (A11) and dispute evidence (A13). Every photo is shrunk before
 * upload (server limit 5 MB per image). The screen's ViewModel keeps the list of files.
 */
@Composable
fun PhotoAttachments(
    files: List<File>,
    max: Int,
    onAdd: (List<File>) -> Unit,
    onRemove: (File) -> Unit,
    prefix: String,
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var permissionDenied by remember { mutableStateOf(false) }
    val room = max - files.size

    // Camera: the camera app saves into a file we prepared.
    var pending by remember { mutableStateOf<File?>(null) }
    val takePicture = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { saved ->
        val file = pending ?: return@rememberLauncherForActivityResult
        pending = null
        if (!saved) return@rememberLauncherForActivityResult
        busy = true
        scope.launch {
            withContext(Dispatchers.IO) { ImageFiles.shrinkPhoto(context, file) }
            onAdd(listOf(file)); busy = false
        }
    }
    fun openCamera() {
        val file = ImageFiles.newFile(context, "${prefix}_${System.currentTimeMillis()}.jpg")
        pending = file
        takePicture.launch(ImageFiles.uriFor(context, file))
    }
    val requestCamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        permissionDenied = !granted
        if (granted) openCamera()
    }

    // Gallery: Android's photo picker (no storage permission needed). Needs at least 2 for "multiple".
    val pickMany = rememberLauncherForActivityResult(ActivityResultContracts.PickMultipleVisualMedia(maxOf(2, max))) { uris ->
        if (uris.isEmpty()) return@rememberLauncherForActivityResult
        busy = true
        scope.launch {
            val added = withContext(Dispatchers.IO) {
                uris.take(room).mapIndexed { i, uri -> ImageFiles.importPhoto(context, uri, "${prefix}_${System.currentTimeMillis()}_$i.jpg") }
            }
            onAdd(added); busy = false
        }
    }
    val pickOne = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri ->
        if (uri == null) return@rememberLauncherForActivityResult
        busy = true
        scope.launch {
            val added = withContext(Dispatchers.IO) { ImageFiles.importPhoto(context, uri, "${prefix}_${System.currentTimeMillis()}.jpg") }
            onAdd(listOf(added)); busy = false
        }
    }

    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        if (files.isNotEmpty()) {
            LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                items(files, key = { it.path }) { file ->
                    Box(Modifier.size(96.dp)) {
                        ImageFiles.thumbnail(file)?.let {
                            Image(it.asImageBitmap(), null, contentScale = ContentScale.Crop, modifier = Modifier.size(96.dp).clip(RoundedCornerShape(12.dp)))
                        }
                        IconButton(onClick = { onRemove(file) }, modifier = Modifier.align(Alignment.TopEnd).size(30.dp)) {
                            Icon(Icons.Filled.Close, "Remove photo", tint = Color.White)
                        }
                    }
                }
            }
        }
        if (room > 0) {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedButton(enabled = !busy, shape = RoundedCornerShape(8.dp), onClick = {
                    if (ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) openCamera()
                    else requestCamera.launch(Manifest.permission.CAMERA)
                }) {
                    Icon(Icons.Filled.PhotoCamera, null); Spacer(Modifier.width(6.dp)); Text("Camera")
                }
                OutlinedButton(enabled = !busy, shape = RoundedCornerShape(8.dp), onClick = {
                    val request = PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)
                    if (room > 1) pickMany.launch(request) else pickOne.launch(request)
                }) {
                    Icon(Icons.Filled.PhotoLibrary, null); Spacer(Modifier.width(6.dp)); Text("Gallery")
                }
            }
        }
        Text(
            if (busy) "Adding photo…" else "${files.size} of $max photo${if (max > 1) "s" else ""}",
            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
        if (permissionDenied) ErrorText("Camera permission is needed to take a photo. You can still choose one from the gallery.")
    }
}

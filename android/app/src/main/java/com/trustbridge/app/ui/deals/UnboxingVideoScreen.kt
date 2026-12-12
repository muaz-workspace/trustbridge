package com.trustbridge.app.ui.deals

import android.Manifest
import android.content.pm.ActivityInfo
import android.content.pm.PackageManager
import android.os.SystemClock
import androidx.activity.compose.BackHandler
import androidx.activity.compose.LocalActivity
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.CameraSelector
import androidx.camera.core.Preview
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.video.FallbackStrategy
import androidx.camera.video.FileOutputOptions
import androidx.camera.video.Quality
import androidx.camera.video.QualitySelector
import androidx.camera.video.Recorder
import androidx.camera.video.Recording
import androidx.camera.video.VideoCapture
import androidx.camera.video.VideoRecordEvent
import androidx.camera.view.PreviewView
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.ui.theme.Danger
import com.trustbridge.app.ui.verify.ImageFiles
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.io.File

/** Longest unboxing video. The server accepts up to 60 MB; at 1 Mbit/s, 5 minutes is about 40 MB. */
const val UNBOXING_MAX_SECONDS = 5 * 60
private const val UNBOXING_BITRATE = 1_000_000                // 1 Mbit/s at 480p: clear enough to read a serial number
private const val UNBOXING_FILE_LIMIT = 55L * 1024 * 1024     // safety net under the server's 60 MB

/** Uploads the recorded video. The server then allows Confirm / Report a problem. */
class UnboxingVideoViewModel(private val deals: DealRepository, private val dealId: Long) : ViewModel() {
    var uploading by mutableStateOf(false)
    var error by mutableStateOf<String?>(null)

    fun upload(video: File, onDone: () -> Unit) {
        uploading = true; error = null
        viewModelScope.launch {
            when (val r = deals.uploadUnboxingVideo(dealId, video)) {
                is ApiResult.Success -> { video.delete(); onDone() }
                // An earlier try timed out on the phone but the server saved it: the video is there, carry on.
                is ApiResult.Error if r.errorCode == "UNBOXING_ALREADY_UPLOADED" -> { video.delete(); onDone() }
                is ApiResult.Error -> error = r.message
            }
            uploading = false
        }
    }
}

private enum class UnboxPhase { READY, RECORDING, RECORDED }

/**
 * Buyer records the parcel being opened (compulsory before Confirm / Report a problem).
 * Recorded live with the BACK camera, only in the app (no gallery), so it cannot be an old or edited clip.
 * No sound (same as the face video, so no microphone permission is needed).
 */
@Composable
fun UnboxingVideoScreen(vm: UnboxingVideoViewModel, onDone: () -> Unit, onBack: () -> Unit) {
    val context = LocalContext.current
    // Keep the screen in its current orientation while it is shown. Turning the phone would rebuild the
    // screen and lose the recording, and by then the parcel is already open (it cannot be filmed again).
    val activity = LocalActivity.current
    DisposableEffect(activity) {
        val before = activity?.requestedOrientation
        activity?.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_LOCKED
        onDispose { before?.let { activity?.requestedOrientation = it } }
    }
    var hasCamera by remember {
        mutableStateOf(ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED)
    }
    var denied by remember { mutableStateOf(false) }
    val askCamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        hasCamera = granted; denied = !granted
    }
    LaunchedEffect(Unit) { if (!hasCamera) askCamera.launch(Manifest.permission.CAMERA) }

    if (!hasCamera) {
        Box(Modifier.fillMaxSize().background(Color.Black).padding(24.dp), contentAlignment = Alignment.Center) {
            Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Text(
                    if (denied) "TrustBridge needs the camera to record the unboxing video. Allow it in Settings, or try again."
                    else "Asking for camera permission…",
                    color = Color.White, textAlign = TextAlign.Center,
                )
                if (denied) Button(shape = MaterialTheme.shapes.small, onClick = { askCamera.launch(Manifest.permission.CAMERA) }) { Text("Try again") }
                TextButton(shape = MaterialTheme.shapes.small, onClick = onBack) { Text("Back", color = Color.White) }
            }
        }
        return
    }

    UnboxingRecorder(vm, onDone, onBack)
}

@Composable
private fun UnboxingRecorder(vm: UnboxingVideoViewModel, onDone: () -> Unit, onBack: () -> Unit) {
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val view = LocalView.current

    var phase by remember { mutableStateOf(UnboxPhase.READY) }
    var startedAt by remember { mutableLongStateOf(0L) }
    var elapsedMs by remember { mutableLongStateOf(0L) }
    var videoFile by remember { mutableStateOf<File?>(null) }
    var recording by remember { mutableStateOf<Recording?>(null) }
    var cameraError by remember { mutableStateOf<String?>(null) }

    val previewView = remember { PreviewView(context).apply { scaleType = PreviewView.ScaleType.FILL_CENTER } }
    // Recorder (not the simple CameraController) because only the Recorder lets us set the bitrate.
    val videoCapture = remember {
        VideoCapture.withOutput(
            Recorder.Builder()
                .setQualitySelector(QualitySelector.from(Quality.SD, FallbackStrategy.lowerQualityOrHigherThan(Quality.SD)))
                .setTargetVideoEncodingBitRate(UNBOXING_BITRATE)
                .build()
        )
    }

    DisposableEffect(Unit) {
        // Leftover videos from an earlier visit that was never uploaded (up to 55 MB each)
        ImageFiles.folder(context).listFiles { f -> f.name.startsWith("unboxing_") && f != videoFile }?.forEach { it.delete() }
        val future = ProcessCameraProvider.getInstance(context)
        future.addListener({
            try {
                val provider = future.get()
                val preview = Preview.Builder().build().also { it.surfaceProvider = previewView.surfaceProvider }
                // Back camera to film the parcel; front camera only if the phone has no back camera.
                val selector = if (provider.hasCamera(CameraSelector.DEFAULT_BACK_CAMERA)) CameraSelector.DEFAULT_BACK_CAMERA
                else CameraSelector.DEFAULT_FRONT_CAMERA
                provider.unbindAll()
                provider.bindToLifecycle(lifecycleOwner, selector, preview, videoCapture)
            } catch (e: Exception) {
                cameraError = "Could not open the camera: ${e.message}"
            }
        }, ContextCompat.getMainExecutor(context))
        onDispose {
            recording?.stop()
            view.keepScreenOn = false
            runCatching { future.get().unbindAll() }
            // Leaving without uploading: do not keep a big video in the phone's storage.
            // (After a successful upload the ViewModel has already deleted it.)
            if (!vm.uploading) videoFile?.delete()
        }
    }

    fun start() {
        val file = ImageFiles.newFile(context, "unboxing_${System.currentTimeMillis()}.mp4")
        cameraError = null
        recording = videoCapture.output
            .prepareRecording(
                context,
                FileOutputOptions.Builder(file)
                    .setDurationLimitMillis(UNBOXING_MAX_SECONDS * 1000L)
                    .setFileSizeLimit(UNBOXING_FILE_LIMIT)
                    .build(),
            )
            .start(ContextCompat.getMainExecutor(context)) { event ->
                when (event) {
                    is VideoRecordEvent.Start -> {
                        startedAt = SystemClock.elapsedRealtime(); elapsedMs = 0
                        view.keepScreenOn = true // the screen must not turn off while the buyer opens the box
                        phase = UnboxPhase.RECORDING
                    }
                    is VideoRecordEvent.Finalize -> {
                        recording = null
                        view.keepScreenOn = false
                        val limitReached = event.error == VideoRecordEvent.Finalize.ERROR_DURATION_LIMIT_REACHED ||
                            event.error == VideoRecordEvent.Finalize.ERROR_FILE_SIZE_LIMIT_REACHED
                        // The app went to the background (call, Home button) and the camera closed: the part
                        // recorded so far is still a playable video. Keep it, because the parcel is already open.
                        val stoppedEarly = event.error == VideoRecordEvent.Finalize.ERROR_SOURCE_INACTIVE && file.length() > 0
                        if (stoppedEarly) cameraError = "Recording stopped when the app left the screen. You can upload what was recorded."
                        if (event.hasError() && !limitReached && !stoppedEarly) {
                            file.delete()
                            cameraError = "Recording failed (error ${event.error}). Please try again."
                            phase = UnboxPhase.READY
                        } else {
                            videoFile = file
                            phase = UnboxPhase.RECORDED
                        }
                    }
                }
            }
    }

    // Back while recording or before uploading would throw the video away: ask first.
    var confirmLeave by remember { mutableStateOf(false) }
    BackHandler(enabled = phase != UnboxPhase.READY && !vm.uploading) { confirmLeave = true }
    if (confirmLeave) {
        AlertDialog(
            onDismissRequest = { confirmLeave = false },
            title = { Text("Discard the video?") },
            text = { Text("If you leave now, the unboxing video is deleted. You need it to confirm or report a problem.") },
            confirmButton = { TextButton(onClick = { confirmLeave = false; recording?.stop(); onBack() }) { Text("Discard and leave") } },
            dismissButton = { TextButton(onClick = { confirmLeave = false }) { Text("Stay") } },
        )
    }

    // Timer on screen while recording (the Recorder itself stops at the 5-minute limit).
    LaunchedEffect(phase) {
        while (phase == UnboxPhase.RECORDING) {
            elapsedMs = SystemClock.elapsedRealtime() - startedAt
            delay(250)
        }
    }

    Box(Modifier.fillMaxSize().background(Color.Black)) {
        AndroidView(factory = { previewView }, modifier = Modifier.fillMaxSize())

        if (phase == UnboxPhase.RECORDING) {
            Column(
                Modifier.fillMaxWidth().align(Alignment.TopCenter).padding(top = 48.dp, start = 16.dp, end = 16.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Text(
                    "● REC  ${clock(elapsedMs)} / ${clock(UNBOXING_MAX_SECONDS * 1000L)}",
                    color = Color.White,
                    modifier = Modifier.background(Danger, RoundedCornerShape(6.dp)).padding(horizontal = 14.dp, vertical = 6.dp),
                )
                LinearProgressIndicator(
                    progress = { (elapsedMs / (UNBOXING_MAX_SECONDS * 1000f)).coerceIn(0f, 1f) },
                    modifier = Modifier.fillMaxWidth().padding(top = 12.dp),
                )
            }
        }

        Column(
            Modifier.fillMaxWidth().align(Alignment.BottomCenter).background(Color.Black.copy(alpha = 0.75f)).padding(24.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            (cameraError ?: vm.error)?.let { Text(it, color = Color(0xFFFFB4AB), textAlign = TextAlign.Center) }

            when (phase) {
                UnboxPhase.READY -> {
                    Text("Unboxing video", color = Color.White, style = MaterialTheme.typography.titleLarge)
                    Text(
                        "Record BEFORE you open the parcel, in one go (up to ${UNBOXING_MAX_SECONDS / 60} minutes):",
                        color = Color.White, textAlign = TextAlign.Center,
                    )
                    Text("1. Show the sealed parcel and the shipping label.", color = Color.White)
                    Text("2. Open it on camera.", color = Color.White)
                    Text("3. Show the item from all sides and its serial no. / IMEI.", color = Color.White)
                    Text(
                        "Do not leave the app or take a call while recording.",
                        color = Color.White, style = MaterialTheme.typography.bodySmall, textAlign = TextAlign.Center,
                    )
                    Text(
                        "You need this video to confirm or to report a problem. If there is a dispute, the admin watches it.",
                        color = Color.White.copy(alpha = 0.8f), style = MaterialTheme.typography.bodySmall, textAlign = TextAlign.Center,
                    )
                    Button(shape = MaterialTheme.shapes.small, onClick = ::start, modifier = Modifier.fillMaxWidth()) { Text("Start recording") }
                    TextButton(shape = MaterialTheme.shapes.small, onClick = onBack) { Text("Cancel", color = Color.White) }
                }

                UnboxPhase.RECORDING -> {
                    Text("Keep the parcel and the item in view.", color = Color.White, textAlign = TextAlign.Center)
                    Button(shape = MaterialTheme.shapes.small, onClick = { recording?.stop() }, modifier = Modifier.fillMaxWidth()) {
                        Text("Stop recording")
                    }
                }

                UnboxPhase.RECORDED -> {
                    Text("Video recorded (${clock(elapsedMs)})", color = Color.White, style = MaterialTheme.typography.titleLarge)
                    if (vm.uploading) {
                        LinearProgressIndicator(Modifier.fillMaxWidth())
                        Text("Uploading… this can take a minute on mobile data.", color = Color.White, textAlign = TextAlign.Center)
                    } else {
                        Button(
                            shape = MaterialTheme.shapes.small,
                            onClick = { videoFile?.let { vm.upload(it, onDone) } },
                            modifier = Modifier.fillMaxWidth(),
                        ) { Text("Upload video") }
                        OutlinedButton(
                            shape = MaterialTheme.shapes.small,
                            onClick = { videoFile?.delete(); videoFile = null; vm.error = null; phase = UnboxPhase.READY },
                            modifier = Modifier.fillMaxWidth(),
                        ) { Text("Record again", color = Color.White) }
                    }
                }
            }
        }
    }
}

/** 83_000 ms -> "1:23" */
internal fun clock(ms: Long): String {
    val s = (ms / 1000).coerceAtLeast(0)
    return "%d:%02d".format(s / 60, s % 60)
}

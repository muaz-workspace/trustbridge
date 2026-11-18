package com.trustbridge.app.ui.verify

import android.annotation.SuppressLint
import android.os.SystemClock
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageAnalysis
import androidx.camera.video.FallbackStrategy
import androidx.camera.video.FileOutputOptions
import androidx.camera.video.Quality
import androidx.camera.video.QualitySelector
import androidx.camera.video.Recording
import androidx.camera.video.VideoRecordEvent
import androidx.camera.view.CameraController
import androidx.camera.view.LifecycleCameraController
import androidx.camera.view.PreviewView
import androidx.camera.view.video.AudioConfig
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.shape.CircleShape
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
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.lifecycle.compose.LocalLifecycleOwner
import com.google.mlkit.vision.common.InputImage
import com.google.mlkit.vision.face.FaceDetection
import com.google.mlkit.vision.face.FaceDetectorOptions
import com.trustbridge.app.BuildConfig
import com.trustbridge.app.ui.theme.Danger
import com.trustbridge.app.ui.theme.Success
import kotlinx.coroutines.delay
import java.io.File
import java.util.Collections

/** How long the face video is. Each challenge gets an equal part (15 s / 3 = 5 s). */
const val FACE_VIDEO_SECONDS = 15

private enum class Phase { READY, COUNTDOWN, RECORDING, CHECKING, RESULT }

/**
 * Full-screen front-camera recorder for the verification face video.
 *
 * While recording, every camera frame also goes to ML Kit face detection (on the phone, nothing is
 * sent anywhere). The results are checked by [LivenessChecker] when the 15 s are over.
 * The video is recorded WITHOUT sound and only from the camera (no gallery upload).
 */
@Composable
fun FaceVideoRecorder(
    onVideoReady: (file: File, challenges: List<Challenge>) -> Unit,
    onCancel: () -> Unit,
) {
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current

    var challenges by remember { mutableStateOf(LivenessChecker.randomChallenges()) }
    var phase by remember { mutableStateOf(Phase.READY) }
    var countdown by remember { mutableIntStateOf(3) }
    var elapsedMs by remember { mutableStateOf(0L) }
    var faceCountNow by remember { mutableIntStateOf(0) }
    var result by remember { mutableStateOf<LivenessResult?>(null) }
    var videoFile by remember { mutableStateOf<File?>(null) }
    var cameraError by remember { mutableStateOf<String?>(null) }

    // Frames seen by ML Kit during the recording (written from the camera thread).
    val frames = remember { Collections.synchronizedList(mutableListOf<FaceFrame>()) }
    var recordingStartedAt by remember { mutableStateOf(0L) }
    var recording by remember { mutableStateOf<Recording?>(null) }

    val detector = remember {
        FaceDetection.getClient(
            FaceDetectorOptions.Builder()
                .setPerformanceMode(FaceDetectorOptions.PERFORMANCE_MODE_FAST)
                .setClassificationMode(FaceDetectorOptions.CLASSIFICATION_MODE_ALL) // eyes open, smiling
                .build()
        )
    }

    val controller = remember {
        LifecycleCameraController(context).apply {
            cameraSelector = CameraSelector.DEFAULT_FRONT_CAMERA
            setEnabledUseCases(CameraController.VIDEO_CAPTURE or CameraController.IMAGE_ANALYSIS)
            // 480p keeps a 15 s video at a few MB (server limit: 20 MB).
            videoCaptureQualitySelector = QualitySelector.from(Quality.SD, FallbackStrategy.lowerQualityOrHigherThan(Quality.SD))
            imageAnalysisBackpressureStrategy = ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST
        }
    }

    DisposableEffect(Unit) {
        controller.setImageAnalysisAnalyzer(ContextCompat.getMainExecutor(context)) @SuppressLint("UnsafeOptInUsageError") { proxy ->
            val media = proxy.image
            if (media == null) {
                proxy.close()
                return@setImageAnalysisAnalyzer
            }
            val input = InputImage.fromMediaImage(media, proxy.imageInfo.rotationDegrees)
            detector.process(input)
                .addOnSuccessListener { faces ->
                    faceCountNow = faces.size
                    if (recordingStartedAt > 0) {
                        val face = faces.singleOrNull()
                        frames += FaceFrame(
                            timeMs = SystemClock.elapsedRealtime() - recordingStartedAt,
                            faceCount = faces.size,
                            headYaw = face?.headEulerAngleY ?: 0f,
                            headPitch = face?.headEulerAngleX ?: 0f,
                            leftEyeOpen = face?.leftEyeOpenProbability,
                            rightEyeOpen = face?.rightEyeOpenProbability,
                            smiling = face?.smilingProbability,
                        )
                    }
                }
                .addOnCompleteListener { proxy.close() }
        }
        try {
            controller.bindToLifecycle(lifecycleOwner)
        } catch (e: Exception) {
            cameraError = "Could not open the front camera: ${e.message}"
        }
        onDispose {
            recording?.stop()
            controller.unbind()
            detector.close()
        }
    }

    fun startRecording() {
        val file = ImageFiles.newFile(context, "face_${System.currentTimeMillis()}.mp4")
        frames.clear()
        recording = controller.startRecording(
            FileOutputOptions.Builder(file).build(),
            AudioConfig.AUDIO_DISABLED,
            ContextCompat.getMainExecutor(context),
        ) { event ->
            when (event) {
                is VideoRecordEvent.Start -> {
                    recordingStartedAt = SystemClock.elapsedRealtime()
                    phase = Phase.RECORDING
                }
                is VideoRecordEvent.Finalize -> {
                    recordingStartedAt = 0
                    recording = null
                    if (event.hasError() && event.error != VideoRecordEvent.Finalize.ERROR_DURATION_LIMIT_REACHED) {
                        cameraError = "Recording failed (error ${event.error}). Please try again."
                        phase = Phase.READY
                    } else {
                        videoFile = file
                        result = LivenessChecker(challenges, FACE_VIDEO_SECONDS * 1000L).evaluate(frames.toList())
                        phase = Phase.RESULT
                    }
                }
            }
        }
    }

    // 3-2-1 countdown, then record exactly FACE_VIDEO_SECONDS.
    LaunchedEffect(phase) {
        when (phase) {
            Phase.COUNTDOWN -> {
                for (n in 3 downTo 1) { countdown = n; delay(1000) }
                startRecording()
            }
            Phase.RECORDING -> {
                while (phase == Phase.RECORDING && elapsedMs < FACE_VIDEO_SECONDS * 1000L) {
                    elapsedMs = SystemClock.elapsedRealtime() - recordingStartedAt
                    delay(100)
                }
                phase = Phase.CHECKING
                recording?.stop() // -> Finalize event above runs the liveness check
            }
            else -> Unit
        }
    }

    Box(Modifier.fillMaxSize().background(Color.Black)) {
        AndroidView(
            factory = { ctx -> PreviewView(ctx).apply { this.controller = controller; scaleType = PreviewView.ScaleType.FILL_CENTER } },
            modifier = Modifier.fillMaxSize(),
        )

        // Top: face indicator + progress while recording
        Column(
            Modifier.fillMaxWidth().align(Alignment.TopCenter).padding(top = 48.dp, start = 16.dp, end = 16.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            val faceOk = faceCountNow == 1
            Text(
                when {
                    faceCountNow == 0 -> "No face detected"
                    faceCountNow > 1 -> "More than one face"
                    else -> "Face detected"
                },
                color = Color.White,
                modifier = Modifier
                    .background(if (faceOk) Success else Danger, RoundedCornerShape(6.dp))
                    .padding(horizontal = 14.dp, vertical = 6.dp),
            )
            if (phase == Phase.RECORDING) {
                Spacer(Modifier.height(12.dp))
                LinearProgressIndicator(
                    progress = { (elapsedMs / (FACE_VIDEO_SECONDS * 1000f)).coerceIn(0f, 1f) },
                    modifier = Modifier.fillMaxWidth(),
                )
                Text(
                    "● REC  ${FACE_VIDEO_SECONDS - (elapsedMs / 1000).toInt()} s left",
                    color = Color.White,
                    modifier = Modifier.padding(top = 6.dp),
                )
            }
        }

        // Bottom panel: instructions / buttons / result
        Column(
            Modifier
                .fillMaxWidth()
                .align(Alignment.BottomCenter)
                .background(Color.Black.copy(alpha = 0.75f))
                .padding(24.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            cameraError?.let { Text(it, color = Color(0xFFFFB4AB), textAlign = TextAlign.Center) }

            when (phase) {
                Phase.READY -> {
                    Text("Face video ($FACE_VIDEO_SECONDS seconds)", color = Color.White, style = MaterialTheme.typography.titleLarge)
                    Text(
                        "Keep your face in the frame. Every ${FACE_VIDEO_SECONDS / challenges.size} seconds you will see a new instruction:",
                        color = Color.White, textAlign = TextAlign.Center,
                    )
                    challenges.forEachIndexed { i, c -> Text("${i + 1}. ${c.instruction}", color = Color.White) }
                    Button(shape = MaterialTheme.shapes.small, onClick = { cameraError = null; elapsedMs = 0; phase = Phase.COUNTDOWN }, modifier = Modifier.fillMaxWidth()) {
                        Text("Start recording")
                    }
                    TextButton(shape = MaterialTheme.shapes.small, onClick = onCancel) { Text("Cancel", color = Color.White) }
                }

                Phase.COUNTDOWN -> Text("$countdown", color = Color.White, style = MaterialTheme.typography.displayLarge)

                Phase.RECORDING -> {
                    val part = (elapsedMs / (FACE_VIDEO_SECONDS * 1000L / challenges.size)).toInt().coerceAtMost(challenges.lastIndex)
                    Text("Step ${part + 1} of ${challenges.size}", color = Color.White)
                    Text(
                        challenges[part].instruction,
                        color = Color.White, fontWeight = FontWeight.Bold,
                        style = MaterialTheme.typography.headlineSmall, textAlign = TextAlign.Center,
                    )
                }

                Phase.CHECKING -> Text("Checking the video…", color = Color.White)

                Phase.RESULT -> {
                    val r = result
                    if (r != null && r.passed) {
                        Text("Looks good!", color = Color.White, style = MaterialTheme.typography.titleLarge)
                        Button(shape = MaterialTheme.shapes.small, onClick = { onVideoReady(videoFile!!, challenges) }, modifier = Modifier.fillMaxWidth()) {
                            Text("Use this video")
                        }
                    } else {
                        Text("The check did not pass", color = Color.White, style = MaterialTheme.typography.titleLarge)
                        r?.problems?.forEach { Text("• $it", color = Color.White) }
                        // The emulator's fake camera has no real face, so a test build may continue anyway.
                        // The admin still watches every video; a release build never shows this button.
                        if (BuildConfig.DEBUG && videoFile != null) {
                            OutlinedButton(shape = MaterialTheme.shapes.small, onClick = { onVideoReady(videoFile!!, challenges) }, modifier = Modifier.fillMaxWidth()) {
                                Text("Use anyway (test build only)", color = Color.White)
                            }
                        }
                    }
                    TextButton(shape = MaterialTheme.shapes.small, onClick = {
                        videoFile?.delete(); videoFile = null; result = null
                        challenges = LivenessChecker.randomChallenges() // new random challenges each try
                        phase = Phase.READY
                    }) { Text("Record again", color = Color.White) }
                }
            }
        }
    }
}

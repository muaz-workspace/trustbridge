package com.trustbridge.app.ui.verify

import androidx.compose.material3.TextButton
import androidx.compose.material.icons.filled.Warning
import com.trustbridge.app.ui.theme.dangerColor
import com.trustbridge.app.ui.theme.warningColor
import com.trustbridge.app.ui.theme.successColor
import com.trustbridge.app.ui.theme.tealText
import android.Manifest
import android.content.pm.PackageManager
import android.graphics.Bitmap
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.HourglassTop
import androidx.compose.material.icons.filled.PhotoCamera
import androidx.compose.material.icons.filled.Videocam
import androidx.compose.material.icons.filled.WarningAmber
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.VerifiedUser
import androidx.compose.ui.text.style.TextAlign
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.ScreenHeader
import com.trustbridge.app.ui.components.StepBadge
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.VerificationRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.VerificationStatusResponse
import com.trustbridge.app.ui.auth.FormState
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.PrimaryButton
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

class VerifyIdentityViewModel(private val repository: VerificationRepository) : ViewModel() {
    val form = FormState()
    var status by mutableStateOf<VerificationStatusResponse?>(null)
    var loadingStatus by mutableStateOf(true)

    var fullName by mutableStateOf("")
    var icNumber by mutableStateOf("")
    var icFront by mutableStateOf<File?>(null)
    var icBack by mutableStateOf<File?>(null)
    var faceVideo by mutableStateOf<File?>(null)
    var challenges by mutableStateOf<List<Challenge>>(emptyList())

    // IC photo check (IcPhotoCheck.kt): what ML Kit read on the IC front photo, or why it could not
    var checkingIc by mutableStateOf(false)
    private var icRead by mutableStateOf<String?>(null)
    private var icProblem by mutableStateOf(IcPhotoProblem.NOT_FOUND)
    private var icChecked by mutableStateOf(false)

    /** Compared again whenever the typed number changes, so fixing a typo turns the warning green. */
    val icCheck: IcPhotoResult?
        get() = if (!icChecked || checkingIc) null else IcNumberReader.compare(icRead, icNumber) { icProblem }

    /** "Use this number": fill the field with the number read from the photo. */
    fun useReadNumber() { icRead?.let { icNumber = it } }

    // Thumbnails shown in the form
    var icFrontPreview by mutableStateOf<Bitmap?>(null)
    var icBackPreview by mutableStateOf<Bitmap?>(null)

    fun loadStatus() {
        loadingStatus = true
        viewModelScope.launch {
            when (val result = repository.status()) {
                is ApiResult.Success -> status = result.data
                is ApiResult.Error -> form.error = result.message
            }
            loadingStatus = false
        }
    }

    /** Called after the camera app saved a photo into [file]: shrink it and show a thumbnail. */
    fun photoTaken(context: android.content.Context, file: File, isFront: Boolean) {
        viewModelScope.launch {
            val preview = withContext(Dispatchers.IO) {
                ImageFiles.shrinkPhoto(context, file)
                ImageFiles.thumbnail(file)
            }
            if (isFront) { icFront = file; icFrontPreview = preview } else { icBack = file; icBackPreview = preview }
            form.fieldErrors = form.fieldErrors - (if (isFront) "ic_front" else "ic_back")
            if (isFront) {
                // Read the IC number from the new front photo, on the phone
                checkingIc = true
                val result = IcTextReader.check(context, file, icNumber)
                icRead = (result as? IcPhotoResult.Match)?.number ?: (result as? IcPhotoResult.Mismatch)?.number
                icProblem = (result as? IcPhotoResult.Unreadable)?.problem ?: IcPhotoProblem.NOT_FOUND
                icChecked = true
                checkingIc = false
            }
        }
    }

    fun videoRecorded(file: File, usedChallenges: List<Challenge>) {
        faceVideo = file
        challenges = usedChallenges
        form.fieldErrors = form.fieldErrors - "face_video"
    }

    fun submit(onSubmitted: () -> Unit) {
        // Quick checks on the phone; the server checks everything again.
        val missing = buildMap {
            if (fullName.isBlank()) put("full_name", "Enter your full name as on your IC.")
            if (icNumber.isBlank()) put("ic_number", "Enter your IC number.")
            if (icFront == null) put("ic_front", "Take a photo of the front of your IC.")
            if (icBack == null) put("ic_back", "Take a photo of the back of your IC.")
            if (faceVideo == null) put("face_video", "Record the face video.")
            // The IC photo clearly shows another number: fix the typed number or retake the photo first.
            (icCheck as? IcPhotoResult.Mismatch)?.let { put("ic_number", "This does not match the IC photo (it shows ${it.number}).") }
        }
        if (missing.isNotEmpty()) {
            form.fieldErrors = missing
            return
        }

        form.loading = true
        form.error = null
        viewModelScope.launch {
            val result = repository.submit(
                fullName, icNumber, challenges.map { it.code }, icFront!!, icBack!!, faceVideo!!,
                icPhotoNumber = icRead,
                icPhotoProblem = (icCheck as? IcPhotoResult.Unreadable)?.problem?.code,
            )
            when (result) {
                is ApiResult.Success -> {
                    status = result.data
                    listOfNotNull(icFront, icBack, faceVideo).forEach { it.delete() } // uploaded; remove from the phone
                    onSubmitted()
                }
                is ApiResult.Error -> form.showError(result)
            }
            form.loading = false
        }
    }
}

/** A4 Verify Identity */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun VerifyIdentityScreen(vm: VerifyIdentityViewModel, onBack: () -> Unit) {
    val context = LocalContext.current
    var recordingVideo by remember { mutableStateOf(false) }
    var cameraPermissionDenied by remember { mutableStateOf(false) }

    LaunchedEffect(Unit) { vm.loadStatus() }

    // ---- IC photos: the phone's camera app takes the picture (no gallery) ----
    var pendingPhoto by remember { mutableStateOf<Pair<File, Boolean>?>(null) } // file + isFront
    val takePicture = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { saved ->
        val (file, isFront) = pendingPhoto ?: return@rememberLauncherForActivityResult
        if (saved) vm.photoTaken(context, file, isFront)
        pendingPhoto = null
    }
    fun launchPhoto(isFront: Boolean) {
        val file = ImageFiles.newFile(context, if (isFront) "ic_front_${System.currentTimeMillis()}.jpg" else "ic_back_${System.currentTimeMillis()}.jpg")
        pendingPhoto = file to isFront
        takePicture.launch(ImageFiles.uriFor(context, file))
    }

    // ---- Camera permission (needed for both the photos and the video) ----
    var afterPermission by remember { mutableStateOf<(() -> Unit)?>(null) }
    val requestCamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        cameraPermissionDenied = !granted
        if (granted) afterPermission?.invoke()
        afterPermission = null
    }
    fun withCamera(action: () -> Unit) {
        if (ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            action()
        } else {
            afterPermission = action
            requestCamera.launch(Manifest.permission.CAMERA)
        }
    }

    if (recordingVideo) {
        BackHandler { recordingVideo = false }
        FaceVideoRecorder(
            onVideoReady = { file, challenges -> vm.videoRecorded(file, challenges); recordingVideo = false },
            onCancel = { recordingVideo = false },
        )
        return
    }

    val scroll = rememberScrollState()
    Scaffold(contentWindowInsets = WindowInsets(0)) { padding ->
        Column(Modifier.padding(padding).fillMaxSize().verticalScroll(scroll).imePadding()) {
            val status = vm.status
            val latest = status?.latest
            val showForm = !vm.loadingStatus && status?.verificationStatus !in listOf("verified", "pending")

            // ---- Header: why we verify + progress of the 3 steps ----
            ScreenHeader("Verify identity", onBack)
            Text(
                "We check that every trader is a real person. It takes about 2 minutes.",
                style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                modifier = Modifier.padding(horizontal = 16.dp),
            )
            if (showForm) {
                Spacer(Modifier.height(16.dp))
                val detailsDone = vm.fullName.isNotBlank() && vm.icNumber.isNotBlank()
                val photosDone = vm.icFrontPreview != null && vm.icBackPreview != null
                val videoDone = vm.faceVideo != null
                Row(Modifier.padding(horizontal = 16.dp), verticalAlignment = Alignment.CenterVertically) {
                    HeaderStep("Details", detailsDone)
                    HeaderLine(detailsDone)
                    HeaderStep("IC photos", photosDone)
                    HeaderLine(photosDone)
                    HeaderStep("Face video", videoDone)
                }
            }

            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                when {
                    vm.loadingStatus -> CircularProgressIndicator(Modifier.align(Alignment.CenterHorizontally))

                    status?.verificationStatus == "verified" ->
                        StatusCard(Icons.Filled.VerifiedUser, tealText(), "You are verified", "You can create and join deals. Other people see a Verified badge next to your name.")

                    status?.verificationStatus == "pending" ->
                        StatusCard(
                            Icons.Filled.HourglassTop, warningColor(), "Under review",
                            "We received your IC and face video${latest?.let { " (IC ${it.icNumber})" } ?: ""}. " +
                                "An admin will check them soon. You can come back to this page to see the result.",
                        )

                    else -> {
                        if (status?.verificationStatus == "rejected" && latest?.rejectReason != null) {
                            InfoCard(Icons.Filled.WarningAmber, dangerColor(), "Your last request was rejected", "Reason: ${latest.rejectReason}\n\nPlease fix it and submit again.")
                        }
                        VerificationForm(
                            vm = vm,
                            cameraPermissionDenied = cameraPermissionDenied,
                            onTakeFront = { withCamera { launchPhoto(isFront = true) } },
                            onTakeBack = { withCamera { launchPhoto(isFront = false) } },
                            onRecordVideo = { withCamera { recordingVideo = true } },
                            onSubmitted = { /* status now "pending": the card above replaces the form */ },
                        )
                    }
                }
                Spacer(Modifier.navigationBarsPadding())
            }
        }
    }
}

@Composable
private fun VerificationForm(
    vm: VerifyIdentityViewModel,
    cameraPermissionDenied: Boolean,
    onTakeFront: () -> Unit,
    onTakeBack: () -> Unit,
    onRecordVideo: () -> Unit,
    onSubmitted: () -> Unit,
) {
    val errors = vm.form.fieldErrors
    ErrorText(vm.form.error)
    if (cameraPermissionDenied) ErrorText("Camera permission is needed to take the IC photos and the face video.")

    StepCard(1, "Your details", "Exactly as printed on your IC. Use dummy data while testing.", vm.fullName.isNotBlank() && vm.icNumber.isNotBlank()) {
        FormField(vm.fullName, { vm.fullName = it }, "Full name (as on IC)", errors["full_name"])
        FormField(
            vm.icNumber, { vm.icNumber = it }, "IC number (e.g. 900101-14-5678)", errors["ic_number"],
            keyboardType = KeyboardType.Number, imeAction = ImeAction.Done,
        )
    }

    StepCard(2, "Photos of your IC", "Lay the card flat in good light. All 4 corners must be visible.", vm.icFrontPreview != null && vm.icBackPreview != null) {
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            PhotoSlot("IC front", vm.icFrontPreview, errors["ic_front"], onTakeFront, Modifier.weight(1f))
            PhotoSlot("IC back", vm.icBackPreview, errors["ic_back"], onTakeBack, Modifier.weight(1f))
        }
        IcCheckBanner(vm, onRetakeFront = onTakeFront)
    }

    StepCard(3, "Face video", "$FACE_VIDEO_SECONDS seconds with the front camera. You follow 3 simple instructions, such as turning your head or blinking.", vm.faceVideo != null) {
        if (vm.faceVideo != null) {
            Row(
                Modifier.fillMaxWidth().background(successColor().copy(alpha = 0.10f), RoundedCornerShape(12.dp)).padding(12.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Icon(Icons.Filled.CheckCircle, null, tint = successColor())
                Spacer(Modifier.width(8.dp))
                Column(Modifier.weight(1f)) {
                    Text("Video recorded (${vm.faceVideo!!.length() / 1024} KB)", style = MaterialTheme.typography.titleSmall)
                    Text("You did: " + vm.challenges.joinToString(", ") { it.instruction.lowercase() }, style = MaterialTheme.typography.bodySmall)
                }
            }
            OutlinedButton(shape = MaterialTheme.shapes.small, onClick = onRecordVideo, modifier = Modifier.fillMaxWidth()) { Text("Record again") }
        } else {
            OutlinedButton(shape = MaterialTheme.shapes.small, onClick = onRecordVideo, modifier = Modifier.fillMaxWidth().height(52.dp)) {
                Icon(Icons.Filled.Videocam, null)
                Spacer(Modifier.width(8.dp))
                Text("Record face video")
            }
        }
        errors["face_video"]?.let { Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall) }
        errors["liveness_challenge"]?.let { Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall) }
    }

    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(horizontal = 4.dp)) {
        Icon(Icons.Filled.Lock, null, tint = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.size(16.dp))
        Spacer(Modifier.width(6.dp))
        Text(
            "Your IC and video are private. Only TrustBridge reviewers can see them.",
            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
    }
    PrimaryButton("Submit for review", vm.form.loading, onClick = { vm.submit(onSubmitted) })
}

/** White card with a numbered (or ticked) circle, a title and a hint, then the step's fields. */
@Composable
private fun StepCard(number: Int, title: String, hint: String, done: Boolean, content: @Composable () -> Unit) {
    OutlinedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                StepBadge(number, done)
                Spacer(Modifier.width(10.dp))
                Text(title, style = MaterialTheme.typography.titleMedium)
            }
            Text(hint, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            content()
        }
    }
}

/** One step of the progress row: a green circle with a tick when done, grey outline when not. */
@Composable
private fun RowScope.HeaderStep(label: String, done: Boolean) {
    Column(horizontalAlignment = Alignment.CenterHorizontally) {
        Box(
            Modifier.size(28.dp)
                .background(if (done) successColor() else Color.Transparent, CircleShape)
                .border(1.5.dp, if (done) successColor() else MaterialTheme.colorScheme.outline, CircleShape),
            contentAlignment = Alignment.Center,
        ) {
            if (done) Icon(Icons.Filled.Check, "Done", tint = MaterialTheme.colorScheme.surface, modifier = Modifier.size(18.dp))
        }
        Spacer(Modifier.height(4.dp))
        Text(label, color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.labelSmall)
    }
}

/** The line between two progress steps. */
@Composable
private fun RowScope.HeaderLine(done: Boolean) {
    Box(
        Modifier.weight(1f).padding(bottom = 18.dp).height(2.dp)
            .background(if (done) successColor() else MaterialTheme.colorScheme.outlineVariant),
    )
}

@Composable
private fun PhotoSlot(label: String, preview: Bitmap?, error: String?, onTake: () -> Unit, modifier: Modifier = Modifier) {
    Column(modifier, verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Card(
            onClick = onTake,
            modifier = Modifier.fillMaxWidth().height(110.dp),
            colors = CardDefaults.cardColors(
                containerColor = if (error != null) MaterialTheme.colorScheme.errorContainer else MaterialTheme.colorScheme.primaryContainer.copy(alpha = 0.5f),
            ),
            border = BorderStroke(1.5.dp, if (preview != null) successColor() else MaterialTheme.colorScheme.primary.copy(alpha = 0.4f)),
        ) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                if (preview != null) {
                    Image(
                        preview.asImageBitmap(), contentDescription = label,
                        contentScale = ContentScale.Crop,
                        modifier = Modifier.fillMaxSize().clip(RoundedCornerShape(16.dp)),
                    )
                } else {
                    Column(horizontalAlignment = Alignment.CenterHorizontally) {
                        Icon(Icons.Filled.PhotoCamera, null, tint = MaterialTheme.colorScheme.primary)
                        Text("Take photo", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary)
                    }
                }
            }
        }
        Text(if (preview != null) "$label · tap to retake" else label, style = MaterialTheme.typography.bodySmall)
        error?.let { Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall) }
    }
}

/**
 * Result of reading the IC number from the front photo: green if it matches the typed number, red if the photo
 * shows another number, amber with a tip and "Retake" if it could not be read (blurry, dark, glare, not found).
 */
@Composable
private fun IcCheckBanner(vm: VerifyIdentityViewModel, onRetakeFront: () -> Unit) {
    if (vm.checkingIc) {
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            CircularProgressIndicator(Modifier.size(16.dp), strokeWidth = 2.dp)
            Text("Reading the IC number…", style = MaterialTheme.typography.bodySmall)
        }
        return
    }
    val result = vm.icCheck ?: return
    val (color, text) = when (result) {
        is IcPhotoResult.Match -> successColor() to "IC number on the photo matches (${result.number})."
        is IcPhotoResult.Mismatch ->
            if (vm.icNumber.isBlank()) successColor() to "IC number read from the photo: ${result.number}."
            else dangerColor() to "The photo shows ${result.number}, but you typed ${vm.icNumber}. Fix the number above, or retake the photo."
        is IcPhotoResult.Unreadable -> warningColor() to result.problem.message
    }
    Column(
        Modifier.fillMaxWidth().background(color.copy(alpha = 0.10f), RoundedCornerShape(12.dp)).padding(12.dp),
        verticalArrangement = Arrangement.spacedBy(6.dp),
    ) {
        Row(verticalAlignment = Alignment.Top, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            Icon(if (result is IcPhotoResult.Match) Icons.Filled.CheckCircle else Icons.Filled.Warning, null, tint = color, modifier = Modifier.size(20.dp))
            Text(text, style = MaterialTheme.typography.bodyMedium)
        }
        if (result is IcPhotoResult.Mismatch && vm.icNumber.isBlank()) {
            TextButton(shape = MaterialTheme.shapes.small, onClick = vm::useReadNumber) { Text("Use this number") }
        }
        if (result !is IcPhotoResult.Match && !(result is IcPhotoResult.Mismatch && vm.icNumber.isBlank())) {
            TextButton(shape = MaterialTheme.shapes.small, onClick = onRetakeFront) { Text("Retake IC front") }
        }
        if (result is IcPhotoResult.Unreadable) {
            Text("You can still submit: the admin checks the photo by eye.", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

/** Big centred result for verified / under review. */
@Composable
private fun StatusCard(icon: ImageVector, color: Color, title: String, text: String) {
    OutlinedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.fillMaxWidth().padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Icon(icon, null, tint = color, modifier = Modifier.size(32.dp))
            Text(title, style = MaterialTheme.typography.titleLarge, color = color)
            Text(text, style = MaterialTheme.typography.bodyMedium, textAlign = TextAlign.Center, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun InfoCard(icon: ImageVector, color: Color, title: String, text: String) {
    Card(colors = CardDefaults.cardColors(containerColor = color.copy(alpha = 0.10f)), shape = RoundedCornerShape(12.dp), modifier = Modifier.fillMaxWidth()) {
        Row(Modifier.padding(16.dp)) {
            Icon(icon, null, tint = color, modifier = Modifier.size(24.dp))
            Spacer(Modifier.width(12.dp))
            Column {
                Text(title, style = MaterialTheme.typography.titleMedium, color = color)
                Text(text, style = MaterialTheme.typography.bodyMedium)
            }
        }
    }
}

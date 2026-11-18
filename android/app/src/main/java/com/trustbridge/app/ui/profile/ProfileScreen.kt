package com.trustbridge.app.ui.profile

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.material.icons.filled.CalendarMonth
import androidx.compose.material.icons.filled.HourglassTop
import androidx.compose.material.icons.filled.Payments
import androidx.compose.material.icons.filled.Verified
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.WarningAmber
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CardDefaults
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import com.trustbridge.app.ui.components.StatusBarScrim
import com.trustbridge.app.ui.components.GradientHeader
import com.trustbridge.app.ui.location.rememberShareArea
import androidx.compose.material.icons.filled.Place
import com.trustbridge.app.ui.components.HeaderBackRow
import com.trustbridge.app.ui.components.RingedAvatar
import com.trustbridge.app.ui.components.IconBubble
import com.trustbridge.app.ui.components.Pill
import com.trustbridge.app.ui.components.SectionTitle
import com.trustbridge.app.ui.theme.Blue
import com.trustbridge.app.ui.theme.Teal
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.filled.Logout
import androidx.compose.material.icons.filled.AccountBalance
import androidx.compose.material.icons.filled.Badge
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Phone
import androidx.compose.material.icons.filled.PhotoCamera
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Card
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LifecycleResumeEffect
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.AuthRepository
import com.trustbridge.app.data.PayoutRepository
import com.trustbridge.app.data.ProfileRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.PayoutDto
import com.trustbridge.app.data.api.SummaryDto
import com.trustbridge.app.data.api.UserDto
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.deals.formatPrice
import com.trustbridge.app.ui.theme.Danger
import com.trustbridge.app.ui.theme.Success
import com.trustbridge.app.ui.theme.Warning
import com.trustbridge.app.ui.verify.ImageFiles
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

class ProfileViewModel(
    private val auth: AuthRepository,
    private val payout: PayoutRepository,
    private val profile: ProfileRepository,
) : ViewModel() {
    var user by mutableStateOf<UserDto?>(null)
    var bank by mutableStateOf<PayoutDto?>(null)
    var summary by mutableStateOf<SummaryDto?>(null)
    var error by mutableStateOf<String?>(null)
    var uploading by mutableStateOf(false)

    // Edit details dialog
    var editing by mutableStateOf(false)
    var editPhone by mutableStateOf("")
    var editName by mutableStateOf("")
    var editErrors by mutableStateOf<Map<String, String>>(emptyMap())

    fun load() = viewModelScope.launch {
        when (val r = auth.me()) {
            is ApiResult.Success -> user = r.data
            is ApiResult.Error -> error = r.message
        }
        bank = (payout.get() as? ApiResult.Success)?.data
        summary = (profile.summary() as? ApiResult.Success)?.data
    }

    fun startEditing() {
        editPhone = user?.phone.orEmpty(); editName = user?.name.orEmpty(); editErrors = emptyMap(); editing = true
    }

    fun saveDetails() = viewModelScope.launch {
        val locked = user?.nameLocked == true
        when (val r = profile.update(editPhone, if (locked) null else editName)) {
            is ApiResult.Success -> { user = r.data; editing = false }
            is ApiResult.Error -> editErrors = r.fieldErrors.ifEmpty { mapOf("phone" to r.message) }
        }
    }

    /** Photo taken or picked: shrink it, then upload. */
    fun setPhoto(context: Context, file: File) {
        uploading = true
        viewModelScope.launch {
            withContext(Dispatchers.IO) { ImageFiles.shrinkPhoto(context, file, maxSide = 800) }
            when (val r = profile.uploadAvatar(file)) {
                is ApiResult.Success -> user = r.data
                is ApiResult.Error -> error = r.message
            }
            file.delete()
            uploading = false
        }
    }

    /** Send the GPS position; the server answers with the user and their new area ("Kajang, Selangor"). */
    fun shareArea(latitude: Double, longitude: Double) = viewModelScope.launch {
        when (val r = profile.setArea(latitude, longitude)) {
            is ApiResult.Success -> { user = r.data; error = null }
            is ApiResult.Error -> error = r.fieldErrors["latitude"] ?: r.message
        }
    }

    fun clearArea() = viewModelScope.launch { (profile.clearArea() as? ApiResult.Success)?.let { user = it.data } }

    fun removePhoto() = viewModelScope.launch {
        (profile.deleteAvatar() as? ApiResult.Success)?.let { user = it.data }
    }

    fun logout(onDone: () -> Unit) = viewModelScope.launch { auth.logout(); onDone() }
}

/** A14 Profile */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ProfileScreen(
    vm: ProfileViewModel,
    onVerifyClick: () -> Unit,
    onPayoutClick: () -> Unit,
    onChangePassword: () -> Unit,
    onViewPublicProfile: (Long) -> Unit,
    onLoggedOut: () -> Unit,
    onBack: () -> Unit,
) {
    LifecycleResumeEffect(Unit) { vm.load(); onPauseOrDispose { } }
    val context = LocalContext.current
    var photoMenu by remember { mutableStateOf(false) }
    val shareArea = rememberShareArea(onPosition = vm::shareArea)

    // ---- photo: camera or gallery ----
    var pending by remember { mutableStateOf<File?>(null) }
    val takePicture = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { saved ->
        pending?.let { if (saved) vm.setPhoto(context, it) }
        pending = null
    }
    val openCamera = {
        val file = ImageFiles.newFile(context, "avatar_${System.currentTimeMillis()}.jpg")
        pending = file
        takePicture.launch(ImageFiles.uriFor(context, file))
    }
    val askCamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { if (it) openCamera() }
    val pickPhoto = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri ->
        if (uri != null) vm.setPhoto(context, ImageFiles.importPhoto(context, uri, "avatar_${System.currentTimeMillis()}.jpg"))
    }

    // No top bar: the gradient header (with its own back button) is the top of the screen.
    val scroll = rememberScrollState()
    Scaffold(contentWindowInsets = androidx.compose.foundation.layout.WindowInsets(0)) { padding ->
        Column(Modifier.padding(padding).fillMaxSize().verticalScroll(scroll)) {
            val user = vm.user
            if (user == null) {
                GradientHeader { HeaderBackRow("Profile", onBack) }
                Box(Modifier.fillMaxWidth().padding(24.dp), contentAlignment = Alignment.Center) {
                    if (vm.error != null) ErrorText(vm.error) else CircularProgressIndicator()
                }
                return@Column
            }

            // ---- Header: photo, name, verification, public profile ----
            GradientHeader(bottomPadding = 64) {
                HeaderBackRow("Profile", onBack)
                Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                    Box(Modifier.clickable { photoMenu = true }) {
                        // White ring around the photo
                        RingedAvatar(user.name, user.avatarUrl)
                        if (vm.uploading) CircularProgressIndicator(Modifier.size(102.dp), color = Color.White)
                        Box(
                            Modifier.align(Alignment.BottomEnd).size(32.dp).background(Color.White, CircleShape).padding(6.dp),
                            contentAlignment = Alignment.Center,
                        ) {
                            Icon(Icons.Filled.PhotoCamera, "Change photo", tint = MaterialTheme.colorScheme.primary)
                        }
                    }
                    Spacer(Modifier.height(12.dp))
                    Text(user.name, color = Color.White, style = MaterialTheme.typography.headlineSmall, textAlign = TextAlign.Center)
                    Text(user.email, color = Color.White.copy(alpha = 0.8f), style = MaterialTheme.typography.bodyMedium)
                    Spacer(Modifier.height(10.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        when (user.verificationStatus) {
                            "verified" -> Pill("Verified", Icons.Filled.Verified)
                            "pending" -> Pill("Under review", Icons.Filled.HourglassTop)
                            else -> Pill("Not verified", Icons.Filled.WarningAmber)
                        }
                        memberSince(user.createdAt)?.let { Pill("Since $it", Icons.Filled.CalendarMonth) }
                    }
                    Spacer(Modifier.height(10.dp))
                    OutlinedButton(
                        onClick = { onViewPublicProfile(user.id) },
                        border = androidx.compose.foundation.BorderStroke(1.dp, Color.White.copy(alpha = 0.6f)),
                        colors = ButtonDefaults.outlinedButtonColors(contentColor = Color.White),
                    ) {
                        Icon(Icons.Filled.Visibility, null, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("How others see me")
                    }
                }
            }

            // ---- Deal counts, pulled up over the header ----
            vm.summary?.let { s ->
                Card(
                    elevation = CardDefaults.cardElevation(defaultElevation = 6.dp),
                    modifier = Modifier.padding(horizontal = 16.dp).offset(y = (-40).dp).fillMaxWidth(),
                ) {
                    Row(Modifier.padding(vertical = 16.dp)) {
                        Stat("${s.buying}", "Buying", Modifier.weight(1f), Blue)
                        Stat("${s.selling}", "Selling", Modifier.weight(1f), Teal)
                        Stat("${s.completed}", "Completed", Modifier.weight(1f), Success)
                    }
                }
            }

            Column(
                Modifier.padding(horizontal = 16.dp).offset(y = if (vm.summary != null) (-24).dp else 16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                ErrorText(vm.error)

                if (user.accountStatus != "active") {
                    Card(colors = CardDefaults.cardColors(containerColor = Danger.copy(alpha = 0.08f))) {
                        Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                            IconBubble(Icons.Filled.WarningAmber, Danger)
                            Spacer(Modifier.width(12.dp))
                            Text(
                                if (user.isSuspended) "Your account is suspended. You can view your deals but cannot create, join or pay. Contact TrustBridge support."
                                else "Your account is flagged by an admin. Other users see a warning on your deals.",
                                color = Danger, style = MaterialTheme.typography.bodyMedium,
                            )
                        }
                    }
                }

                // ---- Money ----
                vm.summary?.let { s ->
                    SectionTitle("My money")
                    Card(Modifier.fillMaxWidth()) {
                        Column(Modifier.padding(vertical = 4.dp)) {
                            MoneyRow(Icons.Filled.Lock, Teal, "Held safely by TrustBridge", "Paid for items not received yet", formatPrice(s.heldForMyPurchases))
                            HorizontalDivider(Modifier.padding(start = 68.dp), color = MaterialTheme.colorScheme.outlineVariant)
                            MoneyRow(Icons.Filled.HourglassTop, Warning, "Coming to you", "Sold items, waiting for bank transfer", formatPrice(s.waitingToBePaidToMe))
                            HorizontalDivider(Modifier.padding(start = 68.dp), color = MaterialTheme.colorScheme.outlineVariant)
                            MoneyRow(Icons.Filled.Payments, Success, "Paid out to you", "Already in your bank account", formatPrice(s.paidOutToMe))
                        }
                    }
                }

                // ---- Account ----
                SectionTitle("Account")
                Card(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(vertical = 4.dp)) {
                        val (verText, verColor) = when (user.verificationStatus) {
                            "verified" -> "Verified with IC and face video" to Success
                            "pending" -> "An admin is checking your IC" to Warning
                            "rejected" -> "Rejected - tap to submit again" to Danger
                            else -> "Not verified - tap to start" to Warning
                        }
                        ProfileRow(Icons.Filled.Badge, verColor, "Identity", verText, verColor, onClick = onVerifyClick.takeIf { !user.isVerified })
                        RowDivider()
                        ProfileRow(
                            Icons.Filled.Phone, Blue, if (user.nameLocked) "Phone" else "Name and phone",
                            user.phone ?: "Not set", MaterialTheme.colorScheme.onSurfaceVariant, onClick = vm::startEditing,
                        )
                        RowDivider()
                        // "My location": town + state from GPS, shown to people I deal with (AreaLocator.kt). Tap to detect again.
                        val area = user.locationArea
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Box(Modifier.weight(1f)) {
                                ProfileRow(
                                    Icons.Filled.Place, Danger, "My location (GPS)",
                                    when {
                                        shareArea.busy -> "Detecting with GPS…"
                                        area != null -> listOfNotNull(
                                            area,
                                            com.trustbridge.app.ui.location.AreaLocator.detectedLabel(com.trustbridge.app.ui.deals.parseInstant(user.locationUpdatedAt)),
                                        ).joinToString(" · ") + " · tap to update"
                                        else -> "Not detected · tap to detect"
                                    },
                                    if (area != null) MaterialTheme.colorScheme.onSurfaceVariant else Warning,
                                    onClick = shareArea.start.takeIf { !shareArea.busy },
                                )
                            }
                            if (area != null) TextButton(onClick = vm::clearArea, modifier = Modifier.padding(end = 8.dp)) { Text("Remove") }
                        }
                        RowDivider()
                        val bank = vm.bank
                        ProfileRow(
                            Icons.Filled.AccountBalance, Teal, "Payout bank account",
                            if (bank?.payoutReady == true) "${bank.bankName} · ${bank.accountNumber}" else "Not added (needed to sell)",
                            if (bank?.payoutReady == true) MaterialTheme.colorScheme.onSurfaceVariant else Warning,
                            onClick = onPayoutClick,
                        )
                        RowDivider()
                        ProfileRow(
                            Icons.Filled.Lock, MaterialTheme.colorScheme.tertiary, "Change password",
                            "Other phones will be logged out", MaterialTheme.colorScheme.onSurfaceVariant, onClick = onChangePassword,
                        )
                    }
                }

                // ---- Log out ----
                Card(onClick = { vm.logout(onLoggedOut) }, modifier = Modifier.fillMaxWidth()) {
                    Row(Modifier.fillMaxWidth().padding(16.dp), horizontalArrangement = Arrangement.Center, verticalAlignment = Alignment.CenterVertically) {
                        Icon(Icons.AutoMirrored.Filled.Logout, null, tint = Danger)
                        Spacer(Modifier.width(8.dp))
                        Text("Log out", color = Danger, style = MaterialTheme.typography.titleSmall)
                    }
                }
                Text(
                    "TrustBridge ${com.trustbridge.app.BuildConfig.VERSION_NAME} · Stripe test mode",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    modifier = Modifier.fillMaxWidth(),
                    textAlign = TextAlign.Center,
                )
                Spacer(Modifier.navigationBarsPadding())
            }
        }
        StatusBarScrim(scroll)
    }

    // ---- Photo menu ----
    if (photoMenu) {
        AlertDialog(
            onDismissRequest = { photoMenu = false },
            title = { Text("Profile photo") },
            text = { Text("Other people see this photo on your deals.") },
            confirmButton = {
                Column {
                    TextButton(onClick = {
                        photoMenu = false
                        if (ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) openCamera()
                        else askCamera.launch(Manifest.permission.CAMERA)
                    }) { Text("Take photo") }
                    TextButton(onClick = {
                        photoMenu = false
                        pickPhoto.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                    }) { Text("Choose from gallery") }
                    if (vm.user?.avatarUrl != null) {
                        TextButton(onClick = { photoMenu = false; vm.removePhoto() }) { Text("Remove photo", color = Danger) }
                    }
                }
            },
            dismissButton = { TextButton(onClick = { photoMenu = false }) { Text("Cancel") } },
        )
    }

    // ---- Edit name / phone ----
    if (vm.editing) {
        val locked = vm.user?.nameLocked == true
        AlertDialog(
            onDismissRequest = { vm.editing = false },
            title = { Text(if (locked) "Edit phone" else "Edit details") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    if (locked) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Icon(Icons.Filled.Person, null, modifier = Modifier.size(18.dp))
                            Text("  ${vm.user?.name} (locked: matches your verified IC)", style = MaterialTheme.typography.bodySmall)
                        }
                    } else {
                        FormField(vm.editName, { vm.editName = it }, "Full name", vm.editErrors["name"])
                    }
                    FormField(vm.editPhone, { vm.editPhone = it }, "Phone (e.g. 0123456789)", vm.editErrors["phone"], keyboardType = KeyboardType.Phone)
                }
            },
            confirmButton = { TextButton(onClick = { vm.saveDetails() }) { Text("Save") } },
            dismissButton = { TextButton(onClick = { vm.editing = false }) { Text("Cancel") } },
        )
    }
}

/** "Nov 2026" from the account's created_at, or null. */
private fun memberSince(iso: String?): String? = iso?.let {
    runCatching {
        java.time.OffsetDateTime.parse(it).format(java.time.format.DateTimeFormatter.ofPattern("MMM yyyy", java.util.Locale.ENGLISH))
    }.getOrNull()
}

@Composable
private fun MoneyRow(icon: ImageVector, tint: Color, title: String, hint: String, value: String) {
    Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp), verticalAlignment = Alignment.CenterVertically) {
        IconBubble(icon, tint)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(title, style = MaterialTheme.typography.titleSmall)
            Text(hint, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        Text(value, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
    }
}

@Composable
private fun RowDivider() = HorizontalDivider(Modifier.padding(start = 68.dp), color = MaterialTheme.colorScheme.outlineVariant)

@Composable
private fun ProfileRow(icon: ImageVector, tint: Color, title: String, value: String, valueColor: Color, onClick: (() -> Unit)?) {
    Row(
        Modifier.fillMaxWidth().then(if (onClick != null) Modifier.clickable(onClick = onClick) else Modifier).padding(horizontal = 16.dp, vertical = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        IconBubble(icon, tint)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(title, style = MaterialTheme.typography.titleSmall)
            Text(value, color = valueColor, style = MaterialTheme.typography.bodySmall)
        }
        if (onClick != null) Icon(Icons.AutoMirrored.Filled.KeyboardArrowRight, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

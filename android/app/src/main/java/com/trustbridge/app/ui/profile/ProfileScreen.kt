package com.trustbridge.app.ui.profile

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.ui.semantics.Role
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.clickable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.material.icons.filled.Verified
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.WarningAmber
import androidx.compose.ui.text.style.TextAlign
import com.trustbridge.app.ui.location.rememberShareArea
import androidx.compose.material.icons.filled.Place
import com.trustbridge.app.ui.components.SectionTitle
import com.trustbridge.app.ui.components.Avatar
import com.trustbridge.app.ui.components.MoneyPath
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.ScreenHeader
import com.trustbridge.app.ui.components.StatusTag
import com.trustbridge.app.ui.components.homeMoneyStages
import androidx.compose.foundation.border
import com.trustbridge.app.ui.theme.tealText
import com.trustbridge.app.ui.theme.warningColor
import com.trustbridge.app.ui.theme.dangerColor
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
import androidx.compose.material.icons.automirrored.filled.Help
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.filled.Logout
import androidx.compose.material.icons.filled.AccountBalance
import androidx.compose.material.icons.filled.Badge
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Phone
import androidx.compose.material.icons.filled.PhotoCamera
import androidx.compose.material3.AlertDialog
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
        editPhone = com.trustbridge.app.ui.components.PhoneFormat.localPart(user?.phone); editName = user?.name.orEmpty(); editErrors = emptyMap(); editing = true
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
    onHowItWorks: () -> Unit,
    onViewPublicProfile: (Long) -> Unit,
    onLoggedOut: () -> Unit,
    onBack: () -> Unit,
) {
    LifecycleResumeEffect(Unit) { vm.load(); onPauseOrDispose { } }
    val context = LocalContext.current
    var photoMenu by remember { mutableStateOf(false) }
    var askLogout by remember { mutableStateOf(false) } // "Log out?" dialog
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

    val scroll = rememberScrollState()
    Scaffold(contentWindowInsets = androidx.compose.foundation.layout.WindowInsets(0)) { padding ->
        Column(Modifier.padding(padding).fillMaxSize().verticalScroll(scroll)) {
            ScreenHeader("Profile", onBack)
            val user = vm.user
            if (user == null) {
                Box(Modifier.fillMaxWidth().padding(24.dp), contentAlignment = Alignment.Center) {
                    if (vm.error != null) ErrorText(vm.error) else CircularProgressIndicator()
                }
                return@Column
            }

            Column(Modifier.padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                // ---- Photo, name, tags, public profile (plain, on the page background) ----
                Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                    Box(Modifier.clickable { photoMenu = true }) {
                        Avatar(user.name, user.avatarUrl, size = 88)
                        if (vm.uploading) CircularProgressIndicator(Modifier.size(88.dp))
                        // Small camera badge: flat circle with an outline
                        Box(
                            Modifier.align(Alignment.BottomEnd).size(30.dp)
                                .background(MaterialTheme.colorScheme.surfaceContainerHighest, CircleShape)
                                .border(1.dp, MaterialTheme.colorScheme.outlineVariant, CircleShape)
                                .padding(6.dp),
                            contentAlignment = Alignment.Center,
                        ) {
                            Icon(Icons.Filled.PhotoCamera, "Change photo", tint = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                    Spacer(Modifier.height(12.dp))
                    Text(user.name, style = MaterialTheme.typography.headlineSmall, textAlign = TextAlign.Center)
                    Text(user.email, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    Spacer(Modifier.height(8.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        when (user.verificationStatus) {
                            "verified" -> StatusTag("Verified", tealText())
                            "pending" -> StatusTag("Under review", warningColor())
                            else -> StatusTag("Not verified", warningColor())
                        }
                        memberSince(user.createdAt)?.let { StatusTag("Since $it", MaterialTheme.colorScheme.onSurfaceVariant) }
                    }
                    Spacer(Modifier.height(8.dp))
                    OutlinedButton(
                        onClick = { onViewPublicProfile(user.id) },
                        shape = MaterialTheme.shapes.small,
                        border = BorderStroke(1.dp, MaterialTheme.colorScheme.outline),
                    ) {
                        Icon(Icons.Filled.Visibility, null, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("How others see me")
                    }
                }

                ErrorText(vm.error)

                if (user.accountStatus != "active") {
                    OutlinedCard(Modifier.fillMaxWidth()) {
                        Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                            Icon(Icons.Filled.WarningAmber, null, tint = dangerColor())
                            Spacer(Modifier.width(12.dp))
                            Text(
                                if (user.isSuspended) "Your account is suspended. You can view your deals but cannot create, join or pay. Contact TrustBridge support."
                                else "Your account is flagged by an admin. Other users see a warning on your deals.",
                                color = dangerColor(), style = MaterialTheme.typography.bodyMedium,
                            )
                        }
                    }
                }

                // ---- Deal counts ----
                vm.summary?.let { s ->
                    OutlinedCard(Modifier.fillMaxWidth()) {
                        Row(Modifier.padding(vertical = 16.dp)) {
                            Stat("${s.buying}", "Buying", Modifier.weight(1f))
                            Stat("${s.selling}", "Selling", Modifier.weight(1f))
                            Stat("${s.completed}", "Completed", Modifier.weight(1f))
                        }
                    }

                    // ---- Money: the same path as on Home ----
                    SectionTitle("My money")
                    OutlinedCard(Modifier.fillMaxWidth()) {
                        MoneyPath(homeMoneyStages(s), Modifier.padding(16.dp))
                    }
                }

                // ---- Account ----
                SectionTitle("Account")
                OutlinedCard(Modifier.fillMaxWidth()) {
                    val (verText, verColor) = when (user.verificationStatus) {
                        "verified" -> "Verified with IC and face video" to tealText()
                        "pending" -> "An admin is checking your IC" to warningColor()
                        "rejected" -> "Rejected - tap to submit again" to dangerColor()
                        else -> "Not verified - tap to start" to warningColor()
                    }
                    ProfileRow(Icons.Filled.Badge, "Identity", verText, verColor, onClick = onVerifyClick.takeIf { !user.isVerified })
                    RowDivider()
                    ProfileRow(
                        Icons.Filled.Phone, if (user.nameLocked) "Phone" else "Name and phone",
                        com.trustbridge.app.ui.components.PhoneFormat.pretty(user.phone) ?: "Not set", MaterialTheme.colorScheme.onSurfaceVariant, onClick = vm::startEditing,
                    )
                    RowDivider()
                    // "My location": town + state from GPS, shown to people I deal with (AreaLocator.kt). Tap to detect again.
                    val area = user.locationArea
                    ProfileRow(
                        Icons.Filled.Place, "My location (GPS)",
                        when {
                            shareArea.busy -> "Detecting with GPS…"
                            area != null -> listOfNotNull(
                                area,
                                com.trustbridge.app.ui.location.AreaLocator.detectedLabel(com.trustbridge.app.ui.deals.parseInstant(user.locationUpdatedAt)),
                            ).joinToString(" · ") + " · tap to update"
                            else -> "Not detected · tap to detect"
                        },
                        if (area != null) MaterialTheme.colorScheme.onSurfaceVariant else warningColor(),
                        onClick = shareArea.start.takeIf { !shareArea.busy },
                        extra = if (area != null) {
                            {
                                // Plain text link (44dp tall touch area) so it lines up with the value above; its own click does not reach the row.
                                Box(
                                    Modifier.heightIn(min = 44.dp).clickable(role = Role.Button, onClickLabel = "Remove location", onClick = vm::clearArea),
                                    contentAlignment = Alignment.CenterStart,
                                ) { Text("Remove", color = dangerColor(), style = MaterialTheme.typography.labelMedium) }
                            }
                        } else null,
                    )
                    RowDivider()
                    val bank = vm.bank
                    ProfileRow(
                        Icons.Filled.AccountBalance, "Payout bank account",
                        if (bank?.payoutReady == true) "${bank.bankName} · ${bank.accountNumber}" else "Not added (needed to sell)",
                        if (bank?.payoutReady == true) MaterialTheme.colorScheme.onSurfaceVariant else warningColor(),
                        onClick = onPayoutClick,
                    )
                    RowDivider()
                    ProfileRow(
                        Icons.Filled.Lock, "Change password",
                        "Other phones will be logged out", MaterialTheme.colorScheme.onSurfaceVariant, onClick = onChangePassword,
                    )
                    RowDivider()
                    ProfileRow(
                        Icons.AutoMirrored.Filled.Help, "How TrustBridge works",
                        "See how your money is protected", MaterialTheme.colorScheme.onSurfaceVariant, onClick = onHowItWorks,
                    )
                }

                // ---- Log out: a text button in the danger colour ----
                TextButton(shape = MaterialTheme.shapes.small, onClick = { askLogout = true }, modifier = Modifier.fillMaxWidth()) {
                    Icon(Icons.AutoMirrored.Filled.Logout, null, tint = dangerColor())
                    Spacer(Modifier.width(8.dp))
                    Text("Log out", color = dangerColor(), style = MaterialTheme.typography.titleSmall)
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
    }

    // ---- Photo menu ----
    if (askLogout) {
        com.trustbridge.app.ui.components.ConfirmLogoutDialog(
            onConfirm = { askLogout = false; vm.logout(onLoggedOut) },
            onDismiss = { askLogout = false },
        )
    }
    if (photoMenu) {
        AlertDialog(
            onDismissRequest = { photoMenu = false },
            title = { Text("Profile photo") },
            text = { Text("Other people see this photo on your deals.") },
            confirmButton = {
                Column {
                    TextButton(shape = MaterialTheme.shapes.small, onClick = {
                        photoMenu = false
                        if (ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) openCamera()
                        else askCamera.launch(Manifest.permission.CAMERA)
                    }) { Text("Take photo") }
                    TextButton(shape = MaterialTheme.shapes.small, onClick = {
                        photoMenu = false
                        pickPhoto.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                    }) { Text("Choose from gallery") }
                    if (vm.user?.avatarUrl != null) {
                        TextButton(shape = MaterialTheme.shapes.small, onClick = { photoMenu = false; vm.removePhoto() }) { Text("Remove photo", color = dangerColor()) }
                    }
                }
            },
            dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { photoMenu = false }) { Text("Cancel") } },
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
                    FormField(vm.editPhone, { vm.editPhone = it }, "Phone (e.g. 12 345 6789)", vm.editErrors["phone"], keyboardType = KeyboardType.Phone, prefix = "+60 ")
                }
            },
            confirmButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { vm.saveDetails() }) { Text("Save") } },
            dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { vm.editing = false }) { Text("Cancel") } },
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
private fun RowDivider() = HorizontalDivider(Modifier.padding(start = 52.dp), color = MaterialTheme.colorScheme.outlineVariant)

/** One settings row: muted icon, title, value under it, chevron when it can be tapped. */
@Composable
private fun ProfileRow(
    icon: ImageVector, title: String, value: String, valueColor: Color, onClick: (() -> Unit)?,
    extra: (@Composable () -> Unit)? = null, // optional line under the value (e.g. a small text button)
) {
    Row(
        Modifier.fillMaxWidth().then(if (onClick != null) Modifier.clickable(onClick = onClick) else Modifier).padding(horizontal = 16.dp, vertical = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(icon, null, tint = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.size(24.dp))
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(title, style = MaterialTheme.typography.titleSmall)
            Text(value, color = valueColor, style = MaterialTheme.typography.bodySmall)
            extra?.invoke()
        }
        if (onClick != null) Icon(Icons.AutoMirrored.Filled.KeyboardArrowRight, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

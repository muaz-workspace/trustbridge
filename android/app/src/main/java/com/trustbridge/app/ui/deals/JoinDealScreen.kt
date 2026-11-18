package com.trustbridge.app.ui.deals

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material3.AlertDialog
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.ui.unit.em
import com.trustbridge.app.ui.components.MoneyText
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.ScreenHeader
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material.icons.filled.QrCodeScanner
import androidx.compose.ui.platform.LocalContext
import com.trustbridge.app.ui.components.scanQrCode
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import coil3.compose.AsyncImage
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.PayoutRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.theme.warningColor
import kotlinx.coroutines.launch

/** [initialCode] comes from a share link or QR code (JoinLinks.kt): the deal is looked up straight away. */
class JoinDealViewModel(private val deals: DealRepository, private val payout: PayoutRepository, initialCode: String? = null) : ViewModel() {
    var code by mutableStateOf("")
    var preview by mutableStateOf<DealDto?>(null)
    var loading by mutableStateOf(false)
    var error by mutableStateOf<String?>(null)
    var payoutReady by mutableStateOf(true)

    init {
        if (initialCode != null) { code = initialCode; lookUp() }
    }

    /** Text read from a QR code: a share link or a plain 6-character code. */
    fun onScanned(text: String) {
        val found = joinCodeFrom(text)
        if (found == null) { error = "This QR code is not a TrustBridge deal."; return }
        preview = null
        code = found
        lookUp()
    }

    fun lookUp() {
        if (code.trim().length != 6 || !code.trim().all { it.isLetterOrDigit() }) { error = "The code has 6 letters and numbers."; return }
        loading = true; error = null
        viewModelScope.launch {
            when (val r = deals.preview(code)) {
                is ApiResult.Success -> {
                    preview = r.data
                    // Joining as the seller needs bank details (the server checks too).
                    if (r.data.openRole == "seller") payoutReady = (payout.get() as? ApiResult.Success)?.data?.payoutReady ?: false
                }
                is ApiResult.Error -> error = r.message
            }
            loading = false
        }
    }

    fun recheckPayout() = viewModelScope.launch {
        if (preview?.openRole == "seller") payoutReady = (payout.get() as? ApiResult.Success)?.data?.payoutReady ?: false
    }

    fun accept(onJoined: (DealDto) -> Unit) {
        val deal = preview ?: return
        loading = true; error = null
        viewModelScope.launch {
            when (val r = deals.accept(deal.id)) {
                is ApiResult.Success -> onJoined(r.data)
                is ApiResult.Error -> error = r.message // e.g. someone else joined first
            }
            loading = false
        }
    }
}

/** A8 Join Deal: enter code -> see the deal and the other party -> accept. */
@Composable
fun JoinDealScreen(vm: JoinDealViewModel, onJoined: (DealDto) -> Unit, onSetUpPayout: () -> Unit, onPartyClick: (Long) -> Unit, onBack: () -> Unit) {
    var confirming by remember { mutableStateOf(false) }
    val context = LocalContext.current
    androidx.compose.runtime.LaunchedEffect(Unit) { vm.recheckPayout() } // after returning from Payout Setup

    Scaffold(contentWindowInsets = WindowInsets(0)) { padding ->
        Column(Modifier.padding(padding).fillMaxSize().verticalScroll(rememberScrollState()).imePadding()) {
            ScreenHeader("Join deal", onBack)
            Column(Modifier.padding(horizontal = 16.dp).padding(bottom = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                val deal = vm.preview
                if (deal == null) {
                    Text("Enter the 6-character code you received from the other person.", style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    OutlinedTextField(
                        value = vm.code,
                        // Only limit the length while typing; uppercase happens when searching (DealRepository.preview).
                        onValueChange = { if (it.length <= 6) vm.code = it },
                        label = { Text("Deal code") },
                        singleLine = true,
                        textStyle = MaterialTheme.typography.headlineSmall.copy(fontFeatureSettings = "tnum", letterSpacing = 0.1.em, textAlign = TextAlign.Center),
                        keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Characters),
                        modifier = Modifier.fillMaxWidth(),
                    )
                    ErrorText(vm.error)
                    PrimaryButton("Find deal", vm.loading, onClick = vm::lookUp)
                    // Face-to-face: scan the QR code on the other person's "Deal created" screen
                    OutlinedButton(
                        onClick = { scanQrCode(context, onResult = vm::onScanned, onError = { vm.error = it }) },
                        enabled = !vm.loading,
                        shape = MaterialTheme.shapes.small,
                        modifier = Modifier.fillMaxWidth().height(48.dp),
                    ) {
                        Icon(Icons.Filled.QrCodeScanner, null)
                        androidx.compose.foundation.layout.Spacer(Modifier.size(8.dp))
                        Text("Scan QR code")
                    }
                    return@Column
                }

                // ---- Preview ----
                if (deal.photos.isNotEmpty()) {
                    LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        items(deal.photos, key = { it.id }) { photo ->
                            AsyncImage(
                                model = photo.url, contentDescription = deal.title, contentScale = ContentScale.Crop,
                                modifier = Modifier.size(200.dp).clip(RoundedCornerShape(12.dp)),
                            )
                        }
                    }
                }
                Text(deal.title, style = MaterialTheme.typography.headlineSmall)
                MoneyText(deal.price, style = MaterialTheme.typography.headlineSmall, color = MaterialTheme.colorScheme.onSurface)
                Text("${categoryLabel(deal.category)} · ${conditionLabel(deal.itemCondition)} · ${deal.inspectionDays}-day inspection after delivery", color = MaterialTheme.colorScheme.onSurfaceVariant)
                deal.description?.takeIf { it.isNotBlank() }?.let { Text(it, style = MaterialTheme.typography.bodyMedium) }

                OutlinedCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        deal.otherParty?.let { PartyLine(if (deal.seller != null) "Seller" else "Buyer", it, onClick = onPartyClick) }
                        val role = deal.openRole
                        if (deal.isCreator || deal.myRole != null) {
                            Text(
                                if (deal.isCreator) "This is your own deal." else "You have already joined this deal.",
                                style = MaterialTheme.typography.bodyMedium,
                            )
                        } else if (role != null) {
                            Text("You will join as the ${role.uppercase()}.", style = MaterialTheme.typography.titleSmall)
                            Text(
                                if (role == "buyer") "You pay into TrustBridge. The seller is only paid after you confirm the item is OK."
                                else "The buyer pays into TrustBridge. You are paid after they confirm the item is OK.",
                                style = MaterialTheme.typography.bodySmall,
                            )
                        }
                    }
                }

                if (deal.openRole == "seller" && !vm.payoutReady) {
                    OutlinedCard(Modifier.fillMaxWidth()) {
                        Column(Modifier.padding(12.dp)) {
                            Text("Add your bank account first to join as the seller.", color = warningColor())
                            TextButton(shape = MaterialTheme.shapes.small, onClick = onSetUpPayout) { Text("Set up payout") }
                        }
                    }
                }

                ErrorText(vm.error)
                val canJoin = !deal.isCreator && deal.myRole == null && deal.openRole != null && (deal.openRole != "seller" || vm.payoutReady)
                PrimaryButton("Accept and join", vm.loading, onClick = { confirming = true }, enabled = canJoin)
                TextButton(shape = MaterialTheme.shapes.small, onClick = { vm.preview = null; vm.error = null }, modifier = Modifier.fillMaxWidth()) { Text("Enter a different code") }
                androidx.compose.foundation.layout.Spacer(Modifier.height(8.dp))
            }
        }
    }

    val deal = vm.preview
    if (confirming && deal != null) {
        AlertDialog(
            onDismissRequest = { confirming = false },
            title = { Text("Join this deal?") },
            text = { Text("You agree to the terms above: ${deal.title} for ${formatPrice(deal.price)}, as the ${deal.openRole}.") },
            confirmButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { confirming = false; vm.accept(onJoined) }) { Text("Accept") } },
            dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { confirming = false }) { Text("Cancel") } },
        )
    }
}

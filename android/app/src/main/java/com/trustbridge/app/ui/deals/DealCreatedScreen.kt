package com.trustbridge.app.ui.deals

import android.content.ClipData
import android.content.Intent
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.Share
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.ClipEntry
import androidx.compose.ui.platform.LocalClipboard
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.QrCode
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.ScreenHeader
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.ui.unit.em
import kotlinx.coroutines.launch

class DealCreatedViewModel(private val deals: DealRepository, private val dealId: Long) : ViewModel() {
    var deal by mutableStateOf<DealDto?>(null)
    var error by mutableStateOf<String?>(null)

    fun load() = viewModelScope.launch {
        when (val r = deals.deal(dealId)) {
            is ApiResult.Success -> deal = r.data
            is ApiResult.Error -> error = r.message
        }
    }
}

/** A7 Deal Created: shows the 6-character code for the other party. */
@Composable
fun DealCreatedScreen(vm: DealCreatedViewModel, onDone: () -> Unit) {
    LaunchedEffect(Unit) { vm.load() }

    Scaffold(contentWindowInsets = WindowInsets(0)) { padding ->
        Column(Modifier.padding(padding).fillMaxSize().verticalScroll(rememberScrollState())) {
            ScreenHeader("Deal created", onDone)
            val deal = vm.deal
            if (deal == null) {
                Column(Modifier.fillMaxWidth().padding(16.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    ErrorText(vm.error)
                    if (vm.error == null) CircularProgressIndicator()
                    TextButton(shape = MaterialTheme.shapes.small, onClick = onDone) { Text("Back to home") }
                }
                return@Column
            }

            Column(Modifier.padding(horizontal = 16.dp).padding(bottom = 24.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Text(
                    "Share the link with the ${deal.openRole ?: "other party"}, let them scan the QR code, or give them the code to enter in \"Join deal\".",
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )

                // The code and the QR code of the share link (scanned with "Scan QR" in Join deal, or any phone camera)
                OutlinedCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.fillMaxWidth().padding(20.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        Text("DEAL CODE", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, letterSpacing = 2.sp)
                        Text(
                            deal.code,
                            style = MaterialTheme.typography.displaySmall.copy(fontFeatureSettings = "tnum"),
                            fontWeight = FontWeight.SemiBold,
                            letterSpacing = 0.1.em,
                            color = MaterialTheme.colorScheme.onSurface,
                        )
                        deal.shareUrl?.let { QrCode(it, sizeDp = 180) }
                    }
                }

                ShareDealButtons(deal, shareFilled = true)

                OutlinedCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text(deal.title, style = MaterialTheme.typography.titleMedium)
                        Text("${formatPrice(deal.price)} · ${conditionLabel(deal.itemCondition)} · ${deal.inspectionDays}-day inspection", style = MaterialTheme.typography.bodyMedium)
                        Text("You are the ${deal.myRole}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        Spacer(Modifier.height(4.dp))
                        StatusChip(deal.status)
                    }
                }
                TextButton(shape = MaterialTheme.shapes.small, onClick = onDone, modifier = Modifier.fillMaxWidth()) { Text("Back to home") }
            }
        }
    }
}

/** "Copy code" + "Share" (WhatsApp etc.). Used on Deal Created and on Deal Detail while waiting for the other party. */
@Composable
fun ShareDealButtons(deal: DealDto, shareFilled: Boolean = false) {
    val context = LocalContext.current
    val clipboard = LocalClipboard.current
    val scope = rememberCoroutineScope()
    var copied by remember { mutableStateOf(false) }
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
        OutlinedButton(modifier = Modifier.weight(1f).height(48.dp), shape = MaterialTheme.shapes.small, onClick = {
            scope.launch { clipboard.setClipEntry(ClipEntry(ClipData.newPlainText("Deal code", deal.code))) }
            copied = true
        }) {
            Icon(Icons.Filled.ContentCopy, null); Spacer(Modifier.width(8.dp)); Text(if (copied) "Copied" else "Copy")
        }
        // On Deal Created, Share is the one filled button; on Deal Detail both stay outlined.
        val shareClick = {
            // WhatsApp makes the https link tappable; it opens the app at "Join deal" (JoinLinks.kt)
            val text = "Join my TrustBridge deal for \"${deal.title}\" (${formatPrice(deal.price)}).\n" +
                (deal.shareUrl?.let { "Tap to open: $it\n" } ?: "") +
                "Or open TrustBridge > Join deal and enter the code: ${deal.code}"
            context.startActivity(Intent.createChooser(Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, text), "Share deal code"))
        }
        val shareModifier = Modifier.weight(1f).height(48.dp)
        if (shareFilled) {
            Button(onClick = shareClick, modifier = shareModifier, shape = MaterialTheme.shapes.small) {
                Icon(Icons.Filled.Share, null); Spacer(Modifier.width(8.dp)); Text("Share")
            }
        } else {
            OutlinedButton(onClick = shareClick, modifier = shareModifier, shape = MaterialTheme.shapes.small) {
                Icon(Icons.Filled.Share, null); Spacer(Modifier.width(8.dp)); Text("Share")
            }
        }
    }
}

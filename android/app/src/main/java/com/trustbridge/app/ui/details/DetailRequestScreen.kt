package com.trustbridge.app.ui.details

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import coil3.compose.AsyncImage
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.DetailRequestDto
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormCard
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.FormScreen
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.PhotoAttachments
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.deals.formatDateTime
import com.trustbridge.app.ui.theme.successColor
import kotlinx.coroutines.launch
import java.io.File

/** Which stage I can ask for next, or null while one is waiting (plain Kotlin, unit-tested). */
fun nextStage(requests: List<DetailRequestDto>): Int? = when {
    requests.any { it.status == "pending" } -> null
    requests.any { it.stage == 2 && it.status == "approved" } -> null           // everything already released
    requests.any { it.stage == 1 && it.status == "approved" } -> 2
    else -> 1
}

class DetailRequestViewModel(private val deals: DealRepository, private val dealId: Long) : ViewModel() {
    var requests by mutableStateOf<List<DetailRequestDto>>(emptyList())
        private set
    var reason by mutableStateOf("")
    var policeNumber by mutableStateOf("")
    val policeReport = mutableStateListOf<File>()
    var busy by mutableStateOf(false)
        private set
    var error by mutableStateOf<String?>(null)
    var errors by mutableStateOf<Map<String, String>>(emptyMap())

    fun load() = viewModelScope.launch {
        when (val r = deals.detailRequests(dealId)) {
            is ApiResult.Success -> requests = r.data
            is ApiResult.Error -> error = r.message
        }
    }

    fun submit(stage: Int) {
        errors = buildMap {
            if (reason.isBlank()) put("reason", "Explain why you need the details.")
            if (stage == 2 && policeNumber.isBlank()) put("police_report_number", "Enter your police report number.")
            if (stage == 2 && policeReport.isEmpty()) put("police_report", "Add a photo of your police report.")
        }
        if (errors.isNotEmpty()) return
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.requestDetails(dealId, stage, reason, policeNumber, policeReport.firstOrNull())) {
                is ApiResult.Success -> { reason = ""; policeNumber = ""; policeReport.forEach { it.delete() }; policeReport.clear(); load() }
                is ApiResult.Error -> { error = r.message; errors = r.fieldErrors }
            }
            busy = false
        }
    }
}

/** Ask the admin for the other party's details, and see what was released. */
@Composable
fun DetailRequestScreen(vm: DetailRequestViewModel, otherRole: String, onBack: () -> Unit) {
    LaunchedEffect(Unit) { vm.load() }
    val context = LocalContext.current
    FormScreen(
        title = "The $otherRole's details",
        intro = "If something went wrong, ask the admin for the $otherRole's details. Stage 1: full name and phone. " +
            "Stage 2 (after stage 1, with a police report): IC number and IC photo. The $otherRole is told when details are shared.",
        onBack = onBack,
    ) {
        ErrorText(vm.error)
        vm.requests.forEach { r ->
            OutlinedCard(Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Text("Stage ${r.stage}: " + if (r.stage == 2) "IC number + photo" else "name + phone", fontWeight = FontWeight.SemiBold)
                    Text(
                        when (r.status) { "pending" -> "Waiting for the admin."; "approved" -> "Released by the admin."; else -> "Rejected by the admin." },
                        color = if (r.status == "approved") successColor() else MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                    r.adminNote?.let { Text("Admin: $it", style = MaterialTheme.typography.bodySmall) }
                    r.details?.let { d ->
                        Text("Full name (as on IC): ${d.fullName}")
                        d.phoneDisplay?.let { phone ->
                            Text("Phone: $phone")
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                OutlinedButton(shape = MaterialTheme.shapes.small, onClick = {
                                    context.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:${d.phone}")))
                                }) { Text("Call") }
                                OutlinedButton(shape = MaterialTheme.shapes.small, onClick = {
                                    context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/${d.phone?.removePrefix("+")}")))
                                }) { Text("WhatsApp") }
                            }
                        }
                        d.icNumber?.let { Text("IC number: $it") }
                        d.icPhotoUrl?.let { AsyncImage(it, "IC photo", contentScale = ContentScale.Fit, modifier = Modifier.fillMaxWidth().size(200.dp).clip(RoundedCornerShape(10.dp))) }
                        r.expiresAt?.let { Text("Shown until ${formatDateTime(it)}. Use it only for this case.", style = MaterialTheme.typography.bodySmall) }
                    }
                }
            }
        }

        val stage = nextStage(vm.requests)
        if (stage != null) {
            FormCard("Ask for stage $stage", if (stage == 2) "Needs your police report. Only a senior admin can release IC details." else null) {
                OutlinedTextField(
                    vm.reason, { vm.reason = it }, label = { Text("Why do you need the details?") }, minLines = 3,
                    isError = vm.errors["reason"] != null, supportingText = vm.errors["reason"]?.let { { Text(it) } }, modifier = Modifier.fillMaxWidth(),
                )
                if (stage == 2) {
                    FormField(vm.policeNumber, { vm.policeNumber = it }, "Police report number", vm.errors["police_report_number"])
                    PhotoAttachments(vm.policeReport, max = 1, onAdd = { vm.policeReport.addAll(it) }, onRemove = { vm.policeReport.remove(it); it.delete() }, prefix = "police")
                    vm.errors["police_report"]?.let { ErrorText(it) }
                }
            }
            PrimaryButton("Send request", vm.busy, onClick = { vm.submit(stage) })
        }
    }
}

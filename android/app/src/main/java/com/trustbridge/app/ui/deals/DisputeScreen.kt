package com.trustbridge.app.ui.deals

import androidx.compose.material.icons.filled.Gavel
import androidx.compose.material.icons.filled.ReportProblem
import com.trustbridge.app.ui.components.ChoiceRow
import com.trustbridge.app.ui.components.FormCard
import com.trustbridge.app.ui.components.FormScreen
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.material.icons.Icons
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.ui.auth.FormState
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.PhotoAttachments
import com.trustbridge.app.ui.components.PrimaryButton
import kotlinx.coroutines.launch
import java.io.File

/** Reasons must match the backend (Dispute::REASONS). */
val DISPUTE_REASONS = listOf(
    "not_received" to "I did not receive the item",
    "not_as_described" to "Not as described",
    "damaged" to "Arrived damaged",
    "fake" to "Fake / not genuine",
    "other" to "Other problem",
)

/**
 * One screen, two jobs:
 *   raise   (buyer)  dealId set       -> reason + description + photos
 *   respond (seller) disputeId set    -> response + photos
 */
class DisputeViewModel(
    private val deals: DealRepository,
    private val dealId: Long,
    val disputeId: Long?, // null = raising a new dispute
) : ViewModel() {
    val isResponse get() = disputeId != null
    val form = FormState()
    var reason by mutableStateOf<String?>(null)
    var text by mutableStateOf("")
    val photos = mutableStateListOf<File>()

    fun submit(onDone: () -> Unit) {
        val errors = buildMap {
            if (!isResponse && reason == null) put("reason", "Choose what went wrong.")
            if (text.isBlank()) put(if (isResponse) "response" else "description", "Please explain what happened.")
        }
        if (errors.isNotEmpty()) { form.fieldErrors = errors; return }

        form.loading = true; form.error = null
        viewModelScope.launch {
            val result = if (isResponse) deals.respondToDispute(disputeId!!, text, photos.toList())
            else deals.raiseDispute(dealId, reason!!, text, photos.toList())
            when (result) {
                is ApiResult.Success -> { photos.forEach { it.delete() }; onDone() }
                is ApiResult.Error -> form.showError(result)
            }
            form.loading = false
        }
    }
}

/** A13 Raise / Respond to Dispute */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DisputeScreen(vm: DisputeViewModel, onDone: () -> Unit, onBack: () -> Unit) {
    FormScreen(
        title = if (vm.isResponse) "Respond to dispute" else "Report a problem",
        intro = if (vm.isResponse) "Tell the admin your side. Photos of the item before sending or of the packing help."
        else "The money stays held while an admin looks at both sides, then decides a full refund or a full release.",
        icon = if (vm.isResponse) Icons.Filled.Gavel else Icons.Filled.ReportProblem,
        onBack = onBack,
    ) {
        ErrorText(vm.form.error)
        val e = vm.form.fieldErrors

        if (!vm.isResponse) {
            FormCard("What went wrong?") {
                DISPUTE_REASONS.forEach { (value, label) -> ChoiceRow(label, vm.reason == value) { vm.reason = value } }
                e["reason"]?.let { ErrorText(it) }
            }
        }

        val field = if (vm.isResponse) "response" else "description"
        FormCard(if (vm.isResponse) "Your response" else "Describe the problem", "Be specific: what you expected and what you received.".takeIf { !vm.isResponse }) {
            OutlinedTextField(
                value = vm.text, onValueChange = { vm.text = it },
                label = { Text(if (vm.isResponse) "Your response" else "Describe the problem") },
                isError = e[field] != null, supportingText = e[field]?.let { { Text(it) } },
                minLines = 4, modifier = Modifier.fillMaxWidth(),
            )
        }

        FormCard("Evidence photos", "Optional, up to 5. The admin sees photos from both sides.") {
            PhotoAttachments(vm.photos, max = 5, onAdd = { vm.photos.addAll(it) }, onRemove = { vm.photos.remove(it); it.delete() }, prefix = "evidence")
            e.keys.firstOrNull { it.startsWith("evidence") }?.let { ErrorText(e[it]) }
        }

        PrimaryButton(if (vm.isResponse) "Send response" else "Submit dispute", vm.form.loading, onClick = { vm.submit(onDone) })
    }
}

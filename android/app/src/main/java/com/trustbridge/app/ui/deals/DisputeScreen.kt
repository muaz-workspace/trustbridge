package com.trustbridge.app.ui.deals

import com.trustbridge.app.ui.components.ChoiceRow
import com.trustbridge.app.ui.components.FormCard
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.FormScreen
import androidx.compose.foundation.layout.fillMaxWidth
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
 * One screen, four jobs:
 *   raise          (buyer)  dealId set                -> reason + description + photos
 *   respond        (seller) disputeId set             -> response + photos
 *   return problem (seller) isReturnProblem = true    -> what is wrong with the returned item + photos
 *   answer         (either) requestId set             -> answer to the admin's question + photos
 *   police         (either) policeKind set            -> police report number + photo of the report / result + note
 */
class DisputeViewModel(
    private val deals: DealRepository,
    private val dealId: Long,
    val disputeId: Long?, // null = raising a new dispute
    val isReturnProblem: Boolean = false,
    val requestId: Long? = null,     // answering an admin question
    val question: String? = null,    // shown above the answer field
    val policeKind: String? = null,  // "report" or "result": police hold upload
) : ViewModel() {
    val isPolice get() = policeKind != null
    var reportNumber by mutableStateOf("")
    val isAnswer get() = requestId != null
    val isResponse get() = disputeId != null && !isReturnProblem && !isAnswer && !isPolice
    val form = FormState()
    var reason by mutableStateOf<String?>(null)
    var text by mutableStateOf("")
    val photos = mutableStateListOf<File>()

    fun submit(onDone: () -> Unit) {
        val errors = buildMap {
            if (isPolice) {
                if (reportNumber.isBlank()) put("report_number", "Enter the police report number.")
                if (photos.isEmpty()) put("file", "Add a photo of the police ${if (policeKind == "result") "result" else "report"}.")
            } else {
                if (!isResponse && !isReturnProblem && !isAnswer && reason == null) put("reason", "Choose what went wrong.")
                if (text.isBlank()) put(if (isResponse) "response" else if (isAnswer) "answer" else "description", "Please explain what happened.")
            }
        }
        if (errors.isNotEmpty()) { form.fieldErrors = errors; return }

        form.loading = true; form.error = null
        viewModelScope.launch {
            val result = when {
                isPolice -> deals.uploadPolice(disputeId!!, policeKind == "result", reportNumber, photos.first(), text)
                isAnswer -> deals.answerEvidenceRequest(requestId!!, text, photos.toList())
                isReturnProblem -> deals.reportReturnProblem(dealId, text, photos.toList())
                isResponse -> deals.respondToDispute(disputeId!!, text, photos.toList())
                else -> deals.raiseDispute(dealId, reason!!, text, photos.toList())
            }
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
        title = when {
            vm.isPolice -> if (vm.policeKind == "result") "Upload the police result" else "Upload your police report"
            vm.isAnswer -> "Answer the admin"
            vm.isReturnProblem -> "Problem with the return"
            vm.isResponse -> "Respond to dispute"
            else -> "Report a problem"
        },
        intro = when {
            vm.isPolice -> if (vm.policeKind == "result") "When the police case is settled, upload the result (e.g. the letter or report from the police). The admin decides after that."
            else "Make a report at a police station (or online), then upload a photo of it here. The money stays held until the admin decides."
            vm.isAnswer -> "The admin asked: \"${vm.question.orEmpty()}\" Your answer and photos help them decide."
            vm.isReturnProblem -> "The money stays held and an admin looks at it again, then decides a full refund or a full release."
            vm.isResponse -> "Tell the admin your side. Photos of the item before sending or of the packing help."
            else -> "The money stays held while an admin looks at both sides, then decides a full refund or a full release."
        },
        onBack = onBack,
    ) {
        ErrorText(vm.form.error)
        val e = vm.form.fieldErrors

        if (vm.isPolice) {
            FormCard("Police report number", "As printed on the report, e.g. KAJANG/012345/26.") {
                FormField(vm.reportNumber, { vm.reportNumber = it }, "Report number", e["report_number"])
            }
            FormCard(if (vm.policeKind == "result") "Photo of the police result" else "Photo of the police report", "Clear, all pages readable. Only the admin sees it.") {
                PhotoAttachments(vm.photos, max = 1, onAdd = { vm.photos.addAll(it) }, onRemove = { vm.photos.remove(it); it.delete() }, prefix = "police")
                e["file"]?.let { ErrorText(it) }
            }
            FormCard("Note (optional)") {
                OutlinedTextField(value = vm.text, onValueChange = { vm.text = it }, label = { Text("Anything the admin should know") }, minLines = 2, modifier = Modifier.fillMaxWidth())
            }
            PrimaryButton("Upload", vm.form.loading, onClick = { vm.submit(onDone) })
            return@FormScreen
        }

        if (!vm.isResponse && !vm.isReturnProblem && !vm.isAnswer) {
            FormCard("What went wrong?") {
                DISPUTE_REASONS.forEach { (value, label) -> ChoiceRow(label, vm.reason == value) { vm.reason = value } }
                e["reason"]?.let { ErrorText(it) }
            }
        }

        val field = if (vm.isResponse) "response" else if (vm.isAnswer) "answer" else "description"
        val heading = when {
            vm.isAnswer -> "Your answer"
            vm.isReturnProblem -> "What is wrong with the returned item?"
            vm.isResponse -> "Your response"
            else -> "Describe the problem"
        }
        val hint = when {
            vm.isAnswer -> null
            vm.isReturnProblem -> "For example: a different item came back, the serial no. / IMEI does not match, it is damaged, or nothing arrived."
            vm.isResponse -> null
            else -> "Be specific: what you expected and what you received."
        }
        FormCard(heading, hint) {
            OutlinedTextField(
                value = vm.text, onValueChange = { vm.text = it },
                label = { Text(heading) },
                isError = e[field] != null, supportingText = e[field]?.let { { Text(it) } },
                minLines = 4, modifier = Modifier.fillMaxWidth(),
            )
        }

        FormCard("Evidence photos", "Optional, up to 5. The admin sees photos from both sides. If the item has a serial no. or IMEI, include a clear photo of it: the admin compares it with the number the seller recorded.") {
            PhotoAttachments(vm.photos, max = 5, onAdd = { vm.photos.addAll(it) }, onRemove = { vm.photos.remove(it); it.delete() }, prefix = "evidence")
            e.keys.firstOrNull { it.startsWith("evidence") }?.let { ErrorText(e[it]) }
        }

        PrimaryButton(
            when {
                vm.isAnswer -> "Send answer"
                vm.isReturnProblem -> "Send to admin"
                vm.isResponse -> "Send response"
                else -> "Submit dispute"
            },
            vm.form.loading, onClick = { vm.submit(onDone) },
        )
    }
}

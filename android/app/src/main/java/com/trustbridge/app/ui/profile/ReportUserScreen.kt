package com.trustbridge.app.ui.profile

import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Flag
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import com.trustbridge.app.ui.components.ChoiceRow
import com.trustbridge.app.ui.components.ResultCard
import com.trustbridge.app.ui.components.FormCard
import com.trustbridge.app.ui.components.FormScreen
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.ProfileRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.ui.auth.FormState
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.PhotoAttachments
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.theme.successColor
import kotlinx.coroutines.launch
import java.io.File

/** Must match the backend (UserReport::REASONS). */
val REPORT_REASONS = listOf(
    "scam" to "Scam or tried to cheat me",
    "fake_item" to "Fake or counterfeit item",
    "abusive" to "Rude, threatening or abusive",
    "no_show" to "Stopped responding / disappeared",
    "other" to "Something else",
)

class ReportUserViewModel(private val repo: ProfileRepository, private val userId: Long) : ViewModel() {
    val form = FormState()
    var reason by mutableStateOf<String?>(null)
    var description by mutableStateOf("")
    val photos = mutableStateListOf<File>()
    var sent by mutableStateOf<String?>(null)

    fun submit() {
        val errors = buildMap {
            if (reason == null) put("reason", "Choose a reason.")
            if (description.isBlank()) put("description", "Tell the admin what happened.")
        }
        if (errors.isNotEmpty()) { form.fieldErrors = errors; return }
        form.loading = true; form.error = null
        viewModelScope.launch {
            when (val r = repo.reportUser(userId, reason!!, description, photos.toList())) {
                is ApiResult.Success -> { sent = r.data; photos.forEach { it.delete() }; photos.clear() }
                is ApiResult.Error -> form.showError(r)
            }
            form.loading = false
        }
    }
}

/** Report a user to the admin (from their trust profile). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ReportUserScreen(vm: ReportUserViewModel, userName: String, onBack: () -> Unit) {
    FormScreen(
        title = "Report $userName",
        intro = "Reports go to the TrustBridge admin, never to the other user.",
        onBack = onBack,
    ) {
        val sent = vm.sent
        if (sent != null) {
            ResultCard(Icons.Filled.CheckCircle, successColor(), sent, "The admin may flag or suspend this user. Your report is not shown to them.") {
                PrimaryButton("Done", loading = false, onClick = onBack)
            }
            return@FormScreen
        }

        Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.secondaryContainer), shape = RoundedCornerShape(12.dp)) {
            Text(
                "Problem with a paid item? Use \"Report a problem\" on the deal instead, so the money stays held.",
                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSecondaryContainer,
                modifier = Modifier.padding(12.dp),
            )
        }
        ErrorText(vm.form.error)
        val e = vm.form.fieldErrors

        FormCard("Reason") {
            REPORT_REASONS.forEach { (value, label) -> ChoiceRow(label, vm.reason == value) { vm.reason = value } }
            e["reason"]?.let { ErrorText(it) }
        }

        FormCard("What happened?") {
            OutlinedTextField(
                vm.description, { if (it.length <= 2000) vm.description = it },
                label = { Text("Describe what happened") }, minLines = 4,
                isError = e["description"] != null, supportingText = e["description"]?.let { { Text(it) } },
                modifier = Modifier.fillMaxWidth(),
            )
        }

        FormCard("Photos", "Optional, up to 3 (e.g. screenshots of messages).") {
            PhotoAttachments(vm.photos, max = 3, onAdd = { vm.photos.addAll(it) }, onRemove = { vm.photos.remove(it); it.delete() }, prefix = "report")
        }

        PrimaryButton("Send report", vm.form.loading, onClick = vm::submit)
    }
}

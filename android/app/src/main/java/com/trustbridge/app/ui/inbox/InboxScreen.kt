package com.trustbridge.app.ui.inbox

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.ProfileRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.InboxMessageDto
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.ScreenHeader
import com.trustbridge.app.ui.deals.formatDateTime
import kotlinx.coroutines.launch

/** Loads the messages once, then tells the server they are read. The list keeps its bold rows for this visit. */
class InboxViewModel(private val profile: ProfileRepository) : ViewModel() {
    var messages by mutableStateOf<List<InboxMessageDto>>(emptyList())
    var loading by mutableStateOf(true)
    var error by mutableStateOf<String?>(null)

    private var loaded = false // true after the first load, so Back from a deal or a rotation does not reload

    fun load(force: Boolean = false) {
        if (loaded && !force) return
        loaded = true
        loading = true
        error = null
        viewModelScope.launch {
            when (val r = profile.inbox()) {
                is ApiResult.Success -> {
                    messages = r.data.data
                    profile.markInboxRead() // the rows above still show their old read state
                }
                is ApiResult.Error -> error = r.message
            }
            loading = false
        }
    }
}

/** Notifications list: one card, one row per message. Tapping a row opens the deal, Verify or Home. */
@Composable
fun InboxScreen(
    vm: InboxViewModel,
    onBack: () -> Unit,
    onOpenDeal: (Long) -> Unit,
    onOpenVerify: () -> Unit,
    onOpenHome: () -> Unit,
) {
    LaunchedEffect(Unit) { vm.load() }

    Scaffold(topBar = { ScreenHeader("Notifications", onBack) }) { padding ->
        Column(
            Modifier.padding(padding).fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            when {
                vm.loading -> Column(Modifier.fillMaxWidth().padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                    CircularProgressIndicator()
                }
                vm.error != null -> Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                    ErrorText(vm.error)
                    TextButton(shape = MaterialTheme.shapes.small, onClick = { vm.load(force = true) }) { Text("Try again") }
                }
                vm.messages.isEmpty() -> Text(
                    "No notifications yet. Updates about your deals show up here.",
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    modifier = Modifier.padding(vertical = 8.dp),
                )
                else -> OutlinedCard(Modifier.fillMaxWidth()) {
                    vm.messages.forEachIndexed { i, m ->
                        if (i > 0) HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
                        InboxRow(m) {
                            when (val t = inboxTarget(m)) {
                                is InboxTarget.Deal -> onOpenDeal(t.id)
                                InboxTarget.Verify -> onOpenVerify()
                                InboxTarget.Home -> onOpenHome()
                            }
                        }
                    }
                }
            }
        }
    }
}

/** One message: title (bold if unread), body, time. */
@Composable
private fun InboxRow(m: InboxMessageDto, onClick: () -> Unit) {
    Column(
        Modifier.fillMaxWidth().clickable(role = Role.Button, onClick = onClick).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(4.dp),
    ) {
        Text(
            m.title,
            style = MaterialTheme.typography.titleSmall,
            fontWeight = if (m.read) FontWeight.Normal else FontWeight.SemiBold,
        )
        Text(m.body, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(formatDateTime(m.createdAt), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

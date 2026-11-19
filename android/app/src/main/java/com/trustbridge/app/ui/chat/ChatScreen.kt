package com.trustbridge.app.ui.chat

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import coil3.compose.AsyncImage
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.ChatMessageDto
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.PhotoAttachments
import com.trustbridge.app.ui.components.ScreenHeader
import com.trustbridge.app.ui.deals.formatDateTime
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.io.File

/** Chat with the other party of a deal. New messages are fetched every few seconds while the screen is open. */
class ChatViewModel(private val deals: DealRepository, private val dealId: Long) : ViewModel() {
    var messages by mutableStateOf<List<ChatMessageDto>>(emptyList())
        private set
    var canSend by mutableStateOf(false)
        private set
    var text by mutableStateOf("")
    val photo = mutableStateListOf<File>()
    var sending by mutableStateOf(false)
        private set
    var error by mutableStateOf<String?>(null)

    /** Fetch messages newer than the last one shown, then tell the server they are read. */
    suspend fun refresh() {
        when (val r = deals.chatMessages(dealId, after = messages.lastOrNull()?.id ?: 0)) {
            is ApiResult.Success -> {
                val before = messages.size
                messages = mergeMessages(messages, r.data.data)
                canSend = r.data.canSend
                if (messages.size != before) deals.markChatRead(dealId)
            }
            is ApiResult.Error -> error = r.message
        }
    }

    fun send() {
        if (sending || (text.isBlank() && photo.isEmpty())) return
        sending = true; error = null
        viewModelScope.launch {
            when (val r = deals.sendChatMessage(dealId, text, photo.firstOrNull())) {
                is ApiResult.Success -> { text = ""; photo.forEach { it.delete() }; photo.clear(); messages = mergeMessages(messages, listOf(r.data)) }
                is ApiResult.Error -> error = r.message
            }
            sending = false
        }
    }
}

const val CHAT_POLL_SECONDS = 5L

@Composable
fun ChatScreen(vm: ChatViewModel, title: String, onBack: () -> Unit) {
    LaunchedEffect(Unit) {
        while (true) { vm.refresh(); delay(CHAT_POLL_SECONDS * 1000) } // stops when the screen closes
    }
    val list = rememberLazyListState()
    LaunchedEffect(vm.messages.size) { if (vm.messages.isNotEmpty()) list.animateScrollToItem(vm.messages.size - 1) }

    Column(Modifier.fillMaxSize().navigationBarsPadding().imePadding()) {
        ScreenHeader(title, onBack)
        Text(
            CHAT_SAFETY, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.padding(horizontal = 16.dp),
        )
        LazyColumn(Modifier.weight(1f).fillMaxWidth().padding(horizontal = 12.dp), state = list, verticalArrangement = Arrangement.spacedBy(6.dp)) {
            items(vm.messages, key = { it.id }) { m -> MessageBubble(m) }
        }
        ErrorText(vm.error)
        if (vm.canSend) {
            if (vm.photo.isNotEmpty() || vm.text.isEmpty()) {
                Box(Modifier.padding(horizontal = 12.dp)) {
                    PhotoAttachments(vm.photo, max = 1, onAdd = { vm.photo.addAll(it) }, onRemove = { vm.photo.remove(it); it.delete() }, prefix = "chat")
                }
            }
            Row(Modifier.fillMaxWidth().padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
                OutlinedTextField(
                    value = vm.text, onValueChange = { vm.text = it }, placeholder = { Text("Message") },
                    maxLines = 4, shape = MaterialTheme.shapes.small, modifier = Modifier.weight(1f),
                )
                IconButton(onClick = vm::send, enabled = !vm.sending) {
                    Icon(Icons.AutoMirrored.Filled.Send, "Send", tint = MaterialTheme.colorScheme.primary)
                }
            }
        } else {
            Text("This deal has ended, so the chat is closed.", style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(16.dp))
        }
    }
}

@Composable
private fun MessageBubble(m: ChatMessageDto) {
    if (m.from == "system") {
        Text(
            m.body.orEmpty(), style = MaterialTheme.typography.bodySmall, fontStyle = FontStyle.Italic,
            color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.fillMaxWidth().padding(vertical = 4.dp),
        )
        return
    }
    val mine = m.from == "me"
    Box(Modifier.fillMaxWidth(), contentAlignment = if (mine) Alignment.CenterEnd else Alignment.CenterStart) {
        Column(
            Modifier.widthIn(max = 300.dp).clip(RoundedCornerShape(12.dp))
                .background(if (mine) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.surfaceVariant)
                .padding(10.dp),
            verticalArrangement = Arrangement.spacedBy(4.dp),
        ) {
            if (!mine) m.senderName?.let { Text(it, style = MaterialTheme.typography.labelMedium) }
            m.photoUrl?.let { AsyncImage(it, "Photo", contentScale = ContentScale.Crop, modifier = Modifier.size(180.dp).clip(RoundedCornerShape(8.dp))) }
            m.body?.let { Text(it, style = MaterialTheme.typography.bodyMedium) }
            Text(formatDateTime(m.createdAt), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

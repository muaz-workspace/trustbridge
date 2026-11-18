package com.trustbridge.app.ui.profile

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
import androidx.compose.material.icons.filled.Verified
import androidx.compose.material.icons.filled.WarningAmber
import androidx.compose.material3.Card
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.material.icons.filled.CalendarMonth
import androidx.compose.material.icons.filled.Flag
import androidx.compose.material.icons.filled.Place
import androidx.compose.material.icons.filled.Star
import androidx.compose.material.icons.filled.StarBorder
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.OutlinedButton
import androidx.compose.ui.graphics.Color
import com.trustbridge.app.data.api.PublicReviewDto
import com.trustbridge.app.ui.components.StatusBarScrim
import com.trustbridge.app.ui.components.GradientHeader
import com.trustbridge.app.ui.components.HeaderBackRow
import com.trustbridge.app.ui.components.IconBubble
import com.trustbridge.app.ui.components.Pill
import com.trustbridge.app.ui.components.RingedAvatar
import com.trustbridge.app.ui.components.SectionTitle
import com.trustbridge.app.ui.theme.Teal
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.ProfileRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.PublicProfileDto
import com.trustbridge.app.ui.components.Avatar
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.deals.formatDateTime
import com.trustbridge.app.ui.theme.Danger
import com.trustbridge.app.ui.theme.Success
import com.trustbridge.app.ui.theme.Warning
import kotlinx.coroutines.launch

class PublicProfileViewModel(private val repo: ProfileRepository, private val userId: Long) : ViewModel() {
    var profile by mutableStateOf<PublicProfileDto?>(null)
    var error by mutableStateOf<String?>(null)

    fun load() = viewModelScope.launch {
        when (val r = repo.publicProfile(userId)) {
            is ApiResult.Success -> profile = r.data
            is ApiResult.Error -> error = r.message
        }
    }
}

/** A15 Public trust profile: what you want to know before trusting someone with your money. */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun PublicProfileScreen(vm: PublicProfileViewModel, onReport: (userId: Long, name: String) -> Unit, onBack: () -> Unit) {
    LaunchedEffect(Unit) { vm.load() }

    val scroll = rememberScrollState()
    Scaffold(contentWindowInsets = WindowInsets(0)) { padding ->
        Column(Modifier.padding(padding).fillMaxSize().verticalScroll(scroll)) {
            val p = vm.profile
            if (p == null) {
                GradientHeader { HeaderBackRow("Trust profile", onBack) }
                Box(Modifier.fillMaxWidth().padding(24.dp), contentAlignment = Alignment.Center) {
                    if (vm.error != null) ErrorText(vm.error) else CircularProgressIndicator()
                }
                return@Column
            }

            // ---- Header: photo, name, verified, rating, member since ----
            GradientHeader(bottomPadding = 64) {
                HeaderBackRow(if (p.isMe) "How others see me" else "Trust profile", onBack)
                Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                    RingedAvatar(p.name, p.avatarUrl)
                    Spacer(Modifier.height(12.dp))
                    Text(p.name, color = Color.White, style = MaterialTheme.typography.headlineSmall, textAlign = TextAlign.Center)
                    Spacer(Modifier.height(10.dp))
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp, Alignment.CenterHorizontally), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        if (p.isVerified) Pill("Verified identity", Icons.Filled.Verified) else Pill("Not verified", Icons.Filled.WarningAmber)
                        val avg = p.rating.average
                        Pill(if (avg == null) "New member" else "%.1f (%d)".format(avg, p.rating.count), Icons.Filled.Star)
                        p.area?.let { Pill("$it (GPS)", Icons.Filled.Place) } // detected by GPS, not typed
                        p.memberSince?.let { Pill("Since ${formatDateTime(it).substringBefore(",").substringAfter(" ")}", Icons.Filled.CalendarMonth) }
                    }
                }
            }

            // ---- Track record, pulled up over the header ----
            Card(
                elevation = CardDefaults.cardElevation(defaultElevation = 6.dp),
                modifier = Modifier.padding(horizontal = 16.dp).offset(y = (-40).dp).fillMaxWidth(),
            ) {
                Row(Modifier.padding(vertical = 16.dp)) {
                    Stat("${p.dealsCompleted}", "Completed", Modifier.weight(1f), Success)
                    Stat("${p.dealsAsSeller}", "Sold", Modifier.weight(1f), Teal)
                    Stat("${p.disputes}", if (p.disputes == 1) "Dispute" else "Disputes", Modifier.weight(1f),
                        if (p.disputes > 0) Danger else MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }

            Column(
                Modifier.padding(horizontal = 16.dp).offset(y = (-24).dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (p.isFlagged) {
                    Card(colors = CardDefaults.cardColors(containerColor = Danger.copy(alpha = 0.08f))) {
                        Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                            IconBubble(Icons.Filled.WarningAmber, Danger)
                            Spacer(Modifier.width(12.dp))
                            Column {
                                Text("Flagged by admin", color = Danger, style = MaterialTheme.typography.titleSmall)
                                Text("Reported for suspicious behaviour. Trade with extra care.", style = MaterialTheme.typography.bodyMedium)
                            }
                        }
                    }
                }

                // ---- Reviews ----
                SectionTitle("Reviews", count = p.rating.count)
                if (p.reviews.isEmpty()) {
                    Card(Modifier.fillMaxWidth()) {
                        Column(Modifier.fillMaxWidth().padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                            IconBubble(Icons.Filled.Star, Warning, size = 56)
                            Spacer(Modifier.height(8.dp))
                            Text("No reviews yet", style = MaterialTheme.typography.titleSmall)
                            Text("Reviews appear after a finished deal.", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                }
                p.reviews.forEach { r -> ReviewCard(r) }

                if (!p.isMe) {
                    OutlinedButton(
                        onClick = { onReport(p.id, p.name) },
                        border = BorderStroke(1.dp, Danger.copy(alpha = 0.5f)),
                        modifier = Modifier.fillMaxWidth(),
                    ) {
                        Icon(Icons.Filled.Flag, null, tint = Danger, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Report this user", color = Danger)
                    }
                }
                Spacer(Modifier.navigationBarsPadding())
            }
        }
        StatusBarScrim(scroll)
    }
}

/** One review: who wrote it (as buyer / seller), when, stars and comment. */
@Composable
private fun ReviewCard(r: PublicReviewDto) {
    Card(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Avatar(r.from, null, size = 36)
                Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) {
                    Text(r.from, style = MaterialTheme.typography.titleSmall)
                    Text("as ${r.`as`} · ${formatDateTime(r.at).substringBefore(",")}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                Row {
                    repeat(5) { i ->
                        Icon(if (i < r.rating) Icons.Filled.Star else Icons.Filled.StarBorder, null, tint = Warning, modifier = Modifier.size(18.dp))
                    }
                }
            }
            r.comment?.takeIf { it.isNotBlank() }?.let { Text("\u201C$it\u201D", style = MaterialTheme.typography.bodyMedium) }
        }
    }
}

@Composable
fun Stat(value: String, label: String, modifier: Modifier = Modifier, color: Color = MaterialTheme.colorScheme.onSurface) {
    Column(modifier, horizontalAlignment = Alignment.CenterHorizontally) {
        Text(value, style = MaterialTheme.typography.headlineMedium, fontWeight = FontWeight.Bold, color = color)
        Text(label, style = MaterialTheme.typography.labelMedium, textAlign = TextAlign.Center, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

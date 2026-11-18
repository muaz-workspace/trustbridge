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
import com.trustbridge.app.ui.components.SectionTitle
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.ScreenHeader
import com.trustbridge.app.ui.components.StatusTag
import com.trustbridge.app.ui.theme.tealText
import com.trustbridge.app.ui.theme.warningColor
import com.trustbridge.app.ui.theme.dangerColor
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
            ScreenHeader(if (p?.isMe == true) "How others see me" else "Trust profile", onBack)
            if (p == null) {
                Box(Modifier.fillMaxWidth().padding(24.dp), contentAlignment = Alignment.Center) {
                    if (vm.error != null) ErrorText(vm.error) else CircularProgressIndicator()
                }
                return@Column
            }

            Column(Modifier.padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                // ---- Photo, name, verified, rating, area, member since ----
                Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                    Avatar(p.name, p.avatarUrl, size = 88)
                    Spacer(Modifier.height(12.dp))
                    Text(p.name, style = MaterialTheme.typography.headlineSmall, textAlign = TextAlign.Center)
                    Spacer(Modifier.height(8.dp))
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp, Alignment.CenterHorizontally), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        if (p.isVerified) StatusTag("Verified identity", tealText()) else StatusTag("Not verified", warningColor())
                        val avg = p.rating.average
                        StatusTag(if (avg == null) "New member" else "%.1f (%d)".format(avg, p.rating.count), MaterialTheme.colorScheme.onSurfaceVariant)
                        p.area?.let { StatusTag("$it (GPS)", MaterialTheme.colorScheme.onSurfaceVariant) } // detected by GPS, not typed
                        p.memberSince?.let { StatusTag("Since ${formatDateTime(it).substringBefore(",").substringAfter(" ")}", MaterialTheme.colorScheme.onSurfaceVariant) }
                    }
                }

                // ---- Track record ----
                OutlinedCard(Modifier.fillMaxWidth()) {
                    Row(Modifier.padding(vertical = 16.dp)) {
                        Stat("${p.dealsCompleted}", "Completed", Modifier.weight(1f))
                        Stat("${p.dealsAsSeller}", "Sold", Modifier.weight(1f))
                        Stat("${p.disputes}", if (p.disputes == 1) "Dispute" else "Disputes", Modifier.weight(1f),
                            if (p.disputes > 0) dangerColor() else MaterialTheme.colorScheme.onSurface)
                    }
                }

                if (p.isFlagged) {
                    OutlinedCard(Modifier.fillMaxWidth()) {
                        Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                            Icon(Icons.Filled.WarningAmber, null, tint = dangerColor())
                            Spacer(Modifier.width(12.dp))
                            Column {
                                Text("Flagged by admin", color = dangerColor(), style = MaterialTheme.typography.titleSmall)
                                Text("Reported for suspicious behaviour. Trade with extra care.", style = MaterialTheme.typography.bodyMedium)
                            }
                        }
                    }
                }

                // ---- Reviews ----
                SectionTitle("Reviews", count = p.rating.count)
                if (p.reviews.isEmpty()) {
                    OutlinedCard(Modifier.fillMaxWidth()) {
                        Column(Modifier.fillMaxWidth().padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                            Text("No reviews yet", style = MaterialTheme.typography.titleSmall)
                            Text("Reviews appear after a finished deal.", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                }
                p.reviews.forEach { r -> ReviewCard(r) }

                if (!p.isMe) {
                    OutlinedButton(
                        onClick = { onReport(p.id, p.name) },
                        shape = MaterialTheme.shapes.small,
                        border = BorderStroke(1.dp, dangerColor().copy(alpha = 0.5f)),
                        modifier = Modifier.fillMaxWidth(),
                    ) {
                        Icon(Icons.Filled.Flag, null, tint = dangerColor(), modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Report this user", color = dangerColor())
                    }
                }
                Spacer(Modifier.navigationBarsPadding())
            }
        }
    }
}

/** One review: who wrote it (as buyer / seller), when, stars and comment. */
@Composable
private fun ReviewCard(r: PublicReviewDto) {
    OutlinedCard(Modifier.fillMaxWidth()) {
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
                        Icon(if (i < r.rating) Icons.Filled.Star else Icons.Filled.StarBorder, null, tint = warningColor(), modifier = Modifier.size(18.dp))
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

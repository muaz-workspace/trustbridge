package com.trustbridge.app.ui.home

import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AddCircle
import androidx.compose.material.icons.filled.Block
import androidx.compose.material.icons.filled.HourglassTop
import androidx.compose.material.icons.filled.Inventory2
import androidx.compose.material.icons.filled.QrCodeScanner
import androidx.compose.material.icons.filled.Timer
import androidx.compose.material.icons.filled.Verified
import androidx.compose.material.icons.filled.WarningAmber
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SegmentedButton
import androidx.compose.material3.SegmentedButtonDefaults
import androidx.compose.material3.SingleChoiceSegmentedButtonRow
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.layout
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LifecycleResumeEffect
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.AuthRepository
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.ProfileRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.data.api.SummaryDto
import com.trustbridge.app.data.api.UserDto
import com.trustbridge.app.ui.components.Avatar
import com.trustbridge.app.ui.components.BrandLogo
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.GradientHeader
import com.trustbridge.app.ui.components.HeaderStat
import com.trustbridge.app.ui.components.IconBubble
import com.trustbridge.app.ui.components.Pill
import com.trustbridge.app.ui.components.SectionTitle
import com.trustbridge.app.ui.components.StatusBarScrim
import com.trustbridge.app.ui.deals.DealCard
import com.trustbridge.app.ui.deals.DealThumbnail
import com.trustbridge.app.ui.deals.formatPrice
import com.trustbridge.app.ui.deals.formatRemaining
import com.trustbridge.app.ui.deals.rememberNow
import com.trustbridge.app.ui.theme.Blue
import com.trustbridge.app.ui.theme.Danger
import com.trustbridge.app.ui.theme.Success
import com.trustbridge.app.ui.theme.Teal
import com.trustbridge.app.ui.theme.Warning
import kotlinx.coroutines.launch
import java.time.Duration
import java.time.LocalTime

class HomeViewModel(
    private val auth: AuthRepository,
    private val deals: DealRepository,
    private val profile: ProfileRepository,
) : ViewModel() {
    var user by mutableStateOf<UserDto?>(null)
    var summary by mutableStateOf<SummaryDto?>(null) // money held / waiting / paid out (header numbers)
    var myDeals by mutableStateOf<List<DealDto>>(emptyList())
    var tab by mutableStateOf(0) // 0 = all, 1 = buying, 2 = selling
    var actions by mutableStateOf<List<ActionItem>>(emptyList()) // "Needs your action" (ActionItems.kt)
    var loading by mutableStateOf(false)
    var pulling by mutableStateOf(false) // user pulled down to refresh (shows the spinner at the top)
    var error by mutableStateOf<String?>(null)

    /** Reload the profile (verification / account status can change while the app is open). */
    fun refresh(onSessionExpired: () -> Unit, pulled: Boolean = false) {
        loading = true
        pulling = pulled
        viewModelScope.launch {
            when (val result = auth.me()) {
                is ApiResult.Success -> {
                    user = result.data; error = null
                    summary = (profile.summary() as? ApiResult.Success)?.data
                    loadDeals().join()
                }
                is ApiResult.Error -> if (result.code == 401) onSessionExpired() else error = result.message
            }
            loading = false
            pulling = false
        }
    }

    fun loadDeals() = viewModelScope.launch {
        val role = when (tab) { 1 -> "buyer"; 2 -> "seller"; else -> null }
        when (val r = deals.myDeals(role)) {
            is ApiResult.Success -> myDeals = r.data
            is ApiResult.Error -> { error = r.message; return@launch }
        }
        // "Needs your action" always looks at ALL my deals, whichever tab is open.
        val all = if (role == null) myDeals else (deals.myDeals(null) as? ApiResult.Success)?.data ?: return@launch
        actions = actionItems(all)
    }
}

/** A3 Home: branded header (greeting + money summary), Create / Join, "Needs your action", and my deals. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun HomeScreen(
    vm: HomeViewModel,
    onLoggedOut: () -> Unit,
    onVerifyClick: () -> Unit,
    onCreateDeal: () -> Unit,
    onJoinDeal: () -> Unit,
    onProfileClick: () -> Unit,
    onDealClick: (DealDto) -> Unit,
) {
    // Reload every time Home is shown again (e.g. after paying or shipping on Deal Detail).
    LifecycleResumeEffect(Unit) {
        vm.refresh(onSessionExpired = onLoggedOut)
        onPauseOrDispose { }
    }

    // Android 13+: ask once to show notifications (payment received, shipped, dispute, ...).
    val askNotifications = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { }
    val context = LocalContext.current
    LaunchedEffect(Unit) {
        if (Build.VERSION.SDK_INT >= 33 &&
            ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED
        ) askNotifications.launch(Manifest.permission.POST_NOTIFICATIONS)
    }

    // No top bar: the gradient header is the top of the screen (it draws behind the status bar).
    val scroll = rememberScrollState()
    Scaffold(contentWindowInsets = androidx.compose.foundation.layout.WindowInsets(0)) { padding ->
        PullToRefreshBox(
            isRefreshing = vm.pulling,
            onRefresh = { vm.refresh(onLoggedOut, pulled = true) },
            modifier = Modifier.padding(padding).fillMaxSize(),
        ) {
            Column(Modifier.fillMaxSize().verticalScroll(scroll)) {
                val user = vm.user
                if (user == null) {
                    GradientHeader { HeaderTop(null, onProfileClick) }
                    Column(Modifier.fillMaxWidth().padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                        if (vm.loading) CircularProgressIndicator()
                        else {
                            ErrorText(vm.error)
                            TextButton(onClick = { vm.refresh(onLoggedOut) }) { Text("Try again") }
                        }
                    }
                    return@Column
                }

                // ---- Header ----
                GradientHeader(bottomPadding = 60) {
                    HeaderTop(user, onProfileClick)
                    Spacer(Modifier.height(14.dp))
                    StatusPill(user)
                    vm.summary?.let { s ->
                        Spacer(Modifier.height(16.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            HeaderStat(formatPrice(s.heldForMyPurchases), "In escrow", Modifier.weight(1f))
                            HeaderStat(formatPrice(s.waitingToBePaidToMe), "Coming to you", Modifier.weight(1f))
                            HeaderStat("${s.completed}", "Completed", Modifier.weight(0.7f))
                        }
                    }
                }

                // ---- Create / Join tiles, pulled up so they overlap the header ----
                val canTrade = user.isVerified && !user.isSuspended // the server checks this too
                Row(
                    Modifier.padding(horizontal = 16.dp).pullUp(40),
                    horizontalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    ActionTile(Icons.Filled.AddCircle, Blue, "Create deal", "Buy or sell safely", canTrade, onCreateDeal, Modifier.weight(1f))
                    ActionTile(Icons.Filled.QrCodeScanner, Teal, "Join deal", "Code, link or QR", canTrade, onJoinDeal, Modifier.weight(1f))
                }

                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                    StatusBanner(user, onVerifyClick) // only when there is something to tell

                    // ---- Needs your action ----
                    if (vm.actions.isNotEmpty()) {
                        SectionTitle("Needs your action", count = vm.actions.size)
                        val now = rememberNow()
                        vm.actions.forEach { ActionRow(it, now, onDealClick) }
                        Spacer(Modifier.height(4.dp))
                    }

                    // ---- My deals ----
                    SectionTitle("My deals")
                    val labels = listOf("All", "Buying", "Selling")
                    SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                        labels.forEachIndexed { i, label ->
                            SegmentedButton(
                                selected = vm.tab == i,
                                onClick = { vm.tab = i; vm.loadDeals() },
                                shape = SegmentedButtonDefaults.itemShape(i, labels.size),
                            ) { Text(label) }
                        }
                    }
                    if (vm.myDeals.isEmpty()) EmptyDeals(canTrade)
                    vm.myDeals.forEach { deal -> DealCard(deal, onClick = { onDealClick(deal) }) }
                    ErrorText(vm.error)
                    Spacer(Modifier.height(16.dp))
                }
            }
        }
        StatusBarScrim(scroll)
    }
}

/** Logo + "Good morning, Siti" + profile photo (tap = Profile). */
@Composable
private fun HeaderTop(user: UserDto?, onProfileClick: () -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        BrandLogo(40)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(greeting(), color = Color.White.copy(alpha = 0.8f), style = MaterialTheme.typography.bodyMedium)
            Text(
                user?.name?.substringBefore(' ') ?: "TrustBridge",
                color = Color.White, style = MaterialTheme.typography.headlineSmall, maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
        }
        Box(Modifier.clickable(onClick = onProfileClick)) {
            Avatar(user?.name ?: "?", user?.avatarUrl, size = 44)
        }
    }
}

private fun greeting(): String = when (LocalTime.now().hour) {
    in 5..11 -> "Good morning,"
    in 12..18 -> "Good afternoon,"
    else -> "Good evening,"
}

@Composable
private fun StatusPill(user: UserDto) {
    when {
        user.isSuspended -> Pill("Account suspended", Icons.Filled.Block)
        user.verificationStatus == "verified" -> Pill(if (user.accountStatus == "flagged") "Verified · flagged" else "Verified member", Icons.Filled.Verified)
        user.verificationStatus == "pending" -> Pill("Verification under review", Icons.Filled.HourglassTop)
        else -> Pill("Not verified yet", Icons.Filled.WarningAmber)
    }
}

/** Big white tile with a coloured icon. Greyed out until the user is verified. */
@Composable
private fun ActionTile(icon: ImageVector, tint: Color, title: String, subtitle: String, enabled: Boolean, onClick: () -> Unit, modifier: Modifier) {
    Card(
        onClick = onClick,
        enabled = enabled,
        elevation = CardDefaults.cardElevation(defaultElevation = 6.dp),
        colors = CardDefaults.cardColors(disabledContainerColor = MaterialTheme.colorScheme.surfaceContainerHighest),
        modifier = modifier.alpha(if (enabled) 1f else 0.55f),
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            IconBubble(icon, tint, size = 44)
            Column {
                Text(title, style = MaterialTheme.typography.titleMedium)
                Text(subtitle, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
    }
}

/** One deal waiting for me: coloured bar on the left (amber = less than a day left). */
@Composable
private fun ActionRow(item: ActionItem, now: java.time.Instant, onDealClick: (DealDto) -> Unit) {
    val left = item.deadline?.let { Duration.between(now, it) }
    val accent = when {
        left != null && left.toHours() < 24 -> Warning
        item.button == "Rate" -> Teal
        else -> Blue
    }
    Card(onClick = { onDealClick(item.deal) }, modifier = Modifier.fillMaxWidth()) {
        Row(Modifier.height(androidx.compose.foundation.layout.IntrinsicSize.Min), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.width(5.dp).fillMaxHeight().background(accent))
            Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
                DealThumbnail(item.deal, size = 52)
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    Text(item.deal.title, style = MaterialTheme.typography.titleSmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(item.title, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    if (left != null) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Icon(Icons.Filled.Timer, null, tint = accent, modifier = Modifier.padding(end = 4.dp).height(14.dp))
                            Text(formatRemaining(left) + " left", style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold, color = accent)
                        }
                    }
                }
                Spacer(Modifier.width(8.dp))
                FilledTonalButton(onClick = { onDealClick(item.deal) }, contentPadding = PaddingValues(horizontal = 14.dp)) { Text(item.button) }
            }
        }
    }
}

@Composable
private fun EmptyDeals(canTrade: Boolean) {
    Column(
        Modifier.fillMaxWidth().padding(vertical = 24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        IconBubble(Icons.Filled.Inventory2, MaterialTheme.colorScheme.primary, size = 64)
        Text("No deals here yet", style = MaterialTheme.typography.titleMedium)
        Text(
            if (canTrade) "Create one, or join with a code from the other person." else "Verify your identity to start trading.",
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
    }
}

/** Coloured card that tells the user what to do (hidden for a normal verified, active account). */
@Composable
private fun StatusBanner(user: UserDto, onVerifyClick: () -> Unit) {
    val banner = when {
        user.isSuspended -> Banner(Icons.Filled.Block, Danger, "Account suspended",
            "You can view your deals, but you cannot create, join or pay. Contact TrustBridge support.")
        user.verificationStatus == "verified" && user.accountStatus == "flagged" -> Banner(Icons.Filled.WarningAmber, Warning, "Account flagged",
            "Your account is flagged by an admin. Others see a warning on your deals.")
        user.verificationStatus == "verified" -> return
        user.verificationStatus == "pending" -> Banner(Icons.Filled.HourglassTop, Warning, "Verification under review",
            "An admin is checking your IC and face video. This usually takes a short while.")
        user.verificationStatus == "rejected" -> Banner(Icons.Filled.WarningAmber, Danger, "Verification rejected",
            "Please check the reason and submit again.")
        else -> Banner(Icons.Filled.Verified, Success, "Verify your identity",
            "Verify your IC and a short face video to start creating and joining deals. It takes about 2 minutes.")
    }

    Card(
        colors = CardDefaults.cardColors(containerColor = banner.color.copy(alpha = 0.10f)),
        modifier = Modifier.fillMaxWidth(),
    ) {
        Row(Modifier.padding(16.dp), verticalAlignment = Alignment.Top) {
            IconBubble(banner.icon, banner.color)
            Spacer(Modifier.width(12.dp))
            Column {
                Text(banner.title, style = MaterialTheme.typography.titleMedium, color = banner.color)
                Text(banner.text, style = MaterialTheme.typography.bodyMedium)
                // Link to A4 for everyone who is not verified yet
                val action = when (user.verificationStatus) {
                    "unverified" -> "Verify now"
                    "rejected" -> "See reason and submit again"
                    "pending" -> "View status"
                    else -> null
                }
                if (action != null && !user.isSuspended) {
                    TextButton(onClick = onVerifyClick, contentPadding = PaddingValues(0.dp)) { Text(action) }
                }
            }
        }
    }
}

private data class Banner(val icon: ImageVector, val color: Color, val title: String, val text: String)

/** Moves this element [dp] up over the element above it, and takes [dp] less space (no gap left below). */
private fun Modifier.pullUp(dp: Int) = layout { measurable, constraints ->
    val placeable = measurable.measure(constraints)
    val shift = dp.dp.roundToPx()
    layout(placeable.width, (placeable.height - shift).coerceAtLeast(0)) { placeable.place(0, -shift) }
}

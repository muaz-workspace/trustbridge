package com.trustbridge.app.ui.home

import androidx.compose.foundation.layout.size
import androidx.compose.ui.semantics.Role
import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Block
import androidx.compose.material.icons.filled.HourglassTop
import androidx.compose.material.icons.filled.Verified
import androidx.compose.material.icons.filled.WarningAmber
import androidx.compose.foundation.BorderStroke
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SegmentedButton
import androidx.compose.material3.SegmentedButtonDefaults
import androidx.compose.material3.SingleChoiceSegmentedButtonRow
import androidx.compose.material3.Surface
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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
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
import com.trustbridge.app.ui.components.BrandMark
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.MoneyPath
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.components.SectionTitle
import com.trustbridge.app.ui.components.StatusTag
import com.trustbridge.app.ui.components.homeMoneyStages
import com.trustbridge.app.ui.deals.DealCard
import com.trustbridge.app.ui.deals.DealThumbnail
import com.trustbridge.app.ui.deals.formatRemaining
import com.trustbridge.app.ui.deals.rememberNow
import com.trustbridge.app.ui.theme.Danger
import com.trustbridge.app.ui.theme.Success
import com.trustbridge.app.ui.theme.Warning
import com.trustbridge.app.ui.theme.dangerColor
import com.trustbridge.app.ui.theme.warningColor
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.IconButton
import com.trustbridge.app.ui.inbox.badgeText
import com.trustbridge.app.ui.theme.tealText
import kotlinx.coroutines.launch
import java.time.Duration

class HomeViewModel(
    private val auth: AuthRepository,
    private val deals: DealRepository,
    private val profile: ProfileRepository,
) : ViewModel() {
    var user by mutableStateOf<UserDto?>(null)
    var summary by mutableStateOf<SummaryDto?>(null) // money held / waiting / paid out (Your money card)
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

/**
 * Create is the one filled button only when the user can trade and nothing is waiting for them
 * (the action list has its own filled button; before verification the banner's Verify button is the filled one).
 */
fun createIsPrimary(actionCount: Int, canTrade: Boolean): Boolean = canTrade && actionCount == 0

/**
 * Home: top row (logo, profile photo), name + Verified tag, "Needs your action", "Your money" (money path),
 * Create / Join, and my deals. Flat cards on the page background, no gradient.
 */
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
    onInboxClick: () -> Unit,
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

    Scaffold(contentWindowInsets = WindowInsets(0)) { padding ->
        PullToRefreshBox(
            isRefreshing = vm.pulling,
            onRefresh = { vm.refresh(onLoggedOut, pulled = true) },
            modifier = Modifier.padding(padding).fillMaxSize(),
        ) {
            Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).statusBarsPadding()) {
                val user = vm.user
                HomeTopRow(user, vm.summary?.unreadNotifications ?: 0, onInboxClick, onProfileClick)
                if (user == null) {
                    Column(Modifier.fillMaxWidth().padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                        if (vm.loading) CircularProgressIndicator()
                        else {
                            ErrorText(vm.error)
                            TextButton(shape = MaterialTheme.shapes.small, onClick = { vm.refresh(onLoggedOut) }) { Text("Try again") }
                        }
                    }
                    return@Column
                }

                val canTrade = user.isVerified && !user.isSuspended // the server checks this too
                Column(Modifier.padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
                    // ---- Name + Verified tag, or the banner that says what to do ----
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(user.name, style = MaterialTheme.typography.headlineSmall, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                        if (user.verificationStatus == "verified") {
                            Spacer(Modifier.width(8.dp))
                            StatusTag("Verified", tealText())
                        }
                    }
                    StatusBanner(user, filledAction = !canTrade, onVerifyClick) // only when there is something to tell

                    // ---- Needs your action ----
                    if (vm.actions.isNotEmpty()) {
                        SectionTitle("Needs your action", count = vm.actions.size)
                        val now = rememberNow()
                        OutlinedCard(Modifier.fillMaxWidth()) {
                            vm.actions.forEachIndexed { i, item ->
                                if (i > 0) HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
                                ActionRow(item, now, filled = i == 0, onDealClick)
                            }
                        }
                    }

                    // ---- Your money ----
                    vm.summary?.let { s ->
                        SectionTitle("Your money")
                        OutlinedCard(Modifier.fillMaxWidth()) {
                            MoneyPath(homeMoneyStages(s), Modifier.padding(16.dp))
                        }
                    }

                    // ---- Create / Join ----
                    Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                        if (createIsPrimary(vm.actions.size, canTrade)) {
                            PrimaryButton("Create deal", loading = false, onClick = onCreateDeal, modifier = Modifier.weight(1f), enabled = canTrade)
                        } else {
                            HomeOutlinedButton("Create deal", onCreateDeal, canTrade, Modifier.weight(1f).height(48.dp))
                        }
                        HomeOutlinedButton("Join deal", onJoinDeal, canTrade, Modifier.weight(1f).height(48.dp))
                    }

                    // ---- My deals ----
                    SectionTitle("My deals")
                    val labels = listOf("All", "Buying", "Selling")
                    SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                        labels.forEachIndexed { i, label ->
                            SegmentedButton(
                                selected = vm.tab == i,
                                onClick = { vm.tab = i; vm.loadDeals() },
                                shape = SegmentedButtonDefaults.itemShape(i, labels.size, baseShape = MaterialTheme.shapes.small),
                            ) { Text(label) }
                        }
                    }
                    if (vm.myDeals.isEmpty()) EmptyDeals(canTrade)
                    else OutlinedCard(Modifier.fillMaxWidth()) {
                        vm.myDeals.forEachIndexed { i, deal ->
                            if (i > 0) HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
                            DealCard(deal, onClick = { onDealClick(deal) })
                        }
                    }
                    ErrorText(vm.error)
                    Spacer(Modifier.height(8.dp))
                }
            }
        }
    }
}

/** Logo mark + "TrustBridge" on the left, profile photo on the right (tap = Profile). */
@Composable
private fun HomeTopRow(user: UserDto?, unread: Int, onInboxClick: () -> Unit, onProfileClick: () -> Unit) {
    Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp), verticalAlignment = Alignment.CenterVertically) {
        BrandMark(32)
        Spacer(Modifier.width(10.dp))
        Text("TrustBridge", style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
        // Bell with the unread count (hidden when 0)
        IconButton(onClick = onInboxClick, modifier = Modifier.size(48.dp)) {
            BadgedBox(badge = { badgeText(unread)?.let { Badge { Text(it) } } }) {
                // Screen readers also hear how many messages are unread
                Icon(Icons.Outlined.Notifications, contentDescription = if (unread > 0) "Notifications, $unread unread" else "Notifications")
            }
        }
        // 48dp touch area around the 40dp photo
        Box(
            Modifier.size(48.dp).clickable(role = Role.Button, onClickLabel = "Profile", onClick = onProfileClick),
            contentAlignment = Alignment.Center,
        ) {
            Avatar(user?.name ?: "?", user?.avatarUrl, size = 40)
        }
    }
}

/** One deal waiting for me: photo, title, what to do, countdown, and a button (filled only on the first row). */
@Composable
private fun ActionRow(item: ActionItem, now: java.time.Instant, filled: Boolean, onDealClick: (DealDto) -> Unit) {
    val left = item.deadline?.let { Duration.between(now, it) }
    val urgent = left != null && left.toHours() < 24
    val amber = warningColor()
    Row(
        Modifier.fillMaxWidth().clickable { onDealClick(item.deal) }.padding(12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        DealThumbnail(item.deal, size = 48, corner = 8)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(item.deal.title, style = MaterialTheme.typography.titleSmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(item.title, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 2)
            if (left != null) {
                Text(
                    formatRemaining(left) + " left",
                    style = MaterialTheme.typography.labelMedium,
                    fontWeight = FontWeight.SemiBold,
                    color = if (urgent) amber else MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
        Spacer(Modifier.width(8.dp))
        val padding = PaddingValues(horizontal = 14.dp)
        if (filled) {
            Button(onClick = { onDealClick(item.deal) }, shape = MaterialTheme.shapes.small, contentPadding = padding) { Text(item.button) }
        } else {
            HomeOutlinedButton(item.button, { onDealClick(item.deal) }, true, contentPadding = padding)
        }
    }
}

/** Outlined button used on Home: card colour inside, blue text, grey 1dp outline. */
@Composable
private fun HomeOutlinedButton(
    text: String,
    onClick: () -> Unit,
    enabled: Boolean,
    modifier: Modifier = Modifier,
    contentPadding: PaddingValues = ButtonDefaults.ContentPadding,
) {
    OutlinedButton(
        onClick = onClick,
        enabled = enabled,
        shape = MaterialTheme.shapes.small,
        colors = ButtonDefaults.outlinedButtonColors(
            containerColor = MaterialTheme.colorScheme.surfaceContainerHighest,
            contentColor = MaterialTheme.colorScheme.primary,
        ),
        border = BorderStroke(1.dp, MaterialTheme.colorScheme.outline),
        modifier = modifier,
        contentPadding = contentPadding,
    ) { Text(text) }
}

@Composable
private fun EmptyDeals(canTrade: Boolean) {
    Column(
        Modifier.fillMaxWidth().padding(vertical = 24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        Text("No deals here yet", style = MaterialTheme.typography.titleMedium)
        Text(
            if (canTrade) "Create one, or join with a code from the other person." else "Verify your identity to start trading.",
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
    }
}

/** Flat tinted box that tells the user what to do (hidden for a normal verified, active account). */
@Composable
private fun StatusBanner(user: UserDto, filledAction: Boolean, onVerifyClick: () -> Unit) {
    val banner = when {
        user.isSuspended -> Banner(Icons.Filled.Block, dangerColor(), "Account suspended",
            "You can view your deals, but you cannot create, join or pay. Contact TrustBridge support.")
        user.verificationStatus == "verified" && user.accountStatus == "flagged" -> Banner(Icons.Filled.WarningAmber, warningColor(), "Account flagged",
            "Your account is flagged by an admin. Others see a warning on your deals.")
        user.verificationStatus == "verified" -> return
        user.verificationStatus == "pending" -> Banner(Icons.Filled.HourglassTop, warningColor(), "Verification under review",
            "An admin is checking your IC and face video. This usually takes a short while.")
        user.verificationStatus == "rejected" -> Banner(Icons.Filled.WarningAmber, dangerColor(), "Verification rejected",
            "Please check the reason and submit again.")
        else -> Banner(Icons.Outlined.Info, warningColor(), "Verify your identity",
            "Verify your IC and a short face video to start creating and joining deals. It takes about 2 minutes.")
    }

    Surface(
        shape = MaterialTheme.shapes.medium,
        color = banner.color.copy(alpha = 0.10f),
        modifier = Modifier.fillMaxWidth(),
    ) {
        Row(Modifier.padding(16.dp), verticalAlignment = Alignment.Top) {
            Icon(banner.icon, null, tint = banner.color)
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
                    // The next step for someone who cannot trade yet: filled button (the one main action of this screen).
                    if (filledAction) {
                        Spacer(Modifier.height(12.dp))
                        PrimaryButton(action, loading = false, onClick = onVerifyClick)
                    } else {
                        TextButton(shape = MaterialTheme.shapes.small, onClick = onVerifyClick, contentPadding = PaddingValues(0.dp)) { Text(action) }
                    }
                }
            }
        }
    }
}

private data class Banner(val icon: ImageVector, val color: Color, val title: String, val text: String)

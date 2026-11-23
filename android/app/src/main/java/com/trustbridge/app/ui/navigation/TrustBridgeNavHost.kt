package com.trustbridge.app.ui.navigation

import androidx.compose.animation.EnterTransition
import androidx.compose.animation.ExitTransition
import androidx.activity.ComponentActivity
import androidx.activity.compose.LocalActivity
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.ui.platform.LocalContext
import androidx.core.util.Consumer
import android.content.Intent
import androidx.navigation.navDeepLink
import androidx.navigation.NavType
import androidx.navigation.navArgument
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.statusBars
import androidx.compose.foundation.layout.windowInsetsTopHeight
import androidx.compose.material3.MaterialTheme
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Modifier
import com.trustbridge.app.ui.location.LocationGate
import com.trustbridge.app.ui.location.LocationSession
import kotlinx.coroutines.launch
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.runtime.saveable.rememberSaveable
import com.trustbridge.app.ui.deals.joinCodeFrom
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import androidx.navigation.NavHostController
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.rememberNavController
import com.trustbridge.app.AppContainer
import com.trustbridge.app.ui.auth.AddPhoneScreen
import com.trustbridge.app.ui.auth.AddPhoneViewModel
import com.trustbridge.app.ui.auth.ForgotPasswordScreen
import com.trustbridge.app.ui.auth.ForgotPasswordViewModel
import com.trustbridge.app.ui.auth.LoginScreen
import com.trustbridge.app.ui.auth.LoginViewModel
import com.trustbridge.app.ui.auth.RegisterScreen
import com.trustbridge.app.ui.auth.RegisterViewModel
import com.trustbridge.app.ui.home.HomeScreen
import com.trustbridge.app.ui.home.HomeViewModel
import com.trustbridge.app.ui.inbox.InboxScreen
import com.trustbridge.app.ui.intro.HowItWorksScreen
import com.trustbridge.app.ui.inbox.InboxViewModel
import com.trustbridge.app.ui.deals.CreateDealScreen
import com.trustbridge.app.ui.deals.CreateDealViewModel
import com.trustbridge.app.ui.deals.DealCreatedScreen
import com.trustbridge.app.ui.deals.DealCreatedViewModel
import com.trustbridge.app.ui.deals.DealDetailScreen
import com.trustbridge.app.ui.deals.DealDetailViewModel
import com.trustbridge.app.ui.deals.DisputeScreen
import com.trustbridge.app.ui.deals.DisputeViewModel
import com.trustbridge.app.ui.deals.ShipScreen
import com.trustbridge.app.ui.deals.UnboxingVideoScreen
import com.trustbridge.app.ui.deals.UnboxingVideoViewModel
import com.trustbridge.app.ui.deals.ShipViewModel
import com.trustbridge.app.ui.profile.ProfileScreen
import com.trustbridge.app.ui.profile.ProfileViewModel
import com.trustbridge.app.ui.profile.ChangePasswordScreen
import com.trustbridge.app.ui.profile.ChangePasswordViewModel
import com.trustbridge.app.ui.profile.PublicProfileScreen
import com.trustbridge.app.ui.profile.PublicProfileViewModel
import com.trustbridge.app.ui.profile.ReportUserScreen
import com.trustbridge.app.ui.profile.ReportUserViewModel
import com.trustbridge.app.ui.deals.PaymentScreen
import com.trustbridge.app.ui.deals.PaymentViewModel
import com.trustbridge.app.ui.deals.openInBrowserTab
import com.trustbridge.app.ui.deals.JoinDealScreen
import com.trustbridge.app.ui.deals.JoinDealViewModel
import com.trustbridge.app.ui.payout.PayoutScreen
import com.trustbridge.app.ui.payout.PayoutViewModel
import com.trustbridge.app.ui.verify.VerifyIdentityScreen
import com.trustbridge.app.ui.verify.VerifyIdentityViewModel

/** Screen names (routes). */
object Routes {
    const val LOGIN = "login"
    const val ADD_PHONE = "add-phone" // after "Sign in with Google" made a new account
    const val REGISTER = "register"
    const val FORGOT_PASSWORD = "forgot-password"
    const val HOME = "home"
    const val VERIFY = "verify"
    const val INBOX = "inbox"
    const val HOW_IT_WORKS = "how-it-works?first={first}"
    const val PAYOUT = "payout"
    const val CREATE_DEAL = "deals/create"
    const val DEAL_CREATED = "deals/created/{id}"
    const val JOIN_DEAL = "deals/join?code={code}" // code is optional (filled in from a share link / QR)
    const val DEAL_DETAIL = "deals/{id}"
    const val PAYMENT = "deals/{id}/payment"
    const val SHIP = "deals/{id}/ship"
    const val UNBOXING = "deals/{id}/unboxing"             // buyer records the parcel being opened
    const val DISPUTE = "deals/{id}/dispute"
    const val RESPOND = "deals/{id}/respond/{disputeId}"
    const val SEND_BACK = "deals/{id}/send-back"           // refund after return: buyer
    const val RETURN_PROBLEM = "deals/{id}/return-problem" // refund after return: seller
    const val ANSWER = "deals/{id}/answer/{requestId}?q={q}" // answer an admin question
    const val POLICE = "deals/{id}/police/{disputeId}?kind={kind}" // police hold: report or result
    const val CHAT = "deals/{id}/chat"                              // chat with the other party
    const val DETAILS = "deals/{id}/details?role={role}"            // ask the admin for the other party's details
    const val PROFILE = "profile"
    const val CHANGE_PASSWORD = "profile/password"
    const val PUBLIC_PROFILE = "users/{id}"
    const val REPORT_USER = "users/{id}/report?name={name}"

    fun howItWorks(first: Boolean) = "how-it-works?first=$first"
    fun dealCreated(id: Long) = "deals/created/$id"
    fun dealDetail(id: Long) = "deals/$id"
    fun joinDeal(code: String? = null) = if (code == null) "deals/join" else "deals/join?code=$code"
    fun payment(id: Long) = "deals/$id/payment"
    fun ship(id: Long) = "deals/$id/ship"
    fun unboxing(id: Long) = "deals/$id/unboxing"
    fun dispute(id: Long) = "deals/$id/dispute"
    fun respond(id: Long, disputeId: Long) = "deals/$id/respond/$disputeId"
    fun sendBack(id: Long) = "deals/$id/send-back"
    fun returnProblem(id: Long) = "deals/$id/return-problem"
    fun chat(id: Long) = "deals/$id/chat"
    fun details(id: Long, otherRole: String) = "deals/$id/details?role=$otherRole"
    fun police(id: Long, disputeId: Long, kind: String) = "deals/$id/police/$disputeId?kind=$kind"
    fun answer(id: Long, requestId: Long, question: String) = "deals/$id/answer/$requestId?q=${android.net.Uri.encode(question)}"
    fun publicProfile(userId: Long) = "users/$userId"
    fun reportUser(userId: Long, name: String) = "users/$userId/report?name=${android.net.Uri.encode(name)}"
}

/** Creates a ViewModel with access to the shared AppContainer. */
@Composable
inline fun <reified VM : ViewModel> appViewModel(noinline create: () -> VM): VM =
    viewModel(factory = viewModelFactory { initializer { create() } })

@Composable
fun TrustBridgeNavHost(container: AppContainer, startLoggedIn: Boolean, nav: NavHostController = rememberNavController()) {
    val context = LocalContext.current

    // "Back to TrustBridge" on the Stripe return page opens trustbridge://deals/{id}.
    // The app is already open (singleTop), so the link arrives as a "new intent".
    val activity = LocalActivity.current as? ComponentActivity
    // Share link https://<server>/join/ABC123 or trustbridge://join/ABC123 (JoinLinks.kt).
    // We keep the code until the user is logged in, then open "Join deal" with it.
    // (Ignored when Android re-opens the app from "Recents" with the old link.)
    var pendingJoinCode by rememberSaveable {
        mutableStateOf(activity?.intent?.takeIf { it.flags and Intent.FLAG_ACTIVITY_LAUNCHED_FROM_HISTORY == 0 }?.dataString?.let(::joinCodeFrom))
    }

    DisposableEffect(activity) {
        val listener = Consumer<Intent> { intent ->
            val code = joinCodeFrom(intent.dataString)
            if (code != null) pendingJoinCode = code else nav.handleDeepLink(intent)
        }
        activity?.addOnNewIntentListener(listener)
        onDispose { activity?.removeOnNewIntentListener(listener) }
    }

    val currentRoute = nav.currentBackStackEntryAsState().value?.destination?.route
    LaunchedEffect(pendingJoinCode, currentRoute) {
        val code = pendingJoinCode ?: return@LaunchedEffect
        // Not logged in yet: wait. After login the app goes to Home and this runs again.
        if (currentRoute == null || currentRoute in listOf(Routes.LOGIN, Routes.REGISTER, Routes.FORGOT_PASSWORD)) return@LaunchedEffect
        // Explainer first; Join opens after "Got it" lands on Home (the code is kept until then).
        if (currentRoute.startsWith("how-it-works")) return@LaunchedEffect
        pendingJoinCode = null
        nav.navigate(Routes.joinDeal(code))
    }

    // After login/logout, clear the back stack so "Back" does not return to the previous screen.
    fun goTo(route: String) = nav.navigate(route) { popUpTo(0) { inclusive = true } }

    // After login or register: the explainer once per phone, then Home. Shown only after a login, not on app start.
    val introScope = rememberCoroutineScope()
    fun goHomeAfterLogin() {
        introScope.launch {
            goTo(if (container.tokenStore.introSeen()) Routes.HOME else Routes.howItWorks(first = true))
        }
    }


    // Mandatory GPS location (LocationGate.kt): a new app session or logging out means "detect again".
    val authRoutes = listOf(Routes.LOGIN, Routes.REGISTER, Routes.FORGOT_PASSWORD)
    LaunchedEffect(currentRoute) { if (currentRoute in authRoutes) LocationSession.reset() }
    val gateScope = rememberCoroutineScope()

    Box(Modifier.fillMaxSize()) {
    NavHost(
        nav,
        startDestination = if (startLoggedIn) Routes.HOME else Routes.LOGIN,
        // Basic page change: the new screen appears straight away (no fade / slide animation).
        enterTransition = { EnterTransition.None },
        exitTransition = { ExitTransition.None },
        popEnterTransition = { EnterTransition.None },
        popExitTransition = { ExitTransition.None },
    ) {
        composable(Routes.LOGIN) { entry ->
            val vm = appViewModel { LoginViewModel(container.authRepository) }
            // Back from Forgot password with a new password: fill in the email and say so.
            val resetEmail = entry.savedStateHandle.get<String>("reset_email")
            LaunchedEffect(resetEmail) {
                if (resetEmail != null) {
                    vm.email = resetEmail
                    vm.password = ""
                    vm.notice = "Password changed. Log in with your new password."
                    entry.savedStateHandle.remove<String>("reset_email")
                }
            }
            LoginScreen(
                vm = vm,
                onLoggedIn = { goHomeAfterLogin() },
                onRegisterClick = { nav.navigate(Routes.REGISTER) },
                onForgotClick = { nav.navigate(Routes.FORGOT_PASSWORD) },
                onGoogleLoggedIn = { needsPhone -> if (needsPhone) goTo(Routes.ADD_PHONE) else goHomeAfterLogin() },
            )
        }
        composable(Routes.ADD_PHONE) {
            AddPhoneScreen(
                vm = appViewModel { AddPhoneViewModel(container.profileRepository) },
                onSaved = { goHomeAfterLogin() },
            )
        }
        composable(Routes.FORGOT_PASSWORD) {
            ForgotPasswordScreen(
                vm = appViewModel { ForgotPasswordViewModel(container.authRepository) },
                onBack = { nav.popBackStack() },
                onPasswordChanged = { email ->
                    nav.previousBackStackEntry?.savedStateHandle?.set("reset_email", email)
                    nav.popBackStack()
                },
            )
        }
        composable(Routes.REGISTER) {
            RegisterScreen(
                vm = appViewModel { RegisterViewModel(container.authRepository) },
                onRegistered = { goHomeAfterLogin() },
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.HOME) {
            val homeVm = appViewModel { HomeViewModel(container.authRepository, container.dealRepository, container.profileRepository) }
            // A Google account that left the phone step early (closed the app): ask for the number again first.
            val missingPhone = homeVm.user?.let { it.phone.isNullOrBlank() } ?: false
            LaunchedEffect(missingPhone) { if (missingPhone) goTo(Routes.ADD_PHONE) }
            HomeScreen(
                vm = homeVm,
                onLoggedOut = { goTo(Routes.LOGIN) },
                onVerifyClick = { nav.navigate(Routes.VERIFY) },
                onCreateDeal = { nav.navigate(Routes.CREATE_DEAL) },
                onJoinDeal = { nav.navigate(Routes.joinDeal()) },
                onProfileClick = { nav.navigate(Routes.PROFILE) },
                onDealClick = { deal -> nav.navigate(Routes.dealDetail(deal.id)) },
                onInboxClick = { nav.navigate(Routes.INBOX) },
            )
        }
        composable(Routes.PAYOUT) {
            PayoutScreen(vm = appViewModel { PayoutViewModel(container.payoutRepository) }, onBack = { nav.popBackStack() })
        }
        composable(Routes.CREATE_DEAL) {
            CreateDealScreen(
                vm = appViewModel { CreateDealViewModel(container.dealRepository, container.payoutRepository) },
                // Replace "Create" with "Created" so Back from the code screen goes Home, not to the form.
                onCreated = { deal -> nav.navigate(Routes.dealCreated(deal.id)) { popUpTo(Routes.HOME) } },
                onSetUpPayout = { nav.navigate(Routes.PAYOUT) },
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.DEAL_CREATED) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            DealCreatedScreen(
                vm = appViewModel { DealCreatedViewModel(container.dealRepository, id) },
                onDone = { nav.popBackStack(Routes.HOME, inclusive = false) },
            )
        }
        composable(
            Routes.DEAL_DETAIL,
            deepLinks = listOf(navDeepLink { uriPattern = "trustbridge://deals/{id}" }),
        ) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            DealDetailScreen(
                vm = appViewModel { DealDetailViewModel(container.dealRepository, id, container.profileRepository) },
                onPay = { url ->
                    openInBrowserTab(context, url)
                    nav.navigate(Routes.payment(id))
                },
                onShip = { nav.navigate(Routes.ship(id)) },
                onRecordUnboxing = { nav.navigate(Routes.unboxing(id)) },
                onDispute = { nav.navigate(Routes.dispute(id)) },
                onRespond = { disputeId -> nav.navigate(Routes.respond(id, disputeId)) },
                onPartyClick = { userId -> nav.navigate(Routes.publicProfile(userId)) },
                onBack = { if (!nav.popBackStack()) goTo(Routes.HOME) },
                onSendBack = { nav.navigate(Routes.sendBack(id)) },
                onReturnProblem = { nav.navigate(Routes.returnProblem(id)) },
                onAnswer = { requestId, question -> nav.navigate(Routes.answer(id, requestId, question)) },
                onPoliceUpload = { disputeId, kind -> nav.navigate(Routes.police(id, disputeId, kind)) },
                onChat = { nav.navigate(Routes.chat(id)) },
                onRequestDetails = { otherRole -> nav.navigate(Routes.details(id, otherRole)) },
            )
        }
        composable(Routes.DETAILS, arguments = listOf(navArgument("role") { type = NavType.StringType; defaultValue = "other party" })) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            com.trustbridge.app.ui.details.DetailRequestScreen(
                vm = appViewModel { com.trustbridge.app.ui.details.DetailRequestViewModel(container.dealRepository, id) },
                otherRole = entry.arguments?.getString("role") ?: "other party",
                onBack = { nav.popBackStack() },
            )
        }
        composable(
            Routes.CHAT,
            // A chat push opens trustbridge://deals/{id}/chat
            deepLinks = listOf(navDeepLink { uriPattern = "trustbridge://deals/{id}/chat" }),
        ) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            com.trustbridge.app.ui.chat.ChatScreen(
                vm = appViewModel { com.trustbridge.app.ui.chat.ChatViewModel(container.dealRepository, id) },
                title = "Chat",
                onBack = { if (!nav.popBackStack()) goTo(Routes.dealDetail(id)) },
            )
        }
        composable(Routes.POLICE, arguments = listOf(navArgument("kind") { type = NavType.StringType; defaultValue = "report" })) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            val disputeId = entry.arguments?.getString("disputeId")!!.toLong()
            val kind = entry.arguments?.getString("kind") ?: "report"
            DisputeScreen(
                vm = appViewModel { DisputeViewModel(container.dealRepository, id, disputeId = disputeId, policeKind = kind) },
                onDone = { nav.popBackStack() },
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.ANSWER, arguments = listOf(navArgument("q") { type = NavType.StringType; defaultValue = "" })) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            val requestId = entry.arguments?.getString("requestId")!!.toLong()
            val question = entry.arguments?.getString("q").orEmpty()
            DisputeScreen(
                vm = appViewModel { DisputeViewModel(container.dealRepository, id, disputeId = null, requestId = requestId, question = question) },
                onDone = { nav.popBackStack() },
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.SEND_BACK) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            ShipScreen(
                vm = appViewModel { ShipViewModel(container.dealRepository, id, isReturn = true) },
                onShipped = { nav.popBackStack() },
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.RETURN_PROBLEM) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            DisputeScreen(
                vm = appViewModel { DisputeViewModel(container.dealRepository, id, disputeId = null, isReturnProblem = true) },
                onDone = { nav.popBackStack() },
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.SHIP) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            ShipScreen(
                vm = appViewModel { ShipViewModel(container.dealRepository, id) },
                onShipped = { nav.popBackStack() }, // back to Deal Detail, which reloads
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.UNBOXING) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            UnboxingVideoScreen(
                vm = appViewModel { UnboxingVideoViewModel(container.dealRepository, id) },
                onDone = { nav.popBackStack() }, // back to Deal Detail, which reloads: Confirm / Report now show
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.DISPUTE) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            DisputeScreen(
                vm = appViewModel { DisputeViewModel(container.dealRepository, id, disputeId = null) },
                onDone = { nav.popBackStack() },
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.RESPOND) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            val disputeId = entry.arguments?.getString("disputeId")!!.toLong()
            DisputeScreen(
                vm = appViewModel { DisputeViewModel(container.dealRepository, id, disputeId) },
                onDone = { nav.popBackStack() },
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.PROFILE) {
            ProfileScreen(
                vm = appViewModel { ProfileViewModel(container.authRepository, container.payoutRepository, container.profileRepository) },
                onVerifyClick = { nav.navigate(Routes.VERIFY) },
                onPayoutClick = { nav.navigate(Routes.PAYOUT) },
                onChangePassword = { nav.navigate(Routes.CHANGE_PASSWORD) },
                onHowItWorks = { nav.navigate(Routes.howItWorks(first = false)) },
                onViewPublicProfile = { id -> nav.navigate(Routes.publicProfile(id)) },
                onLoggedOut = { goTo(Routes.LOGIN) },
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.CHANGE_PASSWORD) {
            ChangePasswordScreen(vm = appViewModel { ChangePasswordViewModel(container.profileRepository) }, onBack = { nav.popBackStack() })
        }
        composable(Routes.PUBLIC_PROFILE) { entry ->
            val userId = entry.arguments?.getString("id")!!.toLong()
            PublicProfileScreen(
                vm = appViewModel { PublicProfileViewModel(container.profileRepository, userId) },
                onReport = { id, name -> nav.navigate(Routes.reportUser(id, name)) },
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.REPORT_USER) { entry ->
            val userId = entry.arguments?.getString("id")!!.toLong()
            ReportUserScreen(
                vm = appViewModel { ReportUserViewModel(container.profileRepository, userId) },
                userName = entry.arguments?.getString("name").orEmpty(),
                onBack = { nav.popBackStack() },
            )
        }
        composable(Routes.PAYMENT) { entry ->
            val id = entry.arguments?.getString("id")!!.toLong()
            PaymentScreen(
                vm = appViewModel { PaymentViewModel(container.dealRepository, id) },
                onViewDeal = { nav.popBackStack() },
            )
        }
        composable(
            Routes.JOIN_DEAL,
            arguments = listOf(navArgument("code") { type = NavType.StringType; nullable = true; defaultValue = null }),
        ) { entry ->
            val code = entry.arguments?.getString("code")
            JoinDealScreen(
                vm = appViewModel { JoinDealViewModel(container.dealRepository, container.payoutRepository, initialCode = code) },
                onPartyClick = { userId -> nav.navigate(Routes.publicProfile(userId)) },
                onJoined = { deal -> nav.navigate(Routes.dealDetail(deal.id)) { popUpTo(Routes.HOME) } },
                onSetUpPayout = { nav.navigate(Routes.PAYOUT) },
                onBack = { nav.popBackStack() },
            )
        }
        composable(
            Routes.HOW_IT_WORKS,
            arguments = listOf(navArgument("first") { type = NavType.BoolType; defaultValue = false }),
        ) { entry ->
            val first = entry.arguments?.getBoolean("first") ?: false
            HowItWorksScreen(
                showBack = !first,
                onDone = {
                    introScope.launch {
                        container.tokenStore.setIntroSeen()
                        if (first) goTo(Routes.HOME) else nav.popBackStack()
                    }
                },
            )
        }
        composable(Routes.INBOX) {
            InboxScreen(
                vm = appViewModel { InboxViewModel(container.profileRepository) },
                onBack = { nav.popBackStack() },
                onOpenDeal = { id -> nav.navigate(Routes.dealDetail(id)) },
                onOpenVerify = { nav.navigate(Routes.VERIFY) },
                onOpenHome = { nav.popBackStack(Routes.HOME, inclusive = false) },
            )
        }
        composable(Routes.VERIFY) {
            VerifyIdentityScreen(
                vm = appViewModel { VerifyIdentityViewModel(container.verificationRepository) },
                onBack = { nav.popBackStack() },
            )
        }
    }

    // Solid strip in the page colour behind the status bar, drawn over the screens, so scrolled content
    // never runs under the clock and icons.
    Box(
        Modifier.fillMaxWidth()
            .windowInsetsTopHeight(WindowInsets.statusBars)
            .background(MaterialTheme.colorScheme.background),
    )

    // On top of every logged-in screen until this session's location is detected.
    if (currentRoute != null && currentRoute !in authRoutes) {
        LocationGate(
            profile = container.profileRepository,
            onLogout = { gateScope.launch { container.authRepository.logout(); goTo(Routes.LOGIN) } },
        )
    }
    }
}

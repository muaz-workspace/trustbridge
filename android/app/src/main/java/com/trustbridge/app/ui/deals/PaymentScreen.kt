package com.trustbridge.app.ui.deals

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.material.icons.filled.Lock
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.ScreenHeader
import com.trustbridge.app.ui.components.ResultCard
import android.content.Context
import android.net.Uri
import androidx.browser.customtabs.CustomTabsIntent
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.WarningAmber
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.LifecycleResumeEffect
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.theme.successColor
import com.trustbridge.app.ui.theme.warningColor
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch

/** Opens a web page (Stripe Checkout) in a Chrome Custom Tab: an in-app browser page. */
fun openInBrowserTab(context: Context, url: String) {
    CustomTabsIntent.Builder().setShowTitle(true).build().launchUrl(context, Uri.parse(url))
}

class PaymentViewModel(private val deals: DealRepository, private val dealId: Long) : ViewModel() {
    var deal by mutableStateOf<DealDto?>(null)
    var error by mutableStateOf<String?>(null)
    var busy by mutableStateOf(false)
    private var polling: Job? = null

    /**
     * Ask the server every 3 seconds. The app NEVER decides the deal is paid by itself
     * (CLAUDE.md core rule 5): only Stripe's verified webhook changes it to FUNDS_HELD.
     */
    fun startPolling() {
        polling?.cancel()
        polling = viewModelScope.launch {
            while (isActive) {
                when (val r = deals.deal(dealId)) {
                    is ApiResult.Success -> { deal = r.data; error = null }
                    is ApiResult.Error -> error = r.message
                }
                if (deal?.status != null && deal?.status != "PAYMENT_PENDING") break // final answer reached
                delay(3_000)
            }
        }
    }

    fun stopPolling() { polling?.cancel() }

    /** "Open payment page again": the server gives back the same open Checkout page, or a new one. */
    fun reopen(onUrl: (String) -> Unit) {
        busy = true
        viewModelScope.launch {
            when (val r = deals.pay(dealId)) {
                is ApiResult.Success -> { deal = r.data.deal; onUrl(r.data.checkoutUrl); startPolling() }
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }
}

/** A10 Payment Result: "Waiting for confirmation", then "Funds held". */
@Composable
fun PaymentScreen(vm: PaymentViewModel, onViewDeal: () -> Unit) {
    val context = LocalContext.current
    LifecycleResumeEffect(Unit) {
        vm.startPolling()
        onPauseOrDispose { vm.stopPolling() }
    }

    // Plain header, then one flat result card in the middle of the page.
    Column(Modifier.fillMaxSize().navigationBarsPadding()) {
        ScreenHeader("Payment", onViewDeal)
        Box(Modifier.weight(1f).fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) {
            val deal = vm.deal
            when (deal?.status) {
                "FUNDS_HELD", "SHIPPED", "COMPLETED", "DISPUTED", "RETURN_REQUESTED", "RETURN_SHIPPED" ->
                    ResultCard(
                        Icons.Filled.Lock, successColor(), "Payment received",
                        "${formatPrice(deal.price)} is now held safely by TrustBridge. The seller has been told to ship, " +
                            "and is only paid after you confirm the item is OK.",
                    ) {
                        PrimaryButton("View deal", loading = false, onClick = onViewDeal)
                    }

                "AWAITING_PAYMENT" ->
                    ResultCard(
                        Icons.Filled.WarningAmber, warningColor(), "Payment not completed",
                        "No money was taken. The payment page expired or the payment failed. You can try again.",
                    ) {
                        ErrorText(vm.error)
                        PrimaryButton("Try again", vm.busy, onClick = { vm.reopen { openInBrowserTab(context, it) } })
                        TextButton(shape = MaterialTheme.shapes.small, onClick = onViewDeal) { Text("Back to deal") }
                    }

                else -> // PAYMENT_PENDING or still loading
                    OutlinedCard(Modifier.fillMaxWidth()) {
                        Column(
                            Modifier.fillMaxWidth().padding(24.dp),
                            horizontalAlignment = Alignment.CenterHorizontally,
                            verticalArrangement = Arrangement.spacedBy(12.dp),
                        ) {
                            CircularProgressIndicator(Modifier.size(64.dp), strokeWidth = 5.dp)
                            Text("Waiting for confirmation", style = MaterialTheme.typography.titleLarge)
                            Text(
                                "We are waiting for Stripe to confirm your payment. This usually takes a few seconds after you pay.",
                                textAlign = TextAlign.Center, color = MaterialTheme.colorScheme.onSurfaceVariant,
                            )
                            ErrorText(vm.error)
                            TextButton(shape = MaterialTheme.shapes.small, onClick = { vm.reopen { openInBrowserTab(context, it) } }, enabled = !vm.busy) { Text("Open payment page again") }
                            TextButton(shape = MaterialTheme.shapes.small, onClick = onViewDeal) { Text("Back to deal") }
                        }
                    }
            }
        }
    }
}

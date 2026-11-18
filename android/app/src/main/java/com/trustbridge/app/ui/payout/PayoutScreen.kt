package com.trustbridge.app.ui.payout

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material3.Card
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.automirrored.filled.ArrowForward
import androidx.compose.material.icons.filled.AccountBalance
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Shield
import androidx.compose.material.icons.filled.ShoppingCart
import androidx.compose.ui.Alignment
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.sp
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.ScreenHeader
import com.trustbridge.app.ui.components.StatusTag
import com.trustbridge.app.ui.deals.statusColor
import com.trustbridge.app.ui.theme.Navy
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.PayoutRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.PayoutDto
import com.trustbridge.app.ui.auth.FormState
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.theme.Success
import kotlinx.coroutines.launch

class PayoutViewModel(private val repository: PayoutRepository) : ViewModel() {
    val form = FormState()
    var current by mutableStateOf<PayoutDto?>(null)
    var bankName by mutableStateOf("")
    var holder by mutableStateOf("")
    var accountNumber by mutableStateOf("")
    var saved by mutableStateOf(false)

    fun load() = viewModelScope.launch {
        when (val r = repository.get()) {
            is ApiResult.Success -> {
                current = r.data
                bankName = r.data.bankName.orEmpty()
                holder = r.data.accountHolder.orEmpty()
            }
            is ApiResult.Error -> form.error = r.message
        }
    }

    fun save(onSaved: () -> Unit) {
        form.loading = true
        viewModelScope.launch {
            when (val r = repository.save(bankName, holder, accountNumber)) {
                is ApiResult.Success -> { current = r.data; accountNumber = ""; saved = true; onSaved() }
                is ApiResult.Error -> form.showError(r)
            }
            form.loading = false
        }
    }
}

/** A5 Payout Setup: where the admin sends the money when a deal is completed. */
@Composable
fun PayoutScreen(vm: PayoutViewModel, onBack: () -> Unit) {
    val guard = com.trustbridge.app.ui.security.rememberMoneyGuard()
    LaunchedEffect(Unit) { vm.load() }

    val scroll = rememberScrollState()
    Scaffold(contentWindowInsets = WindowInsets(0)) { padding ->
        Column(Modifier.padding(padding).fillMaxSize().verticalScroll(scroll).imePadding()) {
            ScreenHeader("Payout bank account", onBack)

            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                // ---- How you get paid: three plain steps in a flat card ----
                OutlinedCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp)) {
                        Text("How you get paid", style = MaterialTheme.typography.titleMedium)
                        Spacer(Modifier.height(12.dp))
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            FlowStep(Icons.Filled.ShoppingCart, "Buyer pays", Modifier.weight(1f))
                            FlowArrow()
                            FlowStep(Icons.Filled.Lock, "Held safely", Modifier.weight(1f))
                            FlowArrow()
                            FlowStep(Icons.Filled.AccountBalance, "Sent to your bank", Modifier.weight(1f))
                        }
                    }
                }

                // ---- Current account (masked number) ----
                vm.current?.takeIf { it.payoutReady }?.let { BankCard(it, justSaved = vm.saved) }

                // ---- Form ----
                OutlinedCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text(
                            if (vm.current?.payoutReady == true) "Change bank account" else "Add your bank account",
                            style = MaterialTheme.typography.titleMedium,
                        )
                        Text(
                            "Needed before you can sell. The buyer's money goes here after they confirm the item.",
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant,
                        )
                        Spacer(Modifier.height(8.dp))
                        ErrorText(vm.form.error)
                        val e = vm.form.fieldErrors
                        FormField(vm.bankName, { vm.bankName = it }, "Bank (e.g. Maybank, CIMB)", e["bank_name"])
                        FormField(vm.holder, { vm.holder = it }, "Account holder name", e["account_holder"])
                        FormField(
                            vm.accountNumber, { vm.accountNumber = it }, "Account number", e["account_number"],
                            keyboardType = KeyboardType.Number, imeAction = ImeAction.Done,
                        )
                        Row(
                            Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.secondaryContainer, RoundedCornerShape(8.dp)).padding(12.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Icon(Icons.Filled.Shield, null, tint = MaterialTheme.colorScheme.onSecondaryContainer, modifier = Modifier.size(20.dp))
                            Spacer(Modifier.width(8.dp))
                            Text(
                                "Stored encrypted. Only the last 4 digits are ever shown in the app.",
                                style = MaterialTheme.typography.bodySmall,
                                color = MaterialTheme.colorScheme.onSecondaryContainer,
                            )
                        }
                        Spacer(Modifier.height(12.dp))
                        PrimaryButton("Save bank account", vm.form.loading, onClick = {
                            // Changing where the money goes is a classic fraud target: fingerprint / phone PIN first
                            guard("Save bank account", "Your payouts will be sent to this account") { vm.save(onSaved = {}) }
                        })
                    }
                }
                Spacer(Modifier.navigationBarsPadding())
            }
        }
    }
}

/** The saved account in a flat card: bank name, Saved / Ready tag, masked number, holder. */
@Composable
private fun BankCard(payout: PayoutDto, justSaved: Boolean) {
    OutlinedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Filled.AccountBalance, null, tint = MaterialTheme.colorScheme.onSurfaceVariant)
                Spacer(Modifier.width(8.dp))
                Text(payout.bankName.orEmpty(), style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
                StatusTag(if (justSaved) "Saved" else "Ready", statusColor("COMPLETED"))
            }
            Text(
                payout.accountNumber.orEmpty().chunked(4).joinToString(" "),
                fontFamily = FontFamily.Monospace, fontSize = 20.sp, letterSpacing = 2.sp,
            )
            Column {
                Text("ACCOUNT HOLDER", color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.labelSmall, letterSpacing = 1.sp)
                Text(payout.accountHolder.orEmpty().uppercase(), style = MaterialTheme.typography.titleSmall)
            }
        }
    }
}

@Composable
private fun FlowStep(icon: ImageVector, label: String, modifier: Modifier) {
    Column(modifier, horizontalAlignment = Alignment.CenterHorizontally) {
        Icon(icon, null, tint = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.size(24.dp))
        Spacer(Modifier.height(6.dp))
        Text(label, color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.labelMedium, textAlign = TextAlign.Center)
    }
}

@Composable
private fun FlowArrow() {
    Icon(Icons.AutoMirrored.Filled.ArrowForward, null, tint = MaterialTheme.colorScheme.outline, modifier = Modifier.size(18.dp))
}

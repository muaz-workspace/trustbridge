package com.trustbridge.app.ui.deals

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.ProfileRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.DealDto
import kotlinx.coroutines.launch

/**
 * A9 Deal Detail: the logic behind the screen. Loads one deal and runs the actions (pay, confirm, cancel...).
 * Every action replaces [deal] with the server's answer, so the screen always shows what the server decided.
 */
class DealDetailViewModel(
    private val deals: DealRepository,
    val dealId: Long,
    private val profile: ProfileRepository? = null,
) : ViewModel() {
    var deal by mutableStateOf<DealDto?>(null)
    var loading by mutableStateOf(false)
    var busy by mutableStateOf(false)       // an action (pay / cancel) is running
    var error by mutableStateOf<String?>(null)

    fun load() {
        loading = true
        viewModelScope.launch {
            when (val r = deals.deal(dealId)) {
                is ApiResult.Success -> { deal = r.data; error = null }
                is ApiResult.Error -> error = r.message
            }
            loading = false
        }
    }

    /** Asks the server for a Stripe Checkout page. The deal is NOT paid yet after this. */
    fun pay(onCheckoutUrl: (String) -> Unit) {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.pay(dealId)) {
                is ApiResult.Success -> { deal = r.data.deal; onCheckoutUrl(r.data.checkoutUrl) }
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    /** A12: buyer confirms the item is OK. The money is released (seller payout becomes pending). */
    fun confirm() {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.confirm(dealId)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    /** Dispute: propose how to settle it, or answer the other party's proposal (accept / decline / withdraw). */
    fun proposeAgreement(outcome: String, note: String) {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.proposeAgreement(dealId, outcome, note)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    fun answerAgreement(agreementId: Long, answer: String) {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.answerAgreement(agreementId, answer)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    /** Refund after return: seller confirms the item came back. The buyer is refunded. */
    fun confirmReturn() {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.confirmReturn(dealId)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    /** Rate the other party after the deal ended (once). */
    fun review(rating: Int, comment: String) {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.review(dealId, rating, comment)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }

    /** "Detect my location" from the People card; reload so my line shows it. */
    fun shareArea(latitude: Double, longitude: Double) = viewModelScope.launch {
        when (val r = profile?.setArea(latitude, longitude)) {
            is ApiResult.Success -> load()
            is ApiResult.Error -> error = r.fieldErrors["latitude"] ?: r.message
            null -> Unit
        }
    }

    fun cancel(reason: String) {
        busy = true; error = null
        viewModelScope.launch {
            when (val r = deals.cancel(dealId, reason)) {
                is ApiResult.Success -> deal = r.data
                is ApiResult.Error -> error = r.message
            }
            busy = false
        }
    }
}

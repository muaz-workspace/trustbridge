package com.trustbridge.app.ui.deals

import androidx.compose.material3.MaterialTheme
import com.trustbridge.app.ui.components.FormCard
import com.trustbridge.app.ui.components.FormScreen
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.ui.auth.FormState
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.PhotoAttachments
import com.trustbridge.app.ui.components.PrimaryButton
import kotlinx.coroutines.launch
import java.io.File

/** Common Malaysian couriers, as quick-pick chips (the user can also type another one). */
val COURIERS = listOf("J&T Express", "Pos Laju", "Ninja Van", "DHL eCommerce", "GDEX", "City-Link", "Shopee Xpress")

/**
 * Two jobs: the seller ships the item, or ([isReturn]) the buyer sends it back after the admin decided
 * "refund after return". Same form: courier, tracking number, photo of the parcel.
 */
class ShipViewModel(private val deals: DealRepository, private val dealId: Long, val isReturn: Boolean = false) : ViewModel() {
    val form = FormState()
    var courier by mutableStateOf("")
    var tracking by mutableStateOf("")
    var serial by mutableStateOf("") // optional serial no. / IMEI
    val proof = mutableStateListOf<File>()

    fun submit(onShipped: () -> Unit) {
        val errors = buildMap {
            if (courier.isBlank()) put("courier", "Choose or type the courier.")
            if (tracking.isBlank()) put("tracking_number", "Enter the tracking number.")
            if (proof.isEmpty()) put("proof_photo", "Add a photo of the parcel or the courier receipt.")
        }
        if (errors.isNotEmpty()) { form.fieldErrors = errors; return }

        form.loading = true; form.error = null
        viewModelScope.launch {
            val number = tracking.replace(" ", "").uppercase()
            val result = if (isReturn) deals.shipReturn(dealId, courier, number, proof.first())
            else deals.ship(dealId, courier, number, proof.first(), serial.trim().uppercase())
            when (val r = result) {
                is ApiResult.Success -> { proof.forEach { it.delete() }; onShipped() }
                is ApiResult.Error -> form.showError(r)
            }
            form.loading = false
        }
    }
}

/** A11 Mark as Shipped (seller), or Send the item back (buyer, refund after return). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ShipScreen(vm: ShipViewModel, onShipped: () -> Unit, onBack: () -> Unit) {
    FormScreen(
        title = if (vm.isReturn) "Send the item back" else "Mark as shipped",
        intro = if (vm.isReturn) "Pack the same item you received and send it back to the seller, then enter the details. You are refunded when the seller confirms it arrived."
        else "Send the item first, then enter the details. The buyer's inspection period starts now.",
        onBack = onBack,
    ) {
        ErrorText(vm.form.error)
        val e = vm.form.fieldErrors

        FormCard("Courier and tracking", "The tracking number is your proof if there is a dispute.") {
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                COURIERS.forEach { c -> FilterChip(selected = vm.courier == c, onClick = { vm.courier = c }, label = { Text(c) }, shape = MaterialTheme.shapes.extraSmall) }
            }
            FormField(vm.courier, { vm.courier = it }, "Courier", e["courier"])
            // Don't change the text while typing (it can make the keyboard drop letters); the keyboard types capitals.
            FormField(
                vm.tracking, { vm.tracking = it }, "Tracking number", e["tracking_number"],
                imeAction = ImeAction.Done, capitalization = KeyboardCapitalization.Characters,
            )
        }

        // Recorded on the deal: in a dispute the buyer's photos must show the same number (no swapping a real item for a copy).
        if (!vm.isReturn) FormCard("Serial no. / IMEI (recommended)", "For phones, laptops, cameras and watches. If the buyer claims it is fake or different, this number is your proof.") {
            FormField(
                vm.serial, { vm.serial = it }, "Serial no. or IMEI (optional)", e["serial_number"],
                imeAction = ImeAction.Done, capitalization = KeyboardCapitalization.Characters,
            )
        }

        FormCard("Proof photo", "The parcel with the label, or the courier receipt.") {
            PhotoAttachments(vm.proof, max = 1, onAdd = { vm.proof.addAll(it) }, onRemove = { vm.proof.remove(it); it.delete() }, prefix = "proof")
            e["proof_photo"]?.let { ErrorText(it) }
        }

        PrimaryButton(if (vm.isReturn) "Send it back" else "Mark as shipped", vm.form.loading, onClick = { vm.submit(onShipped) })
    }
}

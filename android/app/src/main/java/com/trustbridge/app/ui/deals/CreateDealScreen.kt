package com.trustbridge.app.ui.deals

import com.trustbridge.app.ui.components.OutlinedCard
import androidx.compose.material.icons.filled.ShoppingBag
import androidx.compose.material.icons.filled.Storefront
import com.trustbridge.app.ui.components.FormCard
import com.trustbridge.app.ui.components.FormScreen
import com.trustbridge.app.ui.components.OptionTile
import android.content.Context
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AddAPhoto
import androidx.compose.material.icons.filled.Close
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Slider
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.trustbridge.app.data.DealRepository
import com.trustbridge.app.data.NewDeal
import com.trustbridge.app.data.PayoutRepository
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.ui.auth.FormState
import com.trustbridge.app.ui.components.ErrorText
import com.trustbridge.app.ui.components.FormField
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.theme.warningColor
import com.trustbridge.app.ui.verify.ImageFiles
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

const val MAX_PHOTOS = 5

class CreateDealViewModel(private val deals: DealRepository, private val payout: PayoutRepository) : ViewModel() {
    val form = FormState()
    var role by mutableStateOf("seller")
    var title by mutableStateOf("")
    var description by mutableStateOf("")
    var category by mutableStateOf("camera")
    var condition by mutableStateOf("good")
    var price by mutableStateOf("")
    var inspectionDays by mutableIntStateOf(3)
    val photos = mutableStateListOf<File>()
    var processingPhotos by mutableStateOf(false)

    /** Seller needs bank details first (core rule 3). Null = still checking. */
    var payoutReady by mutableStateOf<Boolean?>(null)

    fun checkPayout() = viewModelScope.launch {
        payoutReady = (payout.get() as? ApiResult.Success)?.data?.payoutReady ?: false
    }

    fun addPhotos(context: Context, uris: List<Uri>) {
        val room = MAX_PHOTOS - photos.size
        if (room <= 0) return
        processingPhotos = true
        viewModelScope.launch {
            val files = withContext(Dispatchers.IO) {
                uris.take(room).mapIndexed { i, uri -> ImageFiles.importPhoto(context, uri, "deal_${System.currentTimeMillis()}_$i.jpg") }
            }
            photos.addAll(files)
            processingPhotos = false
        }
    }

    fun removePhoto(file: File) {
        photos.remove(file)
        file.delete()
    }

    fun create(onCreated: (DealDto) -> Unit) {
        val errors = buildMap {
            if (title.isBlank()) put("title", "Enter what you are selling or buying.")
            val p = price.toBigDecimalOrNull()
            if (p == null || p < 2.toBigDecimal()) put("price", "Enter a price of at least RM2.00.")
        }
        if (errors.isNotEmpty()) { form.fieldErrors = errors; return }

        form.loading = true
        form.error = null
        viewModelScope.launch {
            val result = deals.create(NewDeal(role, title, description, category, condition, price, inspectionDays), photos.toList())
            when (result) {
                is ApiResult.Success -> { photos.forEach { it.delete() }; onCreated(result.data) }
                is ApiResult.Error -> form.showError(result)
            }
            form.loading = false
        }
    }
}

/** A6 Create Deal */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CreateDealScreen(vm: CreateDealViewModel, onCreated: (DealDto) -> Unit, onSetUpPayout: () -> Unit, onBack: () -> Unit) {
    val context = LocalContext.current
    LaunchedEffect(Unit) { vm.checkPayout() } // runs again when coming back from Payout Setup

    // Android photo picker: gallery is fine for ITEM photos (IC photos must use the camera).
    val pickPhotos = rememberLauncherForActivityResult(ActivityResultContracts.PickMultipleVisualMedia(MAX_PHOTOS)) { uris ->
        if (uris.isNotEmpty()) vm.addPhotos(context, uris)
    }

    FormScreen(
        title = "Create deal",
        intro = "Set the terms. The other person joins with a code, link or QR, then the money is held safely.",
        onBack = onBack,
    ) {
        val e = vm.form.fieldErrors
        ErrorText(vm.form.error)

        // ---- 1. Role ----
        FormCard("1 · I am the…") {
            Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                OptionTile(Icons.Filled.Storefront, "Seller", "I get paid after the buyer confirms", vm.role == "seller", { vm.role = "seller" }, Modifier.weight(1f))
                OptionTile(Icons.Filled.ShoppingBag, "Buyer", "I pay; the seller is paid after I confirm", vm.role == "buyer", { vm.role = "buyer" }, Modifier.weight(1f))
            }
            if (vm.role == "seller" && vm.payoutReady == false) {
                OutlinedCard {
                    Column(Modifier.padding(12.dp)) {
                        Text("Add your bank account first", color = warningColor(), style = MaterialTheme.typography.titleSmall)
                        Text("Sellers need a bank account so TrustBridge can pay them.", style = MaterialTheme.typography.bodySmall)
                        TextButton(shape = MaterialTheme.shapes.small, onClick = onSetUpPayout) { Text("Set up payout") }
                    }
                }
            }
        }

        // ---- 2. Item ----
        FormCard("2 · The item") {
            FormField(vm.title, { vm.title = it }, "Item (e.g. Sony A7 III body)", e["title"])
            Text("Category", style = MaterialTheme.typography.labelLarge)
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                CATEGORIES.forEach { (value, label) ->
                    FilterChip(
                        selected = vm.category == value, onClick = { vm.category = value }, label = { Text(label) },
                        shape = MaterialTheme.shapes.extraSmall,
                        leadingIcon = { Icon(categoryIcon(value), null, modifier = Modifier.size(18.dp)) },
                    )
                }
            }
            Text("Condition", style = MaterialTheme.typography.labelLarge)
            ChipRow(CONDITIONS, vm.condition) { vm.condition = it }
            OutlinedTextField(
                value = vm.description, onValueChange = { vm.description = it },
                label = { Text("Description (condition, what is included)") },
                isError = e["description"] != null, supportingText = e["description"]?.let { { Text(it) } },
                minLines = 3, modifier = Modifier.fillMaxWidth(),
            )
        }

        // ---- 3. Price and protection ----
        FormCard("3 · Price and protection") {
            FormField(vm.price, { vm.price = it.filter { c -> c.isDigit() || c == '.' } }, "Price (RM)", e["price"], keyboardType = KeyboardType.Decimal)
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text("Inspection period", style = MaterialTheme.typography.labelLarge, modifier = Modifier.weight(1f))
                Text(
                    "${vm.inspectionDays} day${if (vm.inspectionDays > 1) "s" else ""}",
                    style = MaterialTheme.typography.titleMedium, color = MaterialTheme.colorScheme.primary,
                )
            }
            Slider(
                value = vm.inspectionDays.toFloat(), onValueChange = { vm.inspectionDays = it.toInt() },
                valueRange = 1f..14f, steps = 12,
            )
            Text(
                "After the item is shipped, the buyer has this many days to check it and report a problem.",
                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }

        // ---- 4. Photos ----
        FormCard("4 · Photos (${vm.photos.size}/$MAX_PHOTOS)", "Clear photos of the real item help the other person trust you.") {
            LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                itemsIndexed(vm.photos, key = { _, f -> f.path }) { _, file ->
                    Box(Modifier.size(88.dp)) {
                        ImageFiles.thumbnail(file)?.let {
                            androidx.compose.foundation.Image(
                                it.asImageBitmap(), null, contentScale = ContentScale.Crop,
                                modifier = Modifier.size(88.dp).clip(RoundedCornerShape(12.dp)),
                            )
                        }
                        IconButton(onClick = { vm.removePhoto(file) }, modifier = Modifier.align(Alignment.TopEnd).size(28.dp)) {
                            Icon(Icons.Filled.Close, "Remove photo", tint = androidx.compose.ui.graphics.Color.White)
                        }
                    }
                }
                if (vm.photos.size < MAX_PHOTOS) {
                    item {
                        // "Add" tile at the end of the row
                        Card(
                            onClick = { pickPhotos.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) },
                            enabled = !vm.processingPhotos,
                            shape = RoundedCornerShape(12.dp),
                            colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primary.copy(alpha = 0.08f)),
                            border = androidx.compose.foundation.BorderStroke(1.dp, MaterialTheme.colorScheme.outlineVariant),
                            modifier = Modifier.size(88.dp),
                        ) {
                            Column(Modifier.fillMaxSize(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
                                Icon(Icons.Filled.AddAPhoto, null, tint = MaterialTheme.colorScheme.primary)
                                Text(if (vm.processingPhotos) "Adding…" else "Add", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary)
                            }
                        }
                    }
                }
            }
            e.keys.firstOrNull { it.startsWith("photos") }?.let { ErrorText(e[it]) }
        }

        PrimaryButton(
            "Create deal", vm.form.loading,
            onClick = { vm.create(onCreated) },
            enabled = !(vm.role == "seller" && vm.payoutReady == false) && !vm.processingPhotos,
        )
    }
}

@Composable
private fun ChipRow(options: List<Pair<String, String>>, selected: String, onSelect: (String) -> Unit) {
    // FlowRow wraps to a new line on narrow screens
    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
        options.forEach { (value, label) ->
            FilterChip(selected = selected == value, onClick = { onSelect(value) }, label = { Text(label) }, shape = MaterialTheme.shapes.extraSmall)
        }
    }
}

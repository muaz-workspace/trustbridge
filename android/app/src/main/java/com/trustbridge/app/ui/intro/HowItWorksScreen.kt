package com.trustbridge.app.ui.intro

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import com.trustbridge.app.ui.components.BrandMark
import com.trustbridge.app.ui.components.MoneyPath
import com.trustbridge.app.ui.components.MoneyStage
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.components.PrimaryButton
import com.trustbridge.app.ui.components.StageKind
import com.trustbridge.app.ui.theme.Navy

/** The five steps of a deal, with no amounts. Step 1 is neutral, steps 2-4 are money held by Stripe, step 5 is done. */
fun howItWorksSteps(): List<MoneyStage> = listOf(
    MoneyStage("The buyer pays", null, StageKind.TODO, "By card on Stripe's secure page. The seller does not get the money yet."),
    MoneyStage("Stripe holds the money", null, StageKind.HELD, "It stays held until the deal is finished."),
    MoneyStage("The seller ships", null, StageKind.HELD, "With a courier and tracking number, before the shipping deadline. If not, the buyer is refunded."),
    MoneyStage("The buyer checks the item", null, StageKind.HELD, "Confirm it is OK, or report a problem before the inspection period ends."),
    MoneyStage("The money is released", null, StageKind.DONE, "The seller is paid. If there is a problem, an admin decides: pay the seller or refund the buyer."),
)

/** One-screen explainer. [showBack] is true when opened from Profile; "Got it" always calls [onDone]. */
@Composable
fun HowItWorksScreen(onDone: () -> Unit, showBack: Boolean) {
    // A quick double tap must not call onDone twice (from Profile that would pop two screens)
    var done by remember { mutableStateOf(false) }
    val finish = {
        if (!done) {
            done = true
            onDone()
        }
    }
    Column(
        Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState())
            .statusBarsPadding()
            .padding(horizontal = 16.dp),
    ) {
        if (showBack) {
            IconButton(onClick = finish, modifier = Modifier.offset(x = (-12).dp)) {
                Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back", tint = MaterialTheme.colorScheme.onSurface)
            }
        } else {
            Spacer(Modifier.height(24.dp))
        }
        Row(verticalAlignment = Alignment.CenterVertically) {
            BrandMark(40)
            Spacer(Modifier.width(12.dp))
            Text(
                "TrustBridge",
                style = MaterialTheme.typography.titleLarge,
                color = if (isSystemInDarkTheme()) MaterialTheme.colorScheme.onSurface else Navy,
            )
        }
        Spacer(Modifier.height(24.dp))
        Text("How TrustBridge works", style = MaterialTheme.typography.headlineSmall, color = MaterialTheme.colorScheme.onSurface)
        Text(
            "The money is protected at every step.",
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )
        Spacer(Modifier.height(20.dp))
        OutlinedCard(Modifier.fillMaxWidth()) {
            MoneyPath(howItWorksSteps(), Modifier.padding(16.dp))
        }
        Spacer(Modifier.height(24.dp))
        PrimaryButton("Got it", loading = false, onClick = finish)
        Spacer(Modifier.height(24.dp))
        Spacer(Modifier.navigationBarsPadding())
    }
}

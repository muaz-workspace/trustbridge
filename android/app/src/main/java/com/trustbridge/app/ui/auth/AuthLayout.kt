package com.trustbridge.app.ui.auth

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Replay
import androidx.compose.material.icons.filled.Verified
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import com.trustbridge.app.ui.components.BrandLogo
import com.trustbridge.app.ui.components.GradientHeader
import com.trustbridge.app.ui.components.Pill
import com.trustbridge.app.ui.components.StatusBarScrim

/**
 * Shared look for Login and Register: gradient header (logo, title, why TrustBridge is safe)
 * with the form on a white card that overlaps it.
 */
@Composable
fun AuthLayout(
    title: String,
    subtitle: String,
    onBack: (() -> Unit)? = null,
    showTrustPoints: Boolean = true,
    form: @Composable ColumnScope.() -> Unit,
) {
    val scroll = rememberScrollState()
    androidx.compose.foundation.layout.Box(Modifier.fillMaxSize()) {
    Column(Modifier.fillMaxSize().verticalScroll(scroll).imePadding()) {
        GradientHeader(bottomPadding = 64) {
            if (onBack != null) {
                IconButton(onClick = onBack, modifier = Modifier.offset(x = (-12).dp)) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back", tint = Color.White)
                }
            } else {
                Spacer(Modifier.height(32.dp))
            }
            BrandLogo(56)
            Spacer(Modifier.height(16.dp))
            Text(title, color = Color.White, style = MaterialTheme.typography.headlineMedium)
            Text(subtitle, color = Color.White.copy(alpha = 0.8f), style = MaterialTheme.typography.bodyLarge)
            if (showTrustPoints) {
                Spacer(Modifier.height(16.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    Pill("Verified users", Icons.Filled.Verified)
                    Pill("Money held", Icons.Filled.Lock)
                    Pill("Refunds", Icons.Filled.Replay)
                }
            }
        }
        Card(
            elevation = CardDefaults.cardElevation(defaultElevation = 6.dp),
            modifier = Modifier.padding(horizontal = 16.dp).offset(y = (-40).dp).fillMaxWidth(),
        ) {
            Column(Modifier.padding(20.dp), content = form)
        }
        Spacer(Modifier.navigationBarsPadding())
    }
    StatusBarScrim(scroll)
    }
}

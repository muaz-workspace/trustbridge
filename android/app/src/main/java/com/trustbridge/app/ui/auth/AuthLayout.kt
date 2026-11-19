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
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Replay
import androidx.compose.material.icons.filled.Verified
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.unit.dp
import com.trustbridge.app.ui.components.BrandMark
import com.trustbridge.app.ui.components.OutlinedCard
import com.trustbridge.app.ui.theme.Navy

/**
 * Shared flat look for Login, Register and Forgot password: brand mark and name at the top,
 * then the screen title (left out when null: the subtitle then sits under the brand as a tagline), then the form inside an outlined card on the page background.
 * [banner] (Login only) replaces the three small trust points with one sliding banner.
 * The status bar icons follow the system theme (enableEdgeToEdge in MainActivity), so nothing is set here.
 */
@Composable
fun AuthLayout(
    title: String?,
    subtitle: String,
    onBack: (() -> Unit)? = null,
    showTrustPoints: Boolean = true,
    banner: (@Composable () -> Unit)? = null,
    form: @Composable ColumnScope.() -> Unit,
) {
    val scroll = rememberScrollState()
    Column(
        Modifier
            .fillMaxSize()
            .verticalScroll(scroll)
            .statusBarsPadding()
            .imePadding()
            .padding(horizontal = 16.dp),
    ) {
        if (onBack != null) {
            IconButton(onClick = onBack, modifier = Modifier.offset(x = (-12).dp)) {
                Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back", tint = MaterialTheme.colorScheme.onSurface)
            }
        } else {
            Spacer(Modifier.height(24.dp))
        }
        // Brand mark + name; Navy on the light page, onSurface on the dark page
        Row(verticalAlignment = Alignment.CenterVertically) {
            BrandMark(40)
            Spacer(Modifier.width(12.dp))
            Text(
                "TrustBridge",
                style = MaterialTheme.typography.titleLarge,
                color = if (isSystemInDarkTheme()) MaterialTheme.colorScheme.onSurface else Navy,
            )
        }
        Spacer(Modifier.height(if (title != null) 24.dp else 12.dp))
        if (title != null) {
            Text(title, color = MaterialTheme.colorScheme.onSurface, style = MaterialTheme.typography.headlineMedium)
        }
        Text(subtitle, color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.bodyLarge)
        if (banner != null) {
            Spacer(Modifier.height(16.dp))
            banner()
        } else if (showTrustPoints) {
            Spacer(Modifier.height(16.dp))
            TrustPoint(Icons.Filled.Verified, "Verified users")
            TrustPoint(Icons.Filled.Lock, "Money held")
            TrustPoint(Icons.Filled.Replay, "Refunds")
        }
        Spacer(Modifier.height(24.dp))
        OutlinedCard(Modifier.fillMaxWidth()) {
            Column(Modifier.padding(20.dp), content = form)
        }
        Spacer(Modifier.height(24.dp))
        Spacer(Modifier.navigationBarsPadding())
    }
}

/** One plain row: small muted icon and text. */
@Composable
private fun TrustPoint(icon: ImageVector, text: String) {
    Row(Modifier.padding(vertical = 3.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        Icon(icon, contentDescription = null, tint = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.size(16.dp))
        Text(text, color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.bodyMedium)
    }
}

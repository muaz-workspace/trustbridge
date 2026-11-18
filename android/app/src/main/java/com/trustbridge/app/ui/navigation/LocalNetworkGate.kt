package com.trustbridge.app.ui.navigation

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Button
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import com.trustbridge.app.BuildConfig

/**
 * Android 17 (API 37) blocks connections to the LOCAL network (10.x, 192.168.x, ...) unless the
 * user allows "local network access". During development our backend runs on the Mac
 * (10.0.2.2 from the emulator, or the Mac's Wi-Fi IP from a real phone), so we must ask.
 *
 * A real deployed server on a public HTTPS address does not need this; then this gate does nothing.
 */
@Composable
fun LocalNetworkGate(content: @Composable () -> Unit) {
    val context = LocalContext.current
    var allowed by remember { mutableStateOf(!needsLocalNetworkPermission(context)) }
    var askedOnce by remember { mutableStateOf(false) }

    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        allowed = granted
        askedOnce = true
    }

    if (allowed) {
        content()
        return
    }

    // Ask straight away the first time; if refused, explain why and offer to ask again.
    LaunchedEffect(Unit) { launcher.launch(LOCAL_NETWORK_PERMISSION) }

    if (askedOnce) {
        Column(
            Modifier.fillMaxSize().padding(32.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp, Alignment.CenterVertically),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Text("Allow local network access", style = MaterialTheme.typography.titleLarge)
            Text(
                "This test build talks to the TrustBridge server on your computer " +
                    "(${Uri.parse(BuildConfig.API_BASE_URL).host}). Android needs your permission for that.",
                textAlign = TextAlign.Center,
            )
            Button(shape = MaterialTheme.shapes.small, onClick = { launcher.launch(LOCAL_NETWORK_PERMISSION) }) { Text("Allow") }
        }
    }
}

private const val LOCAL_NETWORK_PERMISSION = Manifest.permission.ACCESS_LOCAL_NETWORK

private fun needsLocalNetworkPermission(context: Context): Boolean {
    if (Build.VERSION.SDK_INT < 37) return false
    if (!isLocalAddress(Uri.parse(BuildConfig.API_BASE_URL).host.orEmpty())) return false
    return ContextCompat.checkSelfPermission(context, LOCAL_NETWORK_PERMISSION) != PackageManager.PERMISSION_GRANTED
}

/** Private / emulator addresses that count as "local network". */
private fun isLocalAddress(host: String): Boolean {
    if (host == "localhost" || host.startsWith("127.") || host.startsWith("10.") || host.startsWith("192.168.")) return true
    val parts = host.split(".").mapNotNull { it.toIntOrNull() }
    return parts.size == 4 && parts[0] == 172 && parts[1] in 16..31
}

package com.trustbridge.app

import android.os.Bundle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Surface
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import com.trustbridge.app.ui.navigation.LocalNetworkGate
import com.trustbridge.app.ui.navigation.TrustBridgeNavHost
import com.trustbridge.app.ui.theme.TrustBridgeTheme
import androidx.fragment.app.FragmentActivity

/** FragmentActivity (a ComponentActivity that can host fragments) because the fingerprint prompt needs it. */
class MainActivity : FragmentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        val container = (application as TrustBridgeApp).container

        setContent {
            TrustBridgeTheme {
                Surface(Modifier.fillMaxSize()) { LocalNetworkGate {
                    // null = still checking whether a token is saved (splash)
                    var loggedIn by remember { mutableStateOf<Boolean?>(null) }
                    LaunchedEffect(Unit) { loggedIn = container.authRepository.hasSavedSession() }

                    when (val start = loggedIn) {
                        null -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
                        else -> TrustBridgeNavHost(container, startLoggedIn = start)
                    }
                } }
            }
        }
    }
}

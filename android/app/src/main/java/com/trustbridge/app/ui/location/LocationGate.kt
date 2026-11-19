package com.trustbridge.app.ui.location

import android.Manifest
import android.content.Intent
import android.net.Uri
import android.provider.Settings
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.LocationOn
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import com.trustbridge.app.data.ProfileRepository
import com.trustbridge.app.data.api.ApiResult
import kotlinx.coroutines.launch
import java.time.Duration
import java.time.Instant

/**
 * When this app session last sent a GPS location to the server. Kept in memory only, so it is
 * empty again every time the app is started (= a new session) or the user logs out.
 */
object LocationSession {
    /** Detect again when the app comes back after this long (server accepts up to 2 hours). */
    val REFRESH_AFTER: Duration = Duration.ofMinutes(60)

    var lastDetectedAt: Instant? = null
        private set

    fun detected(now: Instant = Instant.now()) { lastDetectedAt = now }

    /** Tip for testers: an emulator's GPS starts in California, which the server refuses ("not in Malaysia"). */
    const val EMULATOR_TIP = "On an emulator: open ⋯ (Extended controls) > Location, choose a place in Malaysia (e.g. Kajang), tap Set location, then Try again."

    /** Debug builds (incl. the demo APK) add [EMULATOR_TIP] to the "not in Malaysia" message. Plain Kotlin, unit-tested. */
    fun explain(message: String?, debug: Boolean = com.trustbridge.app.BuildConfig.DEBUG): String? =
        if (debug && message?.contains("not in Malaysia") == true) "$message $EMULATOR_TIP" else message

    /** Shown when the server's limit (10 location updates per hour) is reached and no fresh location is saved. */
    const val TOO_MANY_MESSAGE = "Too many location checks in the last hour. Please wait a few minutes, then tap Try again."

    /**
     * The server refused a new location because of its rate limit (HTTP 429). That is fine if the location it
     * already has was detected less than [REFRESH_AFTER] ago: the server rule (fresh location to create or join
     * a deal) is still met. Plain Kotlin, unit-tested in LocationGateTest.
     */
    fun serverLocationStillFresh(serverDetectedAt: Instant?, now: Instant = Instant.now()): Boolean =
        serverDetectedAt != null && !needsDetect(serverDetectedAt, now)
    fun reset() { lastDetectedAt = null }

    /** Plain Kotlin, unit-tested in LocationGateTest. */
    fun needsDetect(last: Instant? = lastDetectedAt, now: Instant = Instant.now()): Boolean =
        last == null || Duration.between(last, now) >= REFRESH_AFTER
}

/**
 * MANDATORY location, detected in the background: the phone's GPS location is detected and sent to
 * the server once per session (and again when the app comes back after 60 minutes), without covering
 * the app. Only if it FAILS (no precise permission, GPS off, fake GPS, outside Malaysia) does this
 * cover the whole app, with Try again / Open Settings / Log out, until a location is detected.
 * The user only has to allow the permission the first time (Android's own dialog).
 *
 * The server enforces the same rule (no fresh location -> cannot create / join a deal), so this
 * screen is for the user's convenience, not the only protection.
 */
@Composable
fun LocationGate(profile: ProfileRepository, onLogout: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var needed by remember { mutableStateOf(LocationSession.needsDetect()) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var permissionMissing by remember { mutableStateOf(false) }
    // True once detection has failed: from then on the app stays covered until it succeeds,
    // also while "Try again" is running (so the screen does not flash away and back).
    var blocking by remember { mutableStateOf(false) }
    var askLogout by remember { mutableStateOf(false) } // "Log out?" dialog
    fun fail(message: String?) { error = LocationSession.explain(message); blocking = true }

    // Coming back from the background (or from Settings): is the location still fresh?
    LifecycleEventEffect(Lifecycle.Event.ON_RESUME) {
        if (LocationSession.needsDetect()) needed = true
    }

    if (!needed) return

    fun detect() {
        if (busy) return
        busy = true; error = null
        scope.launch {
            try {
                val p = AreaLocator.currentPosition(context)
                when (val r = profile.setArea(p.latitude, p.longitude)) {
                    is ApiResult.Success -> { LocationSession.detected(); needed = false; blocking = false }
                    is ApiResult.Error -> if (r.code == 429) {
                        // Rate limit: carry on if the location saved on the server is still fresh.
                        val saved = (profile.me() as? ApiResult.Success)?.data?.locationUpdatedAt
                            ?.let { com.trustbridge.app.ui.deals.parseInstant(it) }
                        if (LocationSession.serverLocationStillFresh(saved)) {
                            LocationSession.detected(saved!!); needed = false; blocking = false
                        } else {
                            fail(LocationSession.TOO_MANY_MESSAGE)
                        }
                    } else {
                        fail(r.fieldErrors["latitude"] ?: r.message)
                    }
                }
            } catch (e: AreaLocator.AreaError) {
                fail(e.message)
            } catch (e: SecurityException) {
                permissionMissing = true
                fail("Precise location permission is needed.")
            }
            busy = false
        }
    }

    // Precise is required: with "Approximate" Android never uses the GPS chip (see AreaLocator).
    // If the user already chose Approximate, Android shows its own "Change to precise?" dialog.
    val askPermission = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { granted ->
        if (granted[Manifest.permission.ACCESS_FINE_LOCATION] == true) { permissionMissing = false; detect() }
        else {
            permissionMissing = true
            fail(
                "TrustBridge needs PRECISE location (GPS) to continue. Choose \"Precise\" when asked, " +
                    "or open Settings > Permissions > Location and turn on \"Use precise location\"."
            )
        }
    }

    fun start() {
        if (AreaLocator.hasFine(context)) { permissionMissing = false; detect() }
        else askPermission.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION))
    }

    // Start straight away: no button to press when everything is allowed.
    LaunchedEffect(needed) { if (needed) start() }

    // While detecting normally, the app stays usable: nothing is drawn.
    if (!blocking) return

    Column(
        Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background).padding(32.dp),
        verticalArrangement = Arrangement.spacedBy(16.dp, Alignment.CenterVertically),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        Icon(Icons.Filled.LocationOn, null, tint = MaterialTheme.colorScheme.primary, modifier = Modifier.size(56.dp))
        Text(
            if (error == null) "Detecting your location…" else "Location needed",
            style = MaterialTheme.typography.titleLarge, textAlign = TextAlign.Center,
        )
        Text(
            "TrustBridge checks your town and state with GPS every time you open the app, e.g. \"Kajang, Selangor\". " +
                "The other person in your deal sees only that, never your exact location.",
            style = MaterialTheme.typography.bodyMedium, textAlign = TextAlign.Center,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
        )

        if (busy || error == null) {
            CircularProgressIndicator()
        } else {
            Text(error!!, color = MaterialTheme.colorScheme.error, textAlign = TextAlign.Center)
            Button(shape = MaterialTheme.shapes.small, onClick = ::start, modifier = Modifier.fillMaxWidth()) { Text("Try again") }
            OutlinedButton(
                shape = MaterialTheme.shapes.small,
                onClick = {
                    // No permission -> this app's settings page. Location off -> the phone's location settings.
                    val intent = if (permissionMissing) {
                        Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", context.packageName, null))
                    } else {
                        Intent(Settings.ACTION_LOCATION_SOURCE_SETTINGS)
                    }
                    context.startActivity(intent)
                },
                modifier = Modifier.fillMaxWidth(),
            ) { Text("Open Settings") }
            TextButton(shape = MaterialTheme.shapes.small, onClick = { askLogout = true }) { Text("Log out") }
        }
    }
    if (askLogout) {
        com.trustbridge.app.ui.components.ConfirmLogoutDialog(
            onConfirm = { askLogout = false; onLogout() },
            onDismiss = { askLogout = false },
        )
    }
}

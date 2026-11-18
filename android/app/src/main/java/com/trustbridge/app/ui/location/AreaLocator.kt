package com.trustbridge.app.ui.location

import android.Manifest
import android.annotation.SuppressLint
import android.content.Context
import android.content.pm.PackageManager
import android.location.Location
import android.location.LocationManager
import android.os.Build
import android.os.CancellationSignal
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import androidx.core.location.LocationManagerCompat
import kotlinx.coroutines.launch
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withTimeoutOrNull
import java.time.Duration
import java.time.Instant
import kotlin.coroutines.resume

/**
 * Location from the phone's GPS, so the other party can trust it (the user cannot type it).
 *
 *  1. Ask for PRECISE location permission. "Approximate" is not enough: Android then never uses the GPS
 *     chip (only Wi-Fi / mobile network guesses), so it would not really be "from GPS".
 *  2. Get ONE fresh position from the GPS chip (fallback: Android's fused location). Fake GPS apps
 *     ("mock location") are refused.
 *  3. Send the coordinates once to the server (PUT /api/me/location).
 *  4. The SERVER turns them into "Kajang, Selangor" (AreaResolver.php) and saves only that text.
 *     The coordinates are never stored, so nobody can see where the user lives.
 */
object AreaLocator {

    class AreaError(message: String) : Exception(message)

    /** An old cached position is only used if it is at most this old. */
    private val MAX_AGE: Duration = Duration.ofMinutes(10)

    /** Step 2. Needs PRECISE location permission. Throws [AreaError] with a message for the user. */
    @SuppressLint("MissingPermission") // checked by the caller (LocationGate / rememberShareArea)
    suspend fun currentPosition(context: Context): Location {
        if (!hasFine(context)) throw SecurityException("Precise location permission is needed")
        val lm = context.getSystemService(LocationManager::class.java)
        if (!LocationManagerCompat.isLocationEnabled(lm)) throw AreaError("Location is turned off. Turn it on in the phone's Settings and try again.")

        val location = withTimeoutOrNull(20_000) { oneFix(context, lm, LocationManager.GPS_PROVIDER) } // the GPS chip
            ?: fusedProvider(lm)?.let { withTimeoutOrNull(10_000) { oneFix(context, lm, it) } }     // GPS + Wi-Fi mix
            ?: recentLastKnown(lm)
            ?: throw AreaError("Could not get a GPS position. Try again outdoors or near a window.")

        if (isMock(location)) throw AreaError("A fake GPS app is on. Turn it off to detect your real location.")
        return location
    }

    /** "Fake GPS" apps mark their positions as mock; a real GPS position is not. */
    fun isMock(location: Location): Boolean =
        if (Build.VERSION.SDK_INT >= 31) location.isMock else @Suppress("DEPRECATION") location.isFromMockProvider

    /** Android 12+ has a "fused" provider (GPS + Wi-Fi + cell). Older phones: null. */
    private fun fusedProvider(lm: LocationManager): String? =
        if (Build.VERSION.SDK_INT >= 31 && lm.hasProvider(LocationManager.FUSED_PROVIDER)) LocationManager.FUSED_PROVIDER else null

    @SuppressLint("MissingPermission")
    private suspend fun oneFix(context: Context, lm: LocationManager, provider: String): Location? {
        if (!lm.isProviderEnabled(provider)) return null
        return suspendCancellableCoroutine { cont ->
            val signal = CancellationSignal()
            cont.invokeOnCancellation { signal.cancel() }
            LocationManagerCompat.getCurrentLocation(lm, provider, signal, ContextCompat.getMainExecutor(context)) { cont.resume(it) }
        }
    }

    @SuppressLint("MissingPermission")
    private fun recentLastKnown(lm: LocationManager): Location? =
        lm.getProviders(true)
            .mapNotNull { runCatching { lm.getLastKnownLocation(it) }.getOrNull() }
            .maxByOrNull { it.time }
            ?.takeIf { Duration.between(Instant.ofEpochMilli(it.time), Instant.now()) <= MAX_AGE }

    fun hasFine(context: Context) =
        ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED

    /**
     * "detected today" / "detected 3 days ago" for the line under a name. Plain Kotlin, unit-tested in AreaLocatorTest.
     * Null when the time is unknown.
     */
    fun detectedLabel(detectedAt: Instant?, now: Instant = Instant.now()): String? {
        if (detectedAt == null) return null
        val days = Duration.between(detectedAt, now).toDays()
        return when {
            days <= 0 -> "detected today"
            days == 1L -> "detected yesterday"
            days < 30 -> "detected $days days ago"
            days < 60 -> "detected 1 month ago"
            else -> "detected ${days / 30} months ago"
        }
    }
}

/**
 * The whole "Detect my location" flow as one function to call from a button:
 * explain dialog -> permission -> GPS -> [onPosition] with latitude/longitude (the screen sends them to the server).
 * There is no text box: the area always comes from GPS.
 */
class ShareAreaFlow(val start: () -> Unit, val busy: Boolean)

@Composable
fun rememberShareArea(onPosition: (latitude: Double, longitude: Double) -> Unit): ShareAreaFlow {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var explain by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }

    fun locate() {
        busy = true
        scope.launch {
            try {
                val p = AreaLocator.currentPosition(context)
                onPosition(p.latitude, p.longitude)
            } catch (e: AreaLocator.AreaError) {
                error = e.message
            } catch (e: SecurityException) {
                error = "Location permission is needed to detect your area."
            }
            busy = false
        }
    }

    val askPermission = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { granted ->
        if (granted[Manifest.permission.ACCESS_FINE_LOCATION] == true) locate()
        else error = "TrustBridge needs PRECISE location (GPS). Choose \"Precise\" when asked, or allow it in the phone's Settings."
    }

    val start = { explain = true }

    if (explain) {
        AlertDialog(
            onDismissRequest = { explain = false },
            title = { Text("Detect your location?") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(
                        "TrustBridge uses your phone's GPS to find your town and state, e.g. \"Kajang, Selangor\". " +
                            "People in your deals see only that, never your exact location or address.",
                        style = MaterialTheme.typography.bodyMedium,
                    )
                    Text(
                        "It comes from GPS and cannot be typed, so the other person can trust it.",
                        style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                }
            },
            confirmButton = {
                TextButton(shape = MaterialTheme.shapes.small, onClick = {
                    explain = false
                    if (AreaLocator.hasFine(context)) locate()
                    else askPermission.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION))
                }) { Text("Detect") }
            },
            dismissButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { explain = false }) { Text("Cancel") } },
        )
    }

    error?.let { msg ->
        AlertDialog(
            onDismissRequest = { error = null },
            title = { Text("Could not detect your location") },
            text = { Text(msg) },
            confirmButton = { TextButton(shape = MaterialTheme.shapes.small, onClick = { error = null }) { Text("OK") } },
        )
    }

    return ShareAreaFlow(start, busy)
}

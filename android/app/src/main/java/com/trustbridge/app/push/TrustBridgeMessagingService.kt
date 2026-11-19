package com.trustbridge.app.push

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import com.trustbridge.app.MainActivity
import com.trustbridge.app.R
import com.trustbridge.app.TrustBridgeApp
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.launch

/**
 * Firebase calls this when a push notification arrives, or when this phone gets its token.
 *
 * The backend sends DATA messages: { title, body, deal_id? }. We build the notification ourselves,
 * so tapping it opens the right deal through the same trustbridge://deals/{id} link that the
 * Stripe return page uses.
 */
class TrustBridgeMessagingService : FirebaseMessagingService() {

    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.IO)

    /** Firebase gives us this phone's token (after register(), or when it changes). */
    override fun onRegistered(token: String) {
        val registrar = (application as TrustBridgeApp).container.pushRegistrar
        scope.launch { registrar.onToken(token) }
    }

    override fun onMessageReceived(message: RemoteMessage) {
        val title = message.data["title"] ?: return
        val body = message.data["body"].orEmpty()
        show(this, title, body, message.data["deal_id"]?.toLongOrNull(), openChat = message.data["screen"] == "chat")
    }

    companion object {
        const val CHANNEL_ID = "deals"

        /** Android 8+: notifications must belong to a channel (the user can mute it in Settings). */
        fun createChannel(context: Context) {
            val channel = NotificationChannel(CHANNEL_ID, "Deal updates", NotificationManager.IMPORTANCE_HIGH).apply {
                description = "Payments, shipping, disputes and payouts for your deals"
            }
            context.getSystemService(NotificationManager::class.java).createNotificationChannel(channel)
        }

        fun show(context: Context, title: String, body: String, dealId: Long?, openChat: Boolean = false) {
            // Without permission (Android 13+ and the user said no) we simply don't show it.
            if (ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) return

            val open = if (dealId != null) {
                Intent(Intent.ACTION_VIEW, Uri.parse("trustbridge://deals/$dealId" + if (openChat) "/chat" else "")).setPackage(context.packageName)
            } else {
                Intent(context, MainActivity::class.java)
            }
            val tap = PendingIntent.getActivity(
                context, (dealId ?: 0L).toInt(), open,
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
            )

            val notification = NotificationCompat.Builder(context, CHANNEL_ID)
                .setSmallIcon(R.drawable.ic_notification)
                .setContentTitle(title)
                .setContentText(body)
                .setStyle(NotificationCompat.BigTextStyle().bigText(body)) // long texts are not cut off
                .setContentIntent(tap)
                .setAutoCancel(true)
                .setPriority(NotificationCompat.PRIORITY_HIGH)
                .build()

            // One notification per deal: a newer update replaces the older one.
            NotificationManagerCompat.from(context).notify((dealId ?: System.currentTimeMillis()).toInt(), notification)
        }
    }
}

package com.trustbridge.app

import android.app.Application
import com.trustbridge.app.push.TrustBridgeMessagingService

class TrustBridgeApp : Application() {
    lateinit var container: AppContainer
        private set

    override fun onCreate() {
        super.onCreate()
        container = AppContainer(this)
        TrustBridgeMessagingService.createChannel(this)
    }
}

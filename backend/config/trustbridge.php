<?php

/*
| TrustBridge business settings.
*/
return [

    // Seller must ship within this many days after the buyer paid (deal FUNDS_HELD).
    // If not, the buyer is refunded automatically (deals:process-deadlines).
    'dispatch_days' => (int) env('TRUSTBRIDGE_DISPATCH_DAYS', 5),

    // "Refund after return" (admin dispute decision): the buyer must send the item back within return_days,
    // otherwise the money is released to the seller. Once it is sent back, the seller has return_check_days
    // to confirm it arrived or report a problem; if they do neither, the buyer is refunded automatically.
    'return_days' => (int) env('TRUSTBRIDGE_RETURN_DAYS', 5),
    'return_check_days' => (int) env('TRUSTBRIDGE_RETURN_CHECK_DAYS', 3),

    // Creating or joining a deal needs a GPS location detected within this many minutes.
    // The app detects it automatically every time it opens (LocationGate.kt), so this is normally always true.
    'location_max_age_minutes' => (int) env('TRUSTBRIDGE_LOCATION_MAX_AGE_MINUTES', 120),

    // Android App Links: lets https://<this server>/join/ABC123 open the TrustBridge app directly
    // (served at /.well-known/assetlinks.json). The fingerprint is the SHA-256 of the key that signs
    // the APK; get it with:  keytool -list -v -keystore ~/.android/debug.keystore -storepass android
    // Several fingerprints (debug + release) can be given, separated by commas.
    // Shown on the police report pack: how the police / a court can ask TrustBridge for a user's verified identity.
    'authority_contact' => env('TRUSTBRIDGE_AUTHORITY_CONTACT', 'the TrustBridge admin team, in writing, quoting the case reference above'),

    'android_package' => env('ANDROID_PACKAGE', 'com.trustbridge.app'),
    'android_cert_sha256' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANDROID_CERT_SHA256', ''))))),

];

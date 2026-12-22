<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | Credentials for the outside services TrustBridge uses: Stripe, Google
    | sign-in and Firebase push. Secrets come from .env, never from Git.
    |
    */

    // Stripe (TEST MODE ONLY). Keys live in .env, never in Git.
    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'), // from "stripe listen"
        'currency' => 'myr',
    ],

    // Firebase Cloud Messaging (push notifications). The key file is NOT in Git (storage/app is ignored).
    // Without it, notifications are only written to the log (LogPushSender).
    // "Sign in with Google": the WEB client ID from Firebase > Authentication > Google (not a secret).
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS', storage_path('app/firebase-service-account.json')),
    ],

];

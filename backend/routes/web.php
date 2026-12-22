<?php

use App\Http\Controllers\Admin\PrivateFileController;
use App\Http\Controllers\Web\AppReturnController;
use App\Http\Controllers\Web\SiteController;
use Illuminate\Support\Facades\Route;

// Public website: home page + the demo APK (storage/app/private/apk/TrustBridge-demo.apk, not in Git).
Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/download', [SiteController::class, 'download'])->name('apk.download');

// Private files for the Filament admin panel. 'auth' = must be logged in (admin session);
// the controller then checks that the user is an admin.
Route::middleware('auth')->prefix('admin/private')->group(function () {
    Route::get('/verifications/{verification}/{file}', [PrivateFileController::class, 'verification'])
        ->whereIn('file', ['ic-front', 'ic-back', 'face-video'])
        ->name('admin.private.verification');

    Route::get('/{type}/{id}', [PrivateFileController::class, 'dealFile'])
        ->whereIn('type', array_keys(PrivateFileController::DEAL_FILES)) // every type the controller knows
        ->whereNumber('id')
        ->name('admin.private.deal-file');
});

// Stripe Checkout returns the buyer's browser here. Shows a "Back to TrustBridge" button only;
// it never changes the deal (only the verified webhook does).
Route::get('/payment/{deal}/{result}', [AppReturnController::class, 'payment'])
    ->whereNumber('deal')
    ->whereIn('result', ['success', 'cancelled'])
    ->name('payment.return');

// Share link for a deal: https://<server>/join/ABC123 (sent on WhatsApp, or inside the QR code).
// If the app is installed, Android opens it straight away (App Links); otherwise this page shows the code
// and an "Open in TrustBridge" button. The page shows NO deal details: anyone can open this URL.
Route::get('/join/{code}', [AppReturnController::class, 'join'])
    ->where('code', '[A-Za-z0-9]{6}')
    ->name('deal.join');

// Android App Links proof: tells Android that our app may open links to this website.
Route::get('/.well-known/assetlinks.json', [AppReturnController::class, 'assetLinks']);

<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DealChatController;
use App\Http\Controllers\Api\DealController;
use App\Http\Controllers\Api\DealFileController;
use App\Http\Controllers\Api\DetailRequestController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\DisputeController;
use App\Http\Controllers\Api\InboxController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PayoutController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReceiptController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReportPackController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\StripeWebhookController;
use App\Http\Controllers\Api\VerificationController;
use Illuminate\Support\Facades\Route;

/*
| All routes here start with /api and return JSON.
|
| Middleware we use:
|   auth:sanctum       -> must send "Authorization: Bearer <token>"
|   not.suspended      -> suspended users are blocked   (App\Http\Middleware\EnsureNotSuspended)
|   identity.verified  -> only verified users           (App\Http\Middleware\EnsureVerified)
|   signed             -> URL must carry a valid, unexpired signature
*/

// ---------- Public ----------
// throttle:10,1 = max 10 requests per minute per IP (slows down password guessing)
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/auth/google', [AuthController::class, 'google']); // "Sign in with Google" (ID token from the app)
});

// Forgot password: 6-digit code by email (PasswordResetService). Each route has its own counter (3rd value).
// Guessing is also stopped by the service: 5 wrong codes and the code is gone.
Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1,forgot');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1,reset');

// Stripe calls this. No token: it is protected by the Stripe signature check instead.
Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

// Photo links handed out inside deal JSON (see DealFileController). No token: signed URL instead.
Route::middleware('signed')->prefix('files')->name('files.')->group(function () {
    Route::get('/deal-photos/{photo}', [DealFileController::class, 'dealPhoto'])->name('deal-photo');
    Route::get('/shipments/{shipment}', [DealFileController::class, 'shipmentProof'])->name('shipment-proof');
    Route::get('/unboxing-videos/{shipment}', [DealFileController::class, 'unboxingVideo'])->name('unboxing-video');
    Route::get('/dispute-evidence/{evidence}', [DealFileController::class, 'disputeEvidence'])->name('dispute-evidence');
    Route::get('/return-proofs/{dispute}', [DealFileController::class, 'returnProof'])->name('return-proof');
    Route::get('/police-reports/{report}', [DealFileController::class, 'policeReport'])->name('police-report');
    Route::get('/chat-photos/{message}', [DealFileController::class, 'chatPhoto'])->name('chat-photo');
    Route::get('/detail-ic/{detailRequest}', [DetailRequestController::class, 'icPhoto'])->name('detail-ic');
    Route::get('/avatars/{user}', [ProfileController::class, 'avatar'])->name('avatar');
    Route::get('/receipts/{deal}', [ReceiptController::class, 'show'])->name('receipt');
    Route::get('/report-packs/{deal}/{user}', [ReportPackController::class, 'show'])->name('report-pack');
});

// ---------- Logged-in users ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // A14 Profile
    Route::get('/me/summary', [ProfileController::class, 'summary']);
    Route::put('/me', [ProfileController::class, 'update']);
    Route::put('/me/password', [ProfileController::class, 'password'])->middleware('throttle:10,1');
    Route::post('/me/avatar', [ProfileController::class, 'uploadAvatar']);
    Route::delete('/me/avatar', [ProfileController::class, 'deleteAvatar']);
    // Approximate area ("Shah Alam, Selangor") shown to the other party. Text only, never GPS coordinates.
    // GPS: max 30 attempts per hour (stops trying out coordinates); the controller also allows only 10 SAVED updates per hour,
    // so failed attempts (e.g. an emulator still at its default US location) do not use up the 10.
    Route::put('/me/location', [ProfileController::class, 'updateLocation'])->middleware('throttle:30,60');
    Route::delete('/me/location', [ProfileController::class, 'deleteLocation']);
    Route::get('/users/{user}/profile', [ProfileController::class, 'show'])->whereNumber('user');
    Route::post('/users/{user}/report', [ReportController::class, 'store'])->whereNumber('user')->middleware('throttle:10,1');

    // Push notifications: the app registers this phone's Firebase token (and removes it on logout)
    Route::post('/devices', [DeviceController::class, 'store']);
    Route::delete('/devices', [DeviceController::class, 'destroy']);

    // Notification inbox (every push is saved here)
    Route::get('/notifications', [InboxController::class, 'index']);
    Route::post('/notifications/read', [InboxController::class, 'markAllRead']);

    // Identity verification - for users who are NOT verified yet
    Route::get('/verification', [VerificationController::class, 'show']);
    Route::post('/verification', [VerificationController::class, 'store'])->middleware('not.suspended');

    // Viewing and cancelling my deals - allowed even when suspended
    // (a suspended user can still see their deals and back out before payment).
    Route::get('/deals', [DealController::class, 'index']);
    Route::get('/deals/{deal}', [DealController::class, 'show'])->whereNumber('deal');
    Route::post('/deals/{deal}/cancel', [DealController::class, 'cancel'])->whereNumber('deal');
    Route::post('/deals/{deal}/confirm', [DealController::class, 'confirm'])->whereNumber('deal');

    // After payment: shipping and disputes (allowed even when suspended, so a deal that
    // already holds money can still finish; the admin can step in through the dispute).
    Route::post('/deals/{deal}/ship', [DealController::class, 'ship'])->whereNumber('deal');
    Route::post('/deals/{deal}/unboxing', [DealController::class, 'unboxing'])->whereNumber('deal'); // buyer, before confirm / dispute
    Route::post('/deals/{deal}/dispute', [DealController::class, 'dispute'])->whereNumber('deal');
    Route::post('/disputes/{dispute}/respond', [DisputeController::class, 'respond'])->whereNumber('dispute');
    // Chat between buyer and seller (+ agreements during a dispute). Allowed when suspended too: the deal must be able to finish.
    Route::get('/deals/{deal}/messages', [DealChatController::class, 'index'])->whereNumber('deal');
    Route::post('/deals/{deal}/messages', [DealChatController::class, 'store'])->whereNumber('deal');
    Route::post('/deals/{deal}/messages/read', [DealChatController::class, 'read'])->whereNumber('deal');
    Route::post('/deals/{deal}/agreements', [DealChatController::class, 'propose'])->whereNumber('deal');
    Route::post('/agreements/{agreement}/{answer}', [DealChatController::class, 'answer'])
        ->whereNumber('agreement')->whereIn('answer', ['accept', 'decline', 'withdraw']);
    // Ask the admin for the other party's details (stage 1 name + phone, stage 2 IC)
    Route::get('/deals/{deal}/detail-requests', [DetailRequestController::class, 'index'])->whereNumber('deal');
    Route::post('/deals/{deal}/detail-requests', [DetailRequestController::class, 'store'])->whereNumber('deal');
    Route::post('/disputes/{dispute}/police', [DisputeController::class, 'police'])->whereNumber('dispute'); // police hold uploads
    Route::post('/evidence-requests/{evidenceRequest}/answer', [DisputeController::class, 'answer'])->whereNumber('evidenceRequest'); // admin asked for more
    // Refund after return (admin decision): buyer sends the item back, seller checks it
    Route::post('/deals/{deal}/return', [DealController::class, 'shipReturn'])->whereNumber('deal');
    Route::post('/deals/{deal}/return/received', [DealController::class, 'confirmReturn'])->whereNumber('deal');
    Route::post('/deals/{deal}/return/problem', [DealController::class, 'returnProblem'])->whereNumber('deal');

    // After the deal ended: rate the other party (once)
    Route::post('/deals/{deal}/review', [ReviewController::class, 'store'])->whereNumber('deal');

    // ---------- Verified and not suspended: create, join, pay ----------
    Route::middleware(['not.suspended', 'identity.verified'])->group(function () {
        Route::get('/payout', [PayoutController::class, 'show']);
        Route::put('/payout', [PayoutController::class, 'update']);

        Route::post('/deals', [DealController::class, 'store']);
        Route::get('/deals/code/{code}', [DealController::class, 'showByCode'])->where('code', '[A-Za-z0-9]{6}');
        Route::post('/deals/{deal}/accept', [DealController::class, 'accept'])->whereNumber('deal');
        Route::post('/deals/{deal}/pay', [DealController::class, 'pay'])->whereNumber('deal');
    });
});

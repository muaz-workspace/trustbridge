<?php

use App\Http\Controllers\Admin\PrivateFileController;
use App\Http\Controllers\Web\App;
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

/*
| Web app (/app/...): buyers and sellers use TrustBridge in a browser, as in the Android app.
| Same services and the same rules as the API (DealService, PaymentService, DealStateMachine...); only the
| login differs (a browser session instead of a Sanctum token). Verification (IC + face video) is done in the app only.
| Money actions (Pay, Yes release payment, Save bank account) ask for the password each time, where the app asks
| for the fingerprint.
*/
Route::prefix('app')->name('app.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [App\AuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [App\AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::get('/register', [App\AuthController::class, 'showRegister'])->name('register');
        Route::post('/register', [App\AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::get('/forgot-password', [App\AuthController::class, 'showForgot'])->name('password.forgot');
        Route::post('/forgot-password', [App\AuthController::class, 'forgot'])->middleware('throttle:5,1,forgot');
        Route::get('/reset-password', [App\AuthController::class, 'showReset'])->name('password.reset');
        Route::post('/reset-password', [App\AuthController::class, 'reset'])->middleware('throttle:10,1,reset');
        Route::post('/auth/google', [App\AuthController::class, 'google'])->middleware('throttle:10,1,google')->name('google');
    });

    Route::middleware(['auth', 'web.user'])->group(function () {
        Route::post('/logout', [App\AuthController::class, 'logout'])->name('logout');

        Route::get('/', [App\HomeController::class, 'home'])->name('home');
        Route::get('/phone', [App\AccountController::class, 'showPhone'])->name('phone');
        Route::put('/phone', [App\AccountController::class, 'savePhone']);
        Route::get('/location', [App\AccountController::class, 'showLocation'])->name('location');
        Route::post('/location', [App\AccountController::class, 'saveLocation'])->middleware('throttle:30,60');
        Route::get('/verification', [App\AccountController::class, 'verification'])->name('verification');
        Route::get('/notifications', [App\HomeController::class, 'notifications'])->name('notifications');

        // Deals: list, detail and every step (the services check who may do what)
        Route::get('/deals', [App\DealController::class, 'index'])->name('deals.index');
        Route::get('/deals/{deal}', [App\DealController::class, 'show'])->whereNumber('deal')->name('deals.show');
        Route::post('/deals/{deal}/cancel', [App\DealController::class, 'cancel'])->whereNumber('deal')->name('deals.cancel');
        Route::post('/deals/{deal}/ship', [App\DealStepController::class, 'ship'])->whereNumber('deal')->name('deals.ship');
        Route::post('/deals/{deal}/unboxing', [App\DealStepController::class, 'unboxing'])->whereNumber('deal')->name('deals.unboxing');
        Route::post('/deals/{deal}/confirm', [App\DealStepController::class, 'confirm'])->whereNumber('deal')->middleware('throttle:10,1')->name('deals.confirm');
        Route::post('/deals/{deal}/dispute', [App\DealStepController::class, 'dispute'])->whereNumber('deal')->name('deals.dispute');
        Route::post('/deals/{deal}/return', [App\DealStepController::class, 'shipReturn'])->whereNumber('deal')->name('deals.return');
        Route::post('/deals/{deal}/return/received', [App\DealStepController::class, 'confirmReturn'])->whereNumber('deal')->name('deals.return.received');
        Route::post('/deals/{deal}/return/problem', [App\DealStepController::class, 'returnProblem'])->whereNumber('deal')->name('deals.return.problem');
        Route::post('/deals/{deal}/review', [App\DealStepController::class, 'review'])->whereNumber('deal')->name('deals.review');

        Route::post('/disputes/{dispute}/respond', [App\DisputeController::class, 'respond'])->whereNumber('dispute')->name('disputes.respond');
        Route::post('/disputes/{dispute}/police', [App\DisputeController::class, 'police'])->whereNumber('dispute')->name('disputes.police');
        Route::post('/evidence-requests/{evidenceRequest}/answer', [App\DisputeController::class, 'answer'])->whereNumber('evidenceRequest')->name('evidence.answer');
        Route::post('/deals/{deal}/detail-requests', [App\DisputeController::class, 'detailRequest'])->whereNumber('deal')->name('deals.detail-requests');

        Route::get('/deals/{deal}/chat', [App\ChatController::class, 'messages'])->whereNumber('deal')->name('deals.chat');
        Route::post('/deals/{deal}/chat', [App\ChatController::class, 'send'])->whereNumber('deal')->middleware('throttle:30,1');
        Route::post('/deals/{deal}/agreements', [App\ChatController::class, 'propose'])->whereNumber('deal')->name('deals.agreements');
        Route::post('/agreements/{agreement}/{answer}', [App\ChatController::class, 'answer'])
            ->whereNumber('agreement')->whereIn('answer', ['accept', 'decline', 'withdraw'])->name('agreements.answer');

        Route::get('/users/{user}', [App\ProfileController::class, 'trustProfile'])->whereNumber('user')->name('users.show');
        Route::post('/users/{user}/report', [App\ProfileController::class, 'report'])->whereNumber('user')->middleware('throttle:10,1')->name('users.report');

        Route::get('/profile', [App\ProfileController::class, 'show'])->name('profile');
        Route::put('/profile', [App\ProfileController::class, 'update']);
        Route::put('/profile/password', [App\ProfileController::class, 'password'])->middleware('throttle:10,1')->name('profile.password');
        Route::post('/profile/avatar', [App\ProfileController::class, 'uploadAvatar'])->name('profile.avatar');
        Route::delete('/profile/avatar', [App\ProfileController::class, 'deleteAvatar']);

        // Same guards as the API: verified and not suspended to create, join, pay or save bank details
        Route::middleware(['not.suspended', 'identity.verified'])->group(function () {
            Route::get('/deals/new', [App\DealController::class, 'create'])->name('deals.create');
            Route::post('/deals', [App\DealController::class, 'store'])->name('deals.store');
            Route::get('/join', [App\DealController::class, 'joinForm'])->name('join');
            Route::get('/join/{code}', [App\DealController::class, 'preview'])->where('code', '[A-Za-z0-9]{6}')->name('join.preview');
            Route::post('/deals/{deal}/accept', [App\DealController::class, 'accept'])->whereNumber('deal')->name('deals.accept');
            Route::post('/deals/{deal}/pay', [App\DealController::class, 'pay'])->whereNumber('deal')->middleware('throttle:10,1')->name('deals.pay');
            Route::get('/payout', [App\ProfileController::class, 'payout'])->name('payout');
            Route::put('/payout', [App\ProfileController::class, 'savePayout'])->middleware('throttle:10,1');
        });
    });
});

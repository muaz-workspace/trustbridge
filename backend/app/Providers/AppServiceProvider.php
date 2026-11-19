<?php

namespace App\Providers;

use App\Contracts\GoogleTokenVerifier;
use App\Contracts\PaymentGateway;
use App\Services\Auth\GoogleIdTokenVerifier;
use App\Contracts\PushSender;
use App\Services\Push\FcmPushSender;
use App\Services\Push\LogPushSender;
use App\Services\Payments\StripePaymentGateway;
use Illuminate\Foundation\Console\ServeCommand;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Whenever code asks for a PaymentGateway, give it the Stripe one.
        // (Tests swap this for a fake gateway, so they never call Stripe.)
        $this->app->bind(PaymentGateway::class, fn () => new StripePaymentGateway(
            new StripeClient((string) config('services.stripe.secret'))
        ));

        // "Sign in with Google": checks Google ID tokens made for our Web client ID (tests use a fake).
        $this->app->bind(GoogleTokenVerifier::class, fn () => new GoogleIdTokenVerifier((string) config('services.google.client_id')));

        // Real push notifications once the Firebase key file exists; until then, only log them.
        $this->app->bind(PushSender::class, function () {
            $key = config('services.firebase.credentials');

            return is_file($key) ? new FcmPushSender($key) : new LogPushSender;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // "php artisan serve" removes most environment variables before starting PHP's server.
        // Let PHP_INI_SCAN_DIR through so "composer serve" can load php-dev/uploads.ini
        // (bigger upload limit for IC photos and the face video).
        ServeCommand::$passthroughVariables[] = 'PHP_INI_SCAN_DIR';

        // ---- Admin permissions (least privilege). Checked by Filament AND again inside the services. ----
        $super = User::ADMIN_SUPER;
        Gate::define('review-verifications', fn (User $u) => $u->hasAdminRole([$super, User::ADMIN_REVIEWER]));
        Gate::define('resolve-reports', fn (User $u) => $u->hasAdminRole([$super, User::ADMIN_REVIEWER]));
        Gate::define('moderate-users', fn (User $u) => $u->hasAdminRole([$super, User::ADMIN_REVIEWER]));
        Gate::define('move-money', fn (User $u) => $u->hasAdminRole([$super, User::ADMIN_FINANCE])); // refunds, releases, payouts
        Gate::define('manage-admins', fn (User $u) => $u->hasAdminRole([$super]));
        Gate::define('delete-users', fn (User $u) => $u->hasAdminRole([$super])); // cannot be undone
        Gate::define('release-contact-details', fn (User $u) => $u->hasAdminRole([$super, User::ADMIN_REVIEWER])); // name + phone to the other party
        Gate::define('disclose-to-authorities', fn (User $u) => $u->hasAdminRole([$super])); // IC + bank to police / court
    }
}

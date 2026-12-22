<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as FilamentLogin;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * TrustBridge has ONE sign in page for everyone: /app/login (App\Http\Controllers\Web\App\AuthController).
 * Filament still needs a login page of its own, so /admin/login just sends the browser there.
 * A staff member who opened an admin page first is brought back to it after signing in (Laravel's "intended" URL);
 * buyers and sellers go to /app. Filament and the Gates still check the staff role on every admin page.
 */
class Login extends FilamentLogin
{
    public function mount(): void
    {
        throw new HttpResponseException(redirect()->route('app.login'));
    }

    /** A browser tab still showing the old admin form: send it to the one sign in page instead of checking here. */
    public function authenticate(): ?LoginResponse
    {
        $this->redirect(route('app.login'));

        return null;
    }
}

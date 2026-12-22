<?php

namespace App\Http\Requests;

use App\Rules\MalaysianMobile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** New account: the same rules for POST /api/register (app) and POST /app/register (web app). */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', new MalaysianMobile], // e.g. 012-345 6789 or +60 12-345 6789; saved as +60123456789
            'password' => ['required', 'confirmed', Password::min(8)],   // needs password_confirmation too
            'device_name' => ['nullable', 'string', 'max:100'],          // app only
        ];
    }
}

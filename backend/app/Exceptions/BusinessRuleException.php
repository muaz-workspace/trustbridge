<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Thrown when a request is valid input but breaks a business rule,
 * e.g. "you already have a pending verification" or "deal cannot move
 * from SHIPPED to CANCELLED".
 *
 * Laravel calls render() automatically, so the app gets a clean JSON error:
 *   { "message": "...", "error_code": "VERIFICATION_PENDING" }
 * On the web app (/app/...) a form that breaks a rule goes back to the page with the message shown at the top;
 * opening a page that breaks a rule (e.g. someone else's deal) shows the error page with the status code.
 */
class BusinessRuleException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 409, // 409 Conflict = "not allowed in the current state"
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            abort_if($request->isMethod('GET'), $this->status, $this->getMessage());

            return back()->withInput($request->except(['password', 'password_confirmation']))
                ->with('error', $this->getMessage());
        }

        return response()->json([
            'message' => $this->getMessage(),
            'error_code' => $this->errorCode,
        ], $this->status);
    }
}

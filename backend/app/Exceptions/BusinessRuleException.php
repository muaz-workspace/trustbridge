<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Thrown when a request is valid input but breaks a business rule,
 * e.g. "you already have a pending verification" or (later) "deal cannot move
 * from SHIPPED to CANCELLED".
 *
 * Laravel calls render() automatically, so the app gets a clean JSON error:
 *   { "message": "...", "error_code": "VERIFICATION_PENDING" }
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

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'error_code' => $this->errorCode,
        ], $this->status);
    }
}

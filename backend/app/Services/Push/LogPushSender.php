<?php

namespace App\Services\Push;

use App\Contracts\PushSender;
use Illuminate\Support\Facades\Log;

/**
 * Used while Firebase is not set up: writes the notification to storage/logs/laravel.log instead
 * of sending it, so everything else keeps working.
 */
class LogPushSender implements PushSender
{
    public function send(string $token, string $title, string $body, array $data = []): string
    {
        Log::info("[push not sent: Firebase not configured] {$title} - {$body}", $data + ['token' => substr($token, 0, 12).'...']);

        return self::SENT;
    }
}

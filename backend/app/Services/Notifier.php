<?php

namespace App\Services;

use App\Contracts\PushSender;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a push notification to every phone of a user.
 * A failed notification must never break the action that caused it (payment, shipping, ...),
 * so all errors are caught and logged here.
 */
class Notifier
{
    public function __construct(private PushSender $sender) {}

    /** @param array<string, string|int> $data */
    public function notify(?User $user, string $title, string $body, array $data = []): void
    {
        if ($user === null) {
            return;
        }

        foreach ($user->deviceTokens()->get() as $device) {
            try {
                $result = $this->sender->send($device->token, $title, $body, array_map('strval', $data));

                if ($result === PushSender::INVALID_TOKEN) {
                    $device->delete(); // app uninstalled or token replaced
                }
            } catch (Throwable $e) {
                Log::warning("Push to user {$user->id} failed: {$e->getMessage()}");
            }
        }
    }
}

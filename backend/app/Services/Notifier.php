<?php

namespace App\Services;

use App\Contracts\PushSender;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Saves a message in the user's inbox, then sends it as a push notification to every phone of the user.
 * A failed notification must never break the action that caused it (payment, shipping, ...),
 * so errors in the inbox save and in every push are caught and logged here.
 */
class Notifier
{
    public function __construct(private PushSender $sender) {}

    /**
     * @param  array<string, string|int>  $data
     * @param  bool  $inbox  false = push only (chat messages, so they do not flood the inbox)
     */
    public function notify(?User $user, string $title, string $body, array $data = [], bool $inbox = true): void
    {
        if ($user === null) {
            return;
        }

        // Save to the inbox first, so a failing push can never lose the message.
        if ($inbox) {
            try {
                $user->inboxMessages()->create([
                    'title' => $title,
                    'body' => $body,
                    'deal_id' => $data['deal_id'] ?? null,
                    'screen' => $data['screen'] ?? null,
                ]);
            } catch (Throwable $e) {
                Log::warning("Inbox save for user {$user->id} failed: {$e->getMessage()}");
            }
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

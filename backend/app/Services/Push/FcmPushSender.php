<?php

namespace App\Services\Push;

use App\Contracts\PushSender;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Firebase Cloud Messaging (HTTP v1 API).
 *
 *  1. Log in to Google with the service-account key file -> short-lived access token (cached ~55 min).
 *  2. POST https://fcm.googleapis.com/v1/projects/{project}/messages:send
 *
 * We send DATA-only messages (no "notification" block). The app then always builds the notification
 * itself, so tapping it can open the right deal (trustbridge://deals/{id}).
 */
class FcmPushSender implements PushSender
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private array $key;

    public function __construct(string $credentialsPath)
    {
        $this->key = json_decode(file_get_contents($credentialsPath), true);
    }

    public function send(string $token, string $title, string $body, array $data = []): string
    {
        try {
            $response = Http::withToken($this->accessToken())
                ->timeout(10)
                ->post("https://fcm.googleapis.com/v1/projects/{$this->key['project_id']}/messages:send", [
                    'message' => [
                        'token' => $token,
                        'data' => array_map('strval', ['title' => $title, 'body' => $body] + $data),
                        'android' => ['priority' => 'high'], // deliver now, even if the phone is idle
                    ],
                ]);
        } catch (Throwable $e) {
            Log::warning('FCM request failed: '.$e->getMessage());

            return self::FAILED;
        }

        if ($response->successful()) {
            return self::SENT;
        }

        // 404 UNREGISTERED / 400 INVALID_ARGUMENT on the token = this phone will never get messages again.
        $code = $response->json('error.details.0.errorCode') ?? $response->json('error.status');
        if ($response->status() === 404 || in_array($code, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
            return self::INVALID_TOKEN;
        }

        Log::warning("FCM send failed ({$response->status()}): ".$response->body());

        return self::FAILED;
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm_access_token', now()->addMinutes(55), function () {
            $credentials = new ServiceAccountCredentials(self::SCOPE, $this->key);

            return $credentials->fetchAuthToken()['access_token'];
        });
    }
}

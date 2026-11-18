<?php

namespace App\Contracts;

/**
 * Sends one push notification to one phone.
 * Bound in AppServiceProvider: FcmPushSender when Firebase is set up, otherwise LogPushSender.
 */
interface PushSender
{
    public const SENT = 'sent';

    public const INVALID_TOKEN = 'invalid_token'; // the app was uninstalled / token expired: forget it

    public const FAILED = 'failed';               // temporary problem: keep the token

    /**
     * @param  array<string, string>  $data  extra values for the app, e.g. ['deal_id' => '7']
     * @return string one of the constants above
     */
    public function send(string $token, string $title, string $body, array $data = []): string;
}

<?php

namespace Tests\Fakes;

use App\Contracts\PushSender;

/** Records push notifications instead of sending them. */
class FakePushSender implements PushSender
{
    /** @var array<int, array{token: string, title: string, body: string, data: array}> */
    public array $sent = [];

    /** tokens that should be reported as uninstalled */
    public array $invalidTokens = [];

    public function send(string $token, string $title, string $body, array $data = []): string
    {
        if (in_array($token, $this->invalidTokens, true)) {
            return self::INVALID_TOKEN;
        }
        $this->sent[] = compact('token', 'title', 'body', 'data');

        return self::SENT;
    }

    /** Titles sent to one phone token. */
    public function titlesFor(string $token): array
    {
        return array_values(array_map(fn ($m) => $m['title'], array_filter($this->sent, fn ($m) => $m['token'] === $token)));
    }
}

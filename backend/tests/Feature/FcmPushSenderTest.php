<?php

namespace Tests\Feature;

use App\Contracts\PushSender;
use App\Services\Push\FcmPushSender;
use App\Services\Push\LogPushSender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The real Firebase sender, with Firebase's HTTP API faked. */
class FcmPushSenderTest extends TestCase
{
    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keyFile = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($this->keyFile, json_encode(['project_id' => 'trustbridge-test', 'client_email' => 'x@y', 'private_key' => 'unused']));
        Cache::put('fcm_access_token', 'fake-google-token', 60); // skip the Google login step
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
        parent::tearDown();
    }

    public function test_sends_a_data_message_to_the_v1_api(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/x/messages/1'])]);

        $result = (new FcmPushSender($this->keyFile))->send('phone-token', 'Payment received', 'Ship now', ['deal_id' => '7']);

        $this->assertSame(PushSender::SENT, $result);
        Http::assertSent(fn ($request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/trustbridge-test/messages:send'
            && $request->hasHeader('Authorization', 'Bearer fake-google-token')
            && $request['message']['token'] === 'phone-token'
            && $request['message']['data'] === ['title' => 'Payment received', 'body' => 'Ship now', 'deal_id' => '7']
            && $request['message']['android']['priority'] === 'high'
            && ! isset($request['message']['notification'])); // data-only: the app builds the notification
    }

    public function test_unregistered_phone_is_reported_as_invalid(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(
            ['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404,
        )]);

        $this->assertSame(PushSender::INVALID_TOKEN, (new FcmPushSender($this->keyFile))->send('old', 't', 'b'));
    }

    public function test_temporary_error_keeps_the_token(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503)]);

        $this->assertSame(PushSender::FAILED, (new FcmPushSender($this->keyFile))->send('ok', 't', 'b'));
    }

    public function test_without_a_key_file_notifications_are_only_logged(): void
    {
        config(['services.firebase.credentials' => '/does/not/exist.json']);

        $this->assertInstanceOf(LogPushSender::class, app(PushSender::class));
    }
}

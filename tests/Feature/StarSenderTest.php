<?php

namespace Tests\Feature;

use App\Services\StarSender;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StarSenderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.starsender.key' => 'test-key']);
        Http::preventStrayRequests();
    }

    public function test_sends_document_and_caption_in_one_media_request(): void
    {
        Http::fake(['api.starsender.online/api/send' => Http::response(['success' => true])]);
        $service = new StarSender('081234567890', 'Dokumen uji', 'https://example.com/dummy.pdf');

        $this->assertTrue($service->sendWaLama());

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.starsender.online/api/send'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'test-key')
            && $request->data() === [
                'messageType' => 'media',
                'to' => '081234567890',
                'body' => 'Dokumen uji',
                'file' => 'https://example.com/dummy.pdf',
            ]);
    }

    #[DataProvider('unsuccessfulResponses')]
    public function test_returns_false_for_unsuccessful_responses(string $body, int $status): void
    {
        Http::fake(['*' => Http::response($body, $status)]);

        $result = (new StarSender('081234567890', 'Uji', 'https://example.com/dummy.pdf'))->sendWaLama();

        $this->assertFalse($result);
        Http::assertSentCount(1);
    }

    public static function unsuccessfulResponses(): array
    {
        return [
            'rejected' => ['{"success":false}', 200],
            'empty response' => ['', 200],
            'non-json response' => ['<html>Error</html>', 200],
            'gateway failure' => ['<html>Error</html>', 502],
            'missing success' => ['{}', 200],
            'null response' => ['null', 200],
            'false success string' => ['{"success":"false"}', 200],
            'HTTP failure overrides success' => ['{"success":true}', 500],
        ];
    }

    public function test_connection_failure_returns_false_without_retrying(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('Simulated timeout');
        });

        $result = (new StarSender('081234567890', 'Uji', 'https://example.com/dummy.pdf'))->sendWaLama();

        $this->assertFalse($result);
        $this->assertSame(1, $attempts);
    }

    public function test_missing_file_does_not_send_a_request(): void
    {
        Http::fake();

        $this->assertFalse((new StarSender('081234567890', 'Uji'))->sendWaLama());

        Http::assertNothingSent();
    }

    public function test_missing_key_does_not_send_a_request(): void
    {
        config(['services.starsender.key' => '']);
        Http::fake();

        $this->assertFalse((new StarSender('081234567890', 'Uji', 'https://example.com/dummy.pdf'))->sendWaLama());

        Http::assertNothingSent();
    }
}

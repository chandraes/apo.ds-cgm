<?php

namespace App\Services;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Telegram Bot API untuk notifikasi grup, porting dari Saind (codex/telegram-supergroup).
 * Bedanya: teks berformat WhatsApp (*tebal*) dikirim sebagai HTML Telegram.
 */
class TelegramSender
{
    public static function botId(): string
    {
        return explode(':', trim((string) config('services.telegram.token')))[0];
    }

    public function configured(): bool
    {
        return (bool) preg_match('/^[0-9]+:[a-zA-Z0-9_-]+$/D', trim((string) config('services.telegram.token')));
    }

    public function groupTitle(string $chatId, bool $supergroupOnly = false): string
    {
        $chat = $this->request('getChat', ['chat_id' => $chatId]);
        if (! in_array($chat['type'] ?? null, $supergroupOnly ? ['supergroup'] : ['group', 'supergroup'], true)
            || (string) ($chat['id'] ?? '') !== $chatId
            || ! is_string($chat['title'] ?? null) || blank($chat['title']) || mb_strlen($chat['title']) > 255) {
            throw ValidationException::withMessages(['chat_id' => 'Tujuan harus grup atau supergrup Telegram yang valid.']);
        }

        return $chat['title'];
    }

    /** @return list<array<string, mixed>> */
    public function updates(int $offset = 0, int $timeout = 0): array
    {
        return $this->request('getUpdates', ['offset' => $offset, 'timeout' => $timeout, 'limit' => 100, 'allowed_updates' => ['message', 'my_chat_member']]);
    }

    /** @return array{0: ?bool, 1: ?int} */
    public function deliveryResult(mixed $response, string $chatId): array
    {
        if (! $response instanceof Response) {
            return [null, null];
        }
        if ($response->json('ok') === false) {
            return [false, null];
        }
        $id = $response->json('result.message_id');
        if (! $response->successful() || $response->json('ok') !== true
            || (string) $response->json('result.chat.id') !== $chatId || ! is_int($id)) {
            return [null, null];
        }

        return [true, $id];
    }

    public function sendPart(string $chatId, string $text): Response
    {
        return $this->post(Http::acceptJson(), $this->url('sendMessage'), $this->payload($chatId, $text));
    }

    public function queueText(Pool $pool, string $chatId, string $text): bool
    {
        try {
            $url = $this->url('sendMessage');
        } catch (ValidationException) {
            return false;
        }
        $this->post($pool->as('telegram'), $url, $this->payload($chatId, $text));

        return true;
    }

    /**
     * Ubah format WhatsApp (*tebal*) menjadi HTML Telegram dan escape karakter HTML.
     */
    public static function html(string $text): string
    {
        return preg_replace('/\*([^*\n]+)\*/u', '<b>$1</b>', htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8'));
    }

    /** @return array<string, string> */
    private function payload(string $chatId, string $text): array
    {
        return ['chat_id' => $chatId, 'text' => self::html($text), 'parse_mode' => 'HTML'];
    }

    private function url(string $method): string
    {
        if (! $this->configured()) {
            throw ValidationException::withMessages(['telegram' => 'TELEGRAM_BOT_TOKEN belum diisi atau tidak valid.']);
        }

        return 'https://api.telegram.org/bot'.trim((string) config('services.telegram.token'))."/{$method}";
    }

    /** @param array<string, mixed> $payload */
    private function post(PendingRequest $client, string $url, array $payload): Response|PromiseInterface
    {
        return $client->acceptJson()->connectTimeout(3)->timeout(10)->withoutRedirecting()->post($url, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(string $method, array $payload): array
    {
        $url = $this->url($method);
        try {
            $response = $this->post(Http::acceptJson(), $url, $payload);
        } catch (Throwable) {
            throw ValidationException::withMessages(['telegram' => 'Koneksi Telegram terputus. Periksa grup sebelum mencoba lagi.']);
        }
        $result = $response->json('result');
        if (! $response->successful() || $response->json('ok') !== true || ! is_array($result)) {
            throw ValidationException::withMessages(['telegram' => match ($response->status()) {
                401 => 'Token bot ditolak oleh Telegram.',
                400, 403 => 'Periksa Chat ID, keanggotaan bot, dan izin mengirim pesan.',
                409 => 'Sinkronisasi tidak tersedia saat bot memakai webhook atau sedang dibaca layanan lain.',
                429 => 'Batas pengiriman Telegram tercapai. Coba lagi nanti.',
                default => 'Respons Telegram tidak valid. Periksa grup sebelum mencoba lagi.',
            }]);
        }

        return $result;
    }
}

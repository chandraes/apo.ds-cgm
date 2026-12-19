<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pengiriman notifikasi grup lewat Telegram Bot API, mengikuti pola Saind (codex/telegram-supergroup).
 */
class TelegramSender
{
    /**
     * Kirim teks berformat WhatsApp ke grup. Berhenti pada bagian pertama yang gagal.
     *
     * @return array{0: bool, 1: ?string} [berhasil, chat id baru bila grup sudah menjadi supergrup]
     */
    public function send(string $chatId, string $text): array
    {
        foreach (self::parts($text) as $part) {
            $response = $this->call('sendMessage', ['chat_id' => $chatId, 'text' => self::html($part), 'parse_mode' => 'HTML']);
            if (! $response || $response->json('ok') !== true
                || (string) $response->json('result.chat.id') !== $chatId || ! is_int($response->json('result.message_id'))) {
                $migrateTo = $response?->json('parameters.migrate_to_chat_id');
                Log::warning('Telegram request failed.', ['http_status' => $response?->status()]);

                return [false, is_int($migrateTo) ? (string) $migrateTo : null];
            }
        }

        return [true, null];
    }

    public function chatTitle(string $chatId): string
    {
        $chat = $this->result('getChat', ['chat_id' => $chatId]);
        if (! in_array($chat['type'] ?? null, ['group', 'supergroup'], true) || (string) ($chat['id'] ?? '') !== $chatId
            || ! is_string($chat['title'] ?? null) || blank($chat['title'])) {
            throw ValidationException::withMessages(['telegram_chat_id' => 'Tujuan harus grup atau supergrup Telegram.']);
        }

        return mb_substr($chat['title'], 0, 255);
    }

    /**
     * Grup yang baru-baru ini (maks. 24 jam) berinteraksi dengan bot.
     *
     * @return list<array{id: string, title: string}>
     */
    public function recentGroups(): array
    {
        $groups = [];
        foreach ($this->result('getUpdates', ['limit' => 100, 'allowed_updates' => ['message', 'my_chat_member']]) as $update) {
            $chat = $update['my_chat_member']['chat'] ?? $update['message']['chat'] ?? null;
            if (! in_array($chat['type'] ?? null, ['group', 'supergroup'], true) || ! is_int($chat['id'] ?? null)
                || ! is_string($chat['title'] ?? null) || isset($update['message']['migrate_to_chat_id'])) {
                continue;
            }
            $groups[$chat['id']] = ['id' => (string) $chat['id'], 'title' => $chat['title']];
            if (in_array($update['my_chat_member']['new_chat_member']['status'] ?? null, ['left', 'kicked'], true)) {
                unset($groups[$chat['id']]);
            }
        }

        return array_values($groups);
    }

    /**
     * Ubah format WhatsApp (*tebal*) menjadi HTML Telegram dan escape karakter HTML.
     */
    public static function html(string $text): string
    {
        return preg_replace('/\*([^*\n]+)\*/u', '<b>$1</b>', htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8'));
    }

    /**
     * Pecah pesan di atas batas 4.096 karakter Telegram, utamakan potongan di akhir baris.
     *
     * @return list<string>
     */
    public static function parts(string $text): array
    {
        if (mb_strlen($text) <= 4096) {
            return [$text];
        }
        $parts = [];
        while (mb_strlen($text) > 4070) {
            $line = mb_strrpos(mb_substr($text, 0, 4070), "\n");
            $length = $line !== false && $line > 2000 ? $line + 1 : 4070;
            $parts[] = mb_substr($text, 0, $length);
            $text = mb_substr($text, $length);
        }
        $parts[] = $text;

        return array_map(fn (string $part, int $index): string => '['.($index + 1).'/'.count($parts)."]\n".$part, $parts, array_keys($parts));
    }

    public function configured(): bool
    {
        return (bool) preg_match('/^[0-9]+:[a-zA-Z0-9_-]+$/D', trim((string) config('services.telegram.token')));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function call(string $method, array $payload): ?Response
    {
        if (! $this->configured()) {
            return null;
        }
        try {
            return Http::acceptJson()->connectTimeout(3)->timeout(10)->withoutRedirecting()
                ->post('https://api.telegram.org/bot'.trim(config('services.telegram.token'))."/{$method}", $payload);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function result(string $method, array $payload): array
    {
        if (! $this->configured()) {
            throw ValidationException::withMessages(['telegram' => 'TELEGRAM_BOT_TOKEN belum diisi atau tidak valid.']);
        }
        $response = $this->call($method, $payload);
        $result = $response?->json('result');
        if (! $response?->successful() || $response->json('ok') !== true || ! is_array($result)) {
            throw ValidationException::withMessages(['telegram' => match ($response?->status()) {
                null => 'Koneksi ke Telegram gagal. Coba lagi.',
                401 => 'Token bot ditolak oleh Telegram.',
                400, 403 => 'Periksa Chat ID dan pastikan bot sudah menjadi anggota grup.',
                409 => 'Bot memakai webhook atau sedang dibaca aplikasi lain. Isi Chat ID secara manual.',
                429 => 'Batas permintaan Telegram tercapai. Coba lagi nanti.',
                default => 'Respons Telegram tidak valid.',
            }]);
        }

        return $result;
    }
}

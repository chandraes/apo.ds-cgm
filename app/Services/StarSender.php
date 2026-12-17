<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StarSender
{
    private $apikey;

    private $tujuan;

    private $pesan;

    private $file;

    public function __construct($tujuan, $pesan, $file = null)
    {
        $this->apikey = config('services.starsender.key');
        $this->tujuan = $tujuan;
        $this->pesan = $pesan;
        $this->file = $file;
    }

    public function sendGroup(): bool
    {
        return $this->deliver(['messageType' => 'text']);
    }

    public function sendWa()
    {
        $apikey = $this->apikey;
        $tujuan = $this->tujuan; // atau $tujuan="Group Chat Name";
        $pesan = $this->pesan;

        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL => 'https://starsender.online/api/sendText?message='.rawurlencode($pesan).'&tujuan='.rawurlencode($tujuan.'@s.whatsapp.net'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_HTTPHEADER => [
                'apikey: '.$apikey,
            ],
        ]);

        $response = curl_exec($curl);

        curl_close($curl);

        $result = json_decode($response, true);

        if ($result['status'] == true) {
            return true;
        } else {
            return false;
        }

    }

    public function getGroup()
    {
        $apikey = $this->apikey;

        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL => 'https://starsender.online/api/device/group',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_HTTPHEADER => [
                'apikey: '.$apikey,
            ],
        ]);

        $response = curl_exec($curl);

        curl_close($curl);

        $result = json_decode($response, true);

        return $result;
    }

    public function sendWaLama(): bool
    {
        if (blank($this->file)) {
            Log::warning('StarSender document request missing key or file URL.');

            return false;
        }

        return $this->deliver(['messageType' => 'media', 'file' => $this->file]);
    }

    private function deliver(array $payload): bool
    {
        if (blank($this->apikey) || blank($this->tujuan)) {
            return false;
        }
        try {
            $response = Http::withHeaders(['Authorization' => $this->apikey])
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout(45)
                ->post('https://api.starsender.online/api/send', $payload + [
                    'to' => $this->tujuan,
                    'body' => $this->pesan,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('StarSender connection failed; delivery status is unknown.');

            return false;
        }

        if (! $response->successful() || $response->json('success') !== true) {
            Log::warning('StarSender request failed.', ['http_status' => $response->status()]);

            return false;
        }

        return true;
    }
}

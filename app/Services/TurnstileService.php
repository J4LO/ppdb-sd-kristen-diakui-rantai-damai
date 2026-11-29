<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileService
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function verify(?string $token, ?string $ip = null): bool
    {
        $token = trim((string) $token);
        if ($token === '') {
            return false;
        }

        $secret = (string) config('services.turnstile.secret_key');
        if ($secret === '') {
            Log::warning('Turnstile secret_key belum dikonfigurasi.');
            return (bool) config('services.turnstile.fail_open', false);
        }

        try {
            $payload = [
                'secret' => $secret,
                'response' => $token,
            ];

            if ($ip) {
                $payload['remoteip'] = $ip;
            }

            $httpClient = Http::asForm()->timeout(5);

            // Izinkan penonaktifan verifikasi SSL di lokal (mis. XAMPP Windows tanpa cacert.pem)
            if (!config('services.turnstile.verify_ssl', true)) {
                $httpClient = $httpClient->withoutVerifying();
            }

            $response = $httpClient->post(self::VERIFY_URL, $payload);

            if ($response->successful()) {
                return (bool) $response->json('success', false);
            }

            Log::warning('Turnstile siteverify mengembalikan status HTTP non-sukses.', [
                'status' => $response->status(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal menghubungi Cloudflare Turnstile: ' . $e->getMessage());
        }

        return (bool) config('services.turnstile.fail_open', false);
    }
}

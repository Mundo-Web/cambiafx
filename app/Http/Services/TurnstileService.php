<?php

namespace App\Http\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileService
{
    public static function isActive(): bool
    {
        return (bool) config('services.turnstile.enabled') && !empty(config('services.turnstile.secret'));
    }

    /**
     * Verifica un token de Cloudflare Turnstile en el servidor (siteverify).
     * Si Turnstile aún no está habilitado/configurado en .env, permite el flujo
     * sin romper producción; una vez activo, falla cerrado (fail-closed).
     */
    public static function verify(?string $token, ?string $expectedAction = null, ?string $clientIp = null): bool
    {
        if (!self::isActive()) {
            return true;
        }

        if (!is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }

        $secret = (string) config('services.turnstile.secret');
        $allowedHostnames = config('services.turnstile.hostnames', []);

        try {
            $payload = [
                'secret' => $secret,
                'response' => $token,
            ];
            if (!empty($clientIp)) {
                $payload['remoteip'] = $clientIp;
            }

            $response = Http::asForm()
                ->timeout(10)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', $payload);

            if (!$response->ok()) {
                Log::warning('TURNSTILE_HTTP_ERROR', ['status' => $response->status()]);
                return false;
            }

            $result = $response->json();
            if (!is_array($result) || ($result['success'] ?? false) !== true) {
                Log::info('TURNSTILE_REJECTED', [
                    'error_codes' => $result['error-codes'] ?? [],
                    'action' => $result['action'] ?? null,
                    'expected_action' => $expectedAction,
                    'ip' => $clientIp,
                ]);
                return false;
            }

            if ($expectedAction !== null && isset($result['action']) && $result['action'] !== '' && $result['action'] !== $expectedAction) {
                Log::warning('TURNSTILE_ACTION_MISMATCH', [
                    'received' => $result['action'],
                    'expected' => $expectedAction,
                    'ip' => $clientIp,
                ]);
                return false;
            }

            if (!empty($allowedHostnames)) {
                $receivedHost = strtolower((string) ($result['hostname'] ?? ''));
                $normalizedAllowed = array_map('strtolower', $allowedHostnames);
                if (!in_array($receivedHost, $normalizedAllowed, true)) {
                    Log::warning('TURNSTILE_HOSTNAME_MISMATCH', [
                        'received' => $receivedHost,
                        'ip' => $clientIp,
                    ]);
                    return false;
                }
            }

            return true;
        } catch (\Throwable $th) {
            Log::error('TURNSTILE_EXCEPTION', ['error' => $th->getMessage()]);
            return false;
        }
    }
}

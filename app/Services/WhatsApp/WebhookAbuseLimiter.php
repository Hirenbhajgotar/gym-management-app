<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits repeated webhook requests that fail signature verification without
 * throttling legitimate, correctly signed provider callbacks.
 */
final class WebhookAbuseLimiter
{
    private const KEY_PREFIX = 'whatsapp-webhook-invalid:';

    /**
     * Count an invalid signature attempt and return a 429 response once the
     * configured per-IP limit is exceeded. A null return means the caller may
     * continue with its normal rejection response.
     */
    public static function guardInvalidSignature(Request $request): ?JsonResponse
    {
        $limit = (int) config('services.whatsapp.webhook_invalid_throttle_per_minute', 20);

        if ($limit <= 0) {
            return null;
        }

        $key = self::KEY_PREFIX . ($request->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return response()->json(['error' => 'Too many requests'], 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, 60);

        return null;
    }
}

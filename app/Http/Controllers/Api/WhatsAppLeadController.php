<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessMetaDeliveryStatusWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Handles the Meta WhatsApp Business API messages webhook.
 *
 * GET verifies the callback URL with Meta's hub challenge. POST verifies the
 * X-Hub-Signature-256 header, then queues the envelope so delivery statuses can
 * be applied without delaying the provider's acknowledgement.
 */
class WhatsAppLeadController extends Controller
{
    /**
     * Handle GET request for webhook verification.
     */
    public function verifyWebhook(Request $request): Response|JsonResponse
    {
        $hubMode = $request->input('hub_mode');
        $hubVerifyToken = $request->input('hub_verify_token');
        $hubChallenge = $request->input('hub_challenge');
        $verifyToken = (string) config('services.meta.webhook_verify_token');

        Log::info('WhatsApp messages webhook verification attempt', [
            'hub_mode' => $hubMode,
            'hub_verify_token' => $hubVerifyToken,
        ]);

        if ($hubMode === 'subscribe' && $verifyToken !== '' && is_string($hubVerifyToken) && hash_equals($verifyToken, $hubVerifyToken)) {
            Log::info('WhatsApp messages webhook verified successfully');

            return response((string) $hubChallenge, 200)
                ->header('Content-Type', 'text/plain');
        }

        Log::warning('WhatsApp messages webhook verification failed', [
            'hub_mode' => $hubMode,
            'hub_verify_token' => is_string($hubVerifyToken) ? substr($hubVerifyToken, 0, 8) . '...' : null,
            'expected_token' => substr($verifyToken, 0, 8) . '...',
        ]);

        return response()->json(['error' => 'Verification failed'], 403);
    }

    /**
     * Handle POST request for Meta WhatsApp delivery-status events.
     */
    public function handleWebhook(Request $request): JsonResponse
    {
        $signature = $request->header('X-Hub-Signature-256');

        if (! is_string($signature) || $signature === '') {
            Log::warning('WhatsApp messages webhook: missing signature header', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'Missing signature'], 401);
        }

        $appSecret = (string) config('services.meta.app_secret');

        if ($appSecret === '') {
            Log::error('WhatsApp messages webhook: app_secret not configured');

            return response()->json(['error' => 'Server configuration error'], 500);
        }

        $expectedSignature = 'sha256=' . hash_hmac('sha256', $request->getContent(), $appSecret);

        if (! hash_equals($expectedSignature, $signature)) {
            Log::warning('WhatsApp messages webhook: invalid signature', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $payload = $request->all();
        $entries = $payload['entry'] ?? null;

        if (! is_array($entries)) {
            Log::info('WhatsApp messages webhook: no entries in payload');

            return response()->json(['status' => 'success'], 200);
        }

        ProcessMetaDeliveryStatusWebhook::dispatch($payload);

        return response()->json(['status' => 'success'], 200);
    }
}

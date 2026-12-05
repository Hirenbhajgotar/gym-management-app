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
        $configuredVerifyToken = config('services.meta.webhook_verify_token');
        $verifyToken = is_string($configuredVerifyToken) ? $configuredVerifyToken : '';

        Log::info('WhatsApp messages webhook verification attempt', [
            'hub_mode' => $hubMode,
            'token_provided' => is_string($hubVerifyToken) && $hubVerifyToken !== '',
        ]);

        if ($hubMode === 'subscribe' && $verifyToken !== '' && is_string($hubVerifyToken) && hash_equals($verifyToken, $hubVerifyToken)) {
            Log::info('WhatsApp messages webhook verified successfully');

            return response(is_string($hubChallenge) ? $hubChallenge : '', 200)
                ->header('Content-Type', 'text/plain');
        }

        Log::warning('WhatsApp messages webhook verification failed', [
            'hub_mode' => $hubMode,
            'token_provided' => is_string($hubVerifyToken) && $hubVerifyToken !== '',
            'ip' => $request->ip(),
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

        $configuredAppSecret = config('services.meta.app_secret');
        $appSecret = is_string($configuredAppSecret) ? $configuredAppSecret : '';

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

        /** @var array<string, mixed> $payload */
        $payload = $request->all();

        if (! $this->hasDeliveryStatusChanges($payload)) {
            // A valid signed body that carries no delivery status changes
            // (for example an inbound-only or template-only envelope) is
            // acknowledged without queueing work.
            Log::info('WhatsApp messages webhook: no delivery status changes in payload');

            return response()->json(['status' => 'success'], 200);
        }

        ProcessMetaDeliveryStatusWebhook::dispatch($payload);

        return response()->json(['status' => 'success'], 200);
    }

    /**
     * Whether the signed envelope contains at least one
     * `entry` -> `changes` -> `field: messages` -> `value.statuses` entry.
     *
     * @param  array<string, mixed>  $payload
     */
    private function hasDeliveryStatusChanges(array $payload): bool
    {
        $entries = $payload['entry'] ?? null;

        if (! is_array($entries)) {
            return false;
        }

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $changes = $entry['changes'] ?? null;

            if (! is_array($changes)) {
                continue;
            }

            foreach ($changes as $change) {
                if (! is_array($change) || ($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? null;

                if (! is_array($value)) {
                    continue;
                }

                $statuses = $value['statuses'] ?? null;

                if (is_array($statuses) && $statuses !== []) {
                    return true;
                }
            }
        }

        return false;
    }
}

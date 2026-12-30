<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessMetaAccountStateWebhook;
use App\Jobs\ProcessMetaDeliveryStatusWebhook;
use App\Jobs\ProcessMetaTemplateWebhook;
use App\Services\WhatsApp\MetaWebhookPayload;
use App\Services\WhatsApp\WebhookAbuseLimiter;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Handles the Meta WhatsApp Business API template-status webhook.
 *
 * This endpoint receives real-time notifications when Meta approves,
 * rejects, or changes template statuses, updating the database instantly
 * instead of relying solely on polling (SyncWhatsAppTemplateStatusesCommand).
 * It also accepts `field: messages` delivery-status callbacks, so whichever
 * callback URL is configured in the Meta console can report delivery state.
 */
class WhatsAppTemplateWebhookController extends Controller
{
    /**
     * Handle GET request for webhook verification.
     *
     * Meta sends a GET request with hub_mode, hub_verify_token, and hub_challenge
     * to verify the endpoint during webhook setup.
     */
    public function verifyMetaWebhook(Request $request): Response|JsonResponse
    {
        $hubMode = $request->input('hub_mode');
        $hubVerifyToken = $request->input('hub_verify_token');
        $hubChallenge = $request->input('hub_challenge');
        $verifyToken = (string) config('services.meta.webhook_verify_token');

        Log::info('WhatsApp template webhook verification attempt', [
            'hub_mode' => $hubMode,
            'token_provided' => is_string($hubVerifyToken) && $hubVerifyToken !== '',
        ]);

        if ($hubMode === 'subscribe' && is_string($hubVerifyToken) && hash_equals($verifyToken, $hubVerifyToken)) {
            Log::info('WhatsApp template webhook verified successfully');

            return response($hubChallenge, 200)
                ->header('Content-Type', 'text/plain');
        }

        Log::warning('WhatsApp template webhook verification failed', [
            'hub_mode' => $hubMode,
            'token_provided' => is_string($hubVerifyToken) && $hubVerifyToken !== '',
            'ip' => $request->ip(),
        ]);

        return response()->json(['error' => 'Verification failed'], 403);
    }

    /**
     * Handle POST request for template status and delivery status events.
     *
     * Meta sends POST with X-Hub-Signature-256 header for authentication. The
     * payload may contain `message_template_status_update` events with template
     * status changes (APPROVED, REJECTED, PENDING, etc.), `messages` delivery
     * status callbacks, Meta account/phone-number state changes, or any mix of
     * them. Each recognised branch queues its own job so one cannot swallow
     * another, and the provider receives a fast acknowledgement.
     */
    public function handleTemplateStatusWebhook(Request $request): JsonResponse
    {
        try {
            // Verify webhook signature
            $signature = $request->header('X-Hub-Signature-256');

            if (! $signature) {
                Log::warning('WhatsApp template webhook missing signature header');

                return WebhookAbuseLimiter::guardInvalidSignature($request)
                    ?? response()->json(['error' => 'Missing signature'], 401);
            }

            // Meta uses the same app_secret as Facebook for X-Hub-Signature-256
            $appSecret = (string) config('services.meta.app_secret');

            if (! $appSecret) {
                Log::error('WhatsApp template webhook: app_secret not configured');

                return response()->json(['error' => 'Server configuration error'], 500);
            }

            // Verify signature using hash_equals to prevent timing attacks
            $payload = $request->getContent();
            $expectedSignature = 'sha256=' . hash_hmac('sha256', $payload, $appSecret);

            if (! hash_equals($expectedSignature, $signature)) {
                Log::warning('WhatsApp template webhook: invalid signature', [
                    'ip' => $request->ip(),
                ]);

                return WebhookAbuseLimiter::guardInvalidSignature($request)
                    ?? response()->json(['error' => 'Invalid signature'], 401);
            }

            // Parse the webhook payload
            /** @var array<string, mixed> $data */
            $data = $request->all();
            Log::info('WhatsApp template webhook: payload', $data);

            if (! isset($data['entry']) || ! is_array($data['entry'])) {
                Log::info('WhatsApp template webhook: no entries in payload');

                return response()->json(['status' => 'success'], 200);
            }

            // Process each entry. A single envelope can carry template status
            // changes and delivery statuses, so each change is routed by field
            // instead of letting one branch short-circuit the other.
            foreach ($data['entry'] as $entry) {
                if (! is_array($entry) || ! isset($entry['changes']) || ! is_array($entry['changes'])) {
                    continue;
                }

                $wabaId = is_string($entry['id'] ?? null) ? $entry['id'] : '';

                foreach ($entry['changes'] as $change) {
                    if (! is_array($change)) {
                        continue;
                    }

                    $field = $change['field'] ?? null;

                    // Delivery status callbacks share the `messages` field with
                    // the messages endpoint. They are applied by the shared
                    // ingestion service after the whole envelope is validated.
                    if ($field === 'messages') {
                        continue;
                    }

                    if ($field !== 'message_template_status_update' || ! isset($change['value']['message_template_id'])) {
                        continue;
                    }

                    if ($wabaId === '') {
                        Log::warning('WhatsApp template webhook: missing entry id');

                        continue;
                    }

                    $value = $change['value'];

                    // Extract template status information
                    $metaTemplateId = $value['message_template_id'] ?? null;
                    $event = $value['event'] ?? null;
                    $reason = $value['reason'] ?? null;
                    $previousEvent = $value['previous_event'] ?? null;

                    if (! $metaTemplateId || ! $event) {
                        Log::warning('WhatsApp template webhook: missing template_id or event', [
                            'value' => $value,
                        ]);

                        continue;
                    }

                    Log::info('WhatsApp template status update', [
                        'meta_template_id' => $metaTemplateId,
                        'event' => $event,
                        'reason' => $reason,
                        'previous_event' => $previousEvent,
                    ]);

                    // Dispatch job for async processing
                    dispatch(new ProcessMetaTemplateWebhook($wabaId, $metaTemplateId, $event, $reason, $previousEvent));
                }
            }

            $stateChanges = MetaWebhookPayload::extractAccountStateChanges($data);

            if ($stateChanges !== []) {
                ProcessMetaAccountStateWebhook::dispatch($stateChanges);
            }

            if (MetaWebhookPayload::hasDeliveryStatusChanges($data)) {
                // Reuse the shared ingestion path so status mapping and ordering
                // rules stay identical to the messages endpoint.
                ProcessMetaDeliveryStatusWebhook::dispatch($data);
            }

            return response()->json(['status' => 'success'], 200);
        } catch (Exception $e) {
            Log::error('WhatsApp template webhook processing failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['error' => 'Internal server error'], 500);
        }
    }
}

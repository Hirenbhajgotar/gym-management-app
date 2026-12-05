<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Jobs\ProcessTwilioDeliveryStatusWebhook;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppUsageLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Twilio\Security\RequestValidator;

/**
 * Handles Twilio WhatsApp message delivery status callbacks.
 *
 * Twilio signs each callback with the auth token of the account that owns the
 * message. Subaccount messages are therefore signed with the subaccount token,
 * not the configured master token, so both are accepted for the gym that owns
 * the message id. Work is queued and applied through the shared delivery-status
 * ingestion service so ordering and duplicate rules match the Meta path.
 */
class TwilioWebhookController
{
    /**
     * Handle Twilio message delivery status callbacks.
     */
    public function handleStatusCallback(Request $request): JsonResponse
    {
        $messageSid = $request->input('MessageSid');
        $messageStatus = $request->input('MessageStatus');

        if (! is_string($messageSid) || trim($messageSid) === '' || ! is_string($messageStatus) || trim($messageStatus) === '') {
            Log::warning('Twilio status callback: missing required fields', [
                'message_sid' => is_string($messageSid) ? $this->maskMessageId($messageSid) : null,
                'status' => is_string($messageStatus) ? $messageStatus : null,
            ]);

            return response()->json(['error' => 'Missing required fields'], 422);
        }

        $accountSid = $request->input('AccountSid');
        $accountSid = is_string($accountSid) && trim($accountSid) !== '' ? trim($accountSid) : null;

        if (! $this->validateTwilioSignature($request, $messageSid, $accountSid)) {
            Log::warning('Invalid Twilio webhook signature', [
                'url' => $request->fullUrl(),
                'ip' => $request->ip(),
                'message_id' => $this->maskMessageId($messageSid),
            ]);

            return response()->json(['error' => 'Invalid signature'], 403);
        }

        Log::info('Twilio status callback received', [
            'message_sid' => $this->maskMessageId($messageSid),
            'status' => $messageStatus,
            'error_code' => $request->input('ErrorCode'),
        ]);

        /** @var array<string, mixed> $payload */
        $payload = $request->all();

        ProcessTwilioDeliveryStatusWebhook::dispatch($payload);

        return response()->json(['success' => true]);
    }

    /**
     * Validate an incoming Twilio webhook request against every auth token that
     * could have signed it: the configured master token and the tenant
     * subaccount token resolved from the matched gym.
     */
    private function validateTwilioSignature(Request $request, string $messageSid, ?string $accountSid = null): bool
    {
        $tokens = $this->candidateAuthTokens($messageSid, $accountSid);

        if ($tokens === []) {
            Log::error('Twilio status callback: no auth token configured for signature validation');

            return false;
        }

        $signature = $request->header('X-Twilio-Signature', '');

        if ($signature === '') {
            return false;
        }

        $params = $request->all();
        $urls = $this->candidateCallbackUrls($request);

        foreach ($tokens as $token) {
            $validator = new RequestValidator($token);

            foreach ($urls as $url) {
                if ($validator->validate($signature, $url, $params)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function candidateAuthTokens(string $messageSid, ?string $accountSid = null): array
    {
        $tokens = [];

        $masterToken = config('services.twilio.master_token');

        if (is_string($masterToken) && $masterToken !== '') {
            $tokens[] = $masterToken;
        }

        // The callback carries the account that owns the message, so a
        // subaccount token can be resolved even when the message id is unknown
        // to us and no usage-log row exists yet.
        if ($accountSid !== null) {
            $accountToken = WhatsAppAccount::query()
                ->where('twilio_account_sid', $accountSid)
                ->value('twilio_auth_token');

            if (is_string($accountToken) && $accountToken !== '') {
                $tokens[] = $accountToken;
            }
        }

        $gymId = $this->resolveGymId($messageSid);

        if ($gymId !== null) {
            $tenantToken = WhatsAppAccount::query()
                ->where('gym_id', $gymId)
                ->value('twilio_auth_token');

            if (is_string($tenantToken) && $tenantToken !== '') {
                $tokens[] = $tenantToken;
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * Resolve the gym that owns a provider message id from the usage log or the
     * broadcast recipient, whichever was written first.
     */
    private function resolveGymId(string $messageSid): ?int
    {
        $gymId = WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $messageSid)
            ->value('gym_id');

        if (is_numeric($gymId)) {
            return (int) $gymId;
        }

        $recipient = WhatsAppBroadcastRecipient::query()
            ->where('twilio_message_sid', $messageSid)
            ->with('broadcast:id,gym_id')
            ->first();

        return $recipient?->broadcast?->gym_id;
    }

    /**
     * The URL Twilio used to sign the request. Twilio signs the absolute
     * statusCallback URL it was given, so both the inbound request URL and the
     * configured application URL are checked.
     *
     * @return array<int, string>
     */
    private function candidateCallbackUrls(Request $request): array
    {
        $urls = [$request->fullUrl()];

        $appUrl = config('app.url');
        $appUrl = is_string($appUrl) ? rtrim($appUrl, '/') : '';

        if ($appUrl !== '') {
            $urls[] = $appUrl . '/api/webhooks/twilio/status';
        }

        return array_values(array_unique($urls));
    }

    private function maskMessageId(string $messageId): string
    {
        $length = strlen($messageId);

        if ($length <= 8) {
            return str_repeat('*', $length);
        }

        return substr($messageId, 0, 4)
            . str_repeat('*', $length - 8)
            . substr($messageId, -4);
    }
}

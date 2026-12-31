<?php

declare(strict_types=1);

namespace App\Services\Meta;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Helpers\WhatsAppSanitizer;
use App\Models\WhatsAppAccount;

/**
 * Read-only Meta diagnostics for webhook health reporting.
 *
 * Never prints access tokens, full phone numbers, message ids, or WABA ids.
 */
final class MetaWebhookDiagnostics
{
    /**
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    public function describe(?int $gymId = null): array
    {
        $gymId ??= (int) WhatsAppAccount::query()
            ->where('provider_type', WhatsAppProviderTypeEnum::WABA->value)
            ->orderBy('id')
            ->value('gym_id');

        if ($gymId <= 0) {
            return [['META DIAGNOSTICS', 'NOT CONFIGURED', 'No WABA account configured for the requested gym.']];
        }

        $context = new MetaContext($gymId);
        $api = new MetaApiClient($context);
        $phoneNumberId = $context->getPhoneNumberId();
        $wabaId = $context->getWabaId();
        $token = $context->getAccessToken();
        $rows = [];

        if (! is_string($phoneNumberId) || trim($phoneNumberId) === '') {
            $rows[] = ['META PHONE VERIFICATION', 'NOT CONFIGURED', 'No phone number id is stored for this gym.'];
            $rows[] = ['META MESSAGE HISTORY', 'UNAVAILABLE', 'Configure a Meta phone number first.'];
        } else {
            array_push($rows, ...$this->phoneVerification($api, trim($phoneNumberId)));
            $rows[] = $this->messageHistory($api, trim($phoneNumberId));
        }

        $rows[] = $this->wabaSubscription($context, $api, $gymId, $wabaId);
        array_push($rows, ...$this->tokenDiagnostics($api, $token));

        return $rows;
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function phoneVerification(MetaApiClient $api, string $phoneNumberId): array
    {
        $response = $api->get('/' . $phoneNumberId, [
            'fields' => 'id,display_phone_number,code_verification_status,name_status,status',
        ]);

        if (($response['success'] ?? false) !== true) {
            return [[
                'META PHONE VERIFICATION',
                'ERROR (HTTP ' . (string) ($response['status'] ?? 'unknown') . ')',
                WhatsAppSanitizer::sanitizeError((string) ($response['error'] ?? 'Meta phone lookup failed')),
            ]];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $verification = is_string($data['code_verification_status'] ?? null)
            ? $data['code_verification_status']
            : 'UNKNOWN';
        $displayPhone = is_string($data['display_phone_number'] ?? null)
            ? $this->maskPhone($data['display_phone_number'])
            : 'unknown';
        $nameStatus = is_string($data['name_status'] ?? null) && trim($data['name_status']) !== ''
            ? $data['name_status']
            : 'UNKNOWN';
        $details = 'Phone ' . $displayPhone . '; connection ' . (string) ($data['status'] ?? 'unknown') . '.';

        if ($verification !== 'VERIFIED') {
            $details .= ' Re-verify with request_code/verify_code and register: an unverified or expired number can accept sends without delivering them, leaving delivery status empty.';
        }

        return [
            ['META PHONE VERIFICATION', $verification, $details],
            ['META NAME STATUS', $nameStatus, 'Display-name certification status reported by Meta for this phone number.'],
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function messageHistory(MetaApiClient $api, string $phoneNumberId): array
    {
        $response = $api->get('/' . $phoneNumberId . '/message_history', [
            'fields' => 'id,message_id',
            'limit' => 1,
        ]);

        if (($response['success'] ?? false) !== true) {
            return [
                'META MESSAGE HISTORY',
                'ERROR (HTTP ' . (string) ($response['status'] ?? 'unknown') . ')',
                WhatsAppSanitizer::sanitizeError((string) ($response['error'] ?? 'Meta message history lookup failed')),
            ];
        }

        $entries = is_array($response['data']['data'] ?? null) ? $response['data']['data'] : [];

        return $entries === []
            ? [
                'META MESSAGE HISTORY',
                'EMPTY',
                'Meta returned no message history for this phone number; delivery statuses cannot be reconciled here.',
            ]
            : ['META MESSAGE HISTORY', 'AVAILABLE', 'Meta message history contains entries for this phone number.'];
    }

    /**
     * Read-only check that this Meta app is subscribed to the gym's WABA
     * (`GET /{waba_id}/subscribed_apps`). Never mutates webhook_subscribed_at.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function wabaSubscription(MetaContext $context, MetaApiClient $api, int $gymId, ?string $wabaId): array
    {
        if (! is_string($wabaId) || trim($wabaId) === '') {
            return ['META WABA SUBSCRIPTION', 'NOT CONFIGURED', 'No WABA id is stored for this gym.'];
        }

        $result = (new MetaWabaService($context, $api))->isWabaSubscribedToApp(trim($wabaId));

        if (! $result['success']) {
            return [
                'META WABA SUBSCRIPTION',
                'ERROR (HTTP ' . (string) ($result['status'] ?? 'unknown') . ')',
                WhatsAppSanitizer::sanitizeError((string) ($result['error'] ?? 'Failed to check WABA webhook subscription.')),
            ];
        }

        if ($result['subscribed']) {
            return [
                'META WABA SUBSCRIPTION',
                'SUBSCRIBED',
                'This Meta app is subscribed to the WABA; delivery and read webhooks can arrive.',
            ];
        }

        return [
            'META WABA SUBSCRIPTION',
            'NOT SUBSCRIBED',
            "This Meta app is not subscribed to this WABA. Run: php artisan whatsapp:subscribe-wabas --execute --gym={$gymId}",
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function tokenDiagnostics(MetaApiClient $api, ?string $token): array
    {
        if (! is_string($token) || trim($token) === '') {
            return [
                ['META TOKEN', 'NOT CONFIGURED', 'No Meta access token is stored for this gym.'],
                ['META TOKEN SCOPES', 'UNAVAILABLE', 'No token available to inspect.'],
            ];
        }

        $appToken = (string) config('services.meta.app_id') . '|' . (string) config('services.meta.app_secret');
        $response = $api->get('/debug_token', ['input_token' => $token], $appToken);

        if (($response['success'] ?? false) !== true) {
            $error = WhatsAppSanitizer::sanitizeError((string) ($response['error'] ?? 'Token inspection failed.'));

            return [
                ['META TOKEN', 'UNAVAILABLE', $error],
                ['META TOKEN SCOPES', 'UNAVAILABLE', $error],
            ];
        }

        $data = is_array($response['data'] ?? null)
            ? (is_array($response['data']['data'] ?? null) ? $response['data']['data'] : $response['data'])
            : [];
        $valid = ($data['is_valid'] ?? false) === true;
        $scopes = is_array($data['scopes'] ?? null) ? $data['scopes'] : [];
        $scopeDetails = $scopes === [] ? 'none' : implode(', ', array_map('strval', $scopes));

        foreach (is_array($data['granular_scopes'] ?? null) ? $data['granular_scopes'] : [] as $granular) {
            $targets = is_array($granular['target_ids'] ?? null) ? $granular['target_ids'] : [];
            if ($targets !== []) {
                $masked = array_map(fn (mixed $target): string => $this->maskId((string) $target), $targets);
                $scopeDetails .= '; ' . (string) ($granular['scope'] ?? 'scope') . ' WABAs: ' . implode(', ', $masked);
            }
        }

        return [
            [
                'META TOKEN',
                $valid ? 'VALID' : 'INVALID',
                $valid ? 'System user token for this gym is valid.' : 'Meta reports this access token as invalid.',
            ],
            ['META TOKEN SCOPES', $scopes === [] ? 'NONE' : 'REPORTED', $scopeDetails],
        ];
    }

    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        return strlen($digits) >= 4 ? '***' . substr($digits, -4) : '***';
    }

    private function maskId(string $id): string
    {
        $digits = preg_replace('/\D/', '', $id) ?? '';

        return strlen($digits) >= 4 ? '***' . substr($digits, -4) : '***';
    }
}

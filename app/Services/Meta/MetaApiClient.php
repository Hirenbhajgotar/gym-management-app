<?php

declare(strict_types=1);

namespace App\Services\Meta;

use App\Exceptions\BroadcastConnectionException;
use App\Helpers\WhatsAppSanitizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * HTTP client for Meta Graph API.
 *
 * Wraps Laravel Http facade with Meta-specific authentication,
 * error handling, and response formatting.
 */
class MetaApiClient
{
    public function __construct(
        protected MetaContext $context
    ) {}

    /**
     * Make an API request to Meta Graph API.
     *
     * @param  string  $method  HTTP method (GET, POST, etc.)
     * @param  string  $endpoint  API endpoint (e.g., '/messages')
     * @param  array  $data  Request payload
     * @return array{success: bool, data?: array, error?: string, status?: int, error_code?: int|null}
     */
    public function makeRequest(string $method, string $endpoint, array $data = [], ?string $token = null): array
    {
        return $this->sendRequest($method, $endpoint, $data, null, $token);
    }

    /**
     * Make a DELETE request with query parameters.
     *
     * Meta expects DELETE parameters such as name and hsm_id in the query
     * string rather than a JSON request body.
     *
     * @param  string  $endpoint  API endpoint (e.g., '/{waba_id}/message_templates')
     * @param  array<string, mixed>  $query  Query parameters
     * @return array{success: bool, data?: array, error?: string, status?: int, error_code?: int|null}
     */
    public function delete(string $endpoint, array $query = [], ?string $token = null): array
    {
        return $this->sendRequest('delete', $endpoint, [], $query, $token);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $query
     * @return array{success: bool, data?: array, error?: string, status?: int, error_code?: int|null}
     */
    private function sendRequest(string $method, string $endpoint, array $data, ?array $query = null, ?string $token = null): array
    {
        $token = $token ?? $this->context->getAccessToken();
        $baseUrl = $this->context->getApiBaseUrl();

        if (! $token) {
            return [
                'success' => false,
                'error' => 'Meta access token not configured',
            ];
        }

        try {
            $request = Http::withToken($token);

            if ($query !== null) {
                $request = $request->withQueryParameters($query);
            }

            /** @var \Illuminate\Http\Client\Response $response */
            if (strtolower($method) === 'delete') {
                $response = $request->delete("{$baseUrl}{$endpoint}");
            } else {
                $response = $request->$method("{$baseUrl}{$endpoint}", $data);
            }

            if ($response->failed()) {
                /** @var array{message?: string, code?: int, error_subcode?: int, error_user_title?: string, error_user_msg?: string, error_data?: array{details?: mixed}} $errorBody */
                $errorBody = (array) ($response->json('error') ?? []);
                $message = $errorBody['message'] ?? null;
                $fallbackBody = $response->body();
                $error = is_string($message) ? $message : $fallbackBody;

                $code = $errorBody['code'] ?? null;
                if (is_int($code)) {
                    $error = "(#{$code}) {$error}";
                }

                $metaParts = [];

                $errorSubcode = $errorBody['error_subcode'] ?? null;
                if (is_int($errorSubcode)) {
                    $metaParts[] = "subcode={$errorSubcode}";
                }

                $errorUserTitle = $errorBody['error_user_title'] ?? null;
                if (is_string($errorUserTitle) && $errorUserTitle !== '') {
                    $metaParts[] = "title: {$errorUserTitle}";
                }

                $errorUserMsg = $errorBody['error_user_msg'] ?? null;
                if (is_string($errorUserMsg) && $errorUserMsg !== '') {
                    $metaParts[] = $errorUserMsg;
                }

                if ($metaParts !== []) {
                    $error .= ' | ' . implode(' | ', $metaParts);
                }

                $errorData = $errorBody['error_data'] ?? null;
                $details = is_array($errorData) ? ($errorData['details'] ?? null) : null;
                if ($details !== null && $details !== []) {
                    $detailText = is_array($details)
                        ? (string) json_encode($details)
                        : (is_scalar($details) ? (string) $details : '');
                    if ($detailText !== '') {
                        $error .= ' (' . $detailText . ')';
                    }
                }

                $sanitizedError = WhatsAppSanitizer::sanitizeError($error);

                return [
                    'success' => false,
                    'error' => $sanitizedError,
                    'status' => $response->status(),
                    'error_code' => is_int($code) ? $code : null,
                ];
            }

            $data = $response->json();

            return [
                'success' => true,
                'data' => is_array($data) ? $data : [],
            ];
        } catch (Throwable $e) {
            $sanitizedMessage = WhatsAppSanitizer::sanitizeError($e->getMessage());
            Log::error('Meta API request failed', [
                'gym_id' => $this->context->gymId,
                'endpoint' => $endpoint,
                'error' => $sanitizedMessage,
            ]);

            if ($e instanceof ConnectionException) {
                throw new BroadcastConnectionException(
                    $sanitizedMessage,
                    $e->getCode(),
                    $e
                );
            }

            return [
                'success' => false,
                'error' => $sanitizedMessage,
            ];
        }
    }

    /**
     * Make a GET request.
     *
     * @param  string  $endpoint  API endpoint (e.g., '/phone_number_id')
     * @param  array<string, mixed>  $data  Query parameters
     * @return array{success: bool, data?: array, error?: string, status?: int, error_code?: int|null}
     */
    public function get(string $endpoint, array $data = [], ?string $token = null): array
    {
        return $this->makeRequest('get', $endpoint, $data, $token);
    }

    /**
     * Make a POST request.
     *
     * @param  string  $endpoint  API endpoint (e.g., '/messages')
     * @param  array<string, mixed>  $data  Request payload
     * @return array{success: bool, data?: array, error?: string, status?: int, error_code?: int|null}
     */
    public function post(string $endpoint, array $data = [], ?string $token = null): array
    {
        return $this->makeRequest('post', $endpoint, $data, $token);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Meta;

use App\Actions\WhatsAppTemplate\DeleteTemplateAction;
use App\DTOs\WhatsAppTemplates\CreateTemplateData;
use App\DTOs\WhatsAppTemplates\TemplateCollectionResult;
use App\DTOs\WhatsAppTemplates\TemplateDeletionResult;
use App\DTOs\WhatsAppTemplates\TemplateSubmissionResult;
use App\Enums\TemplateCategoryEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Helpers\WhatsAppFailureClassifier;
use App\Interfaces\TemplateManagementInterface;
use App\Models\WhatsAppTemplate;
use App\Services\Support\WhatsAppTemplateStatusMapper;
use App\Services\WhatsApp\TemplateContentValidator;
use App\Services\WhatsApp\TemplateFieldMapper;
use App\Services\WhatsAppTemplateService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Meta Template Service.
 *
 * Implements TemplateManagementInterface for template operations
 * via Meta Graph API.
 * Uses MetaContext and MetaApiClient for consistent dependency injection.
 */
class MetaTemplateService implements TemplateManagementInterface
{
    private const TEMPLATES_CACHE_TTL = 300;

    private const TEMPLATES_CACHE_STALE = 3600;

    private const LOCK_TTL = 30;

    public function __construct(
        protected MetaContext $context,
        protected MetaApiClient $api,
        protected ?WhatsAppTemplateService $templateService = null,
    ) {
        $this->templateService ??= resolve(WhatsAppTemplateService::class);
    }

    /**
     * Create a template.
     *
     * Template creation is provider-agnostic (DB storage only),
     * so we delegate to the base service.
     */
    public function createTemplate(int $gymId, CreateTemplateData $data): WhatsAppTemplate
    {
        throw_unless($this->templateService, RuntimeException::class, 'Template service not available');

        return $this->templateService->createTemplate($gymId, $data);
    }

    /**
     * Submit template to Meta for approval.
     */
    public function submitTemplate(?WhatsAppTemplate $template = null): TemplateSubmissionResult
    {
        $template = $template?->fresh();

        if (! $template) {
            return new TemplateSubmissionResult(success: false, error: 'Template no longer exists.');
        }

        if ($template->status !== WhatsAppTemplateStatusEnum::DRAFT) {
            return new TemplateSubmissionResult(
                success: false,
                error: 'Only draft templates can be submitted. ' . ($template->status?->value ? 'Current status: ' . $template->status->value : ''),
            );
        }

        if ($this->context->gymId !== $template->gym_id) {
            Log::warning('Template gym_id mismatch in submitTemplate', [
                'template_id' => $template->id,
                'context_gym' => $this->context->gymId,
                'template_gym' => $template->gym_id,
            ]);

            return new TemplateSubmissionResult(success: false, error: 'Template does not belong to this gym.');
        }

        $wabaId = $this->context->getWabaId();

        if (! $wabaId) {
            return new TemplateSubmissionResult(success: false, error: 'WABA not configured');
        }

        $account = $this->context->getAccount();

        if (! $account) {
            return new TemplateSubmissionResult(success: false, error: 'WhatsApp account not configured for this gym');
        }

        if ($account->isWabaRestricted() || $account->isWabaBlocked() || $account->isWabaSuspended()) {
            $reason = match (true) {
                $account->isWabaRestricted() => 'WhatsApp account is restricted. Please contact support for assistance.',
                $account->isWabaBlocked() => 'WhatsApp account is blocked. Please contact support for assistance.',
                $account->isWabaSuspended() => 'WhatsApp account is suspended. Please contact support for assistance.',
                default => 'WhatsApp account is not verified',
            };

            return new TemplateSubmissionResult(success: false, error: $reason);
        }

        try {
            TemplateContentValidator::assertTemplateValid($template, WhatsAppProviderTypeEnum::WABA->value);
        } catch (ValidationException $exception) {
            return TemplateSubmissionResult::fromError(TemplateContentValidator::firstError($exception));
        }

        $lock = Cache::lock("meta_template_submit:{$template->id}", self::LOCK_TTL);

        if (! $lock->get()) {
            return new TemplateSubmissionResult(success: false, error: 'Template submission already in progress');
        }

        try {
            $components = [];

            if ($template->header_type === WhatsAppTemplateHeaderTypeEnum::TEXT
                && is_string($template->header_text)
                && trim($template->header_text) !== '') {
                $headerComponent = [
                    'type' => 'HEADER',
                    'format' => 'TEXT',
                    'text' => $template->header_text,
                ];

                $headerExample = $this->buildHeaderExample($template);
                if ($headerExample !== null) {
                    $headerComponent['example'] = $headerExample;
                }

                $components[] = $headerComponent;
            }

            $bodyComponent = [
                'type' => 'BODY',
                'text' => $template->body,
            ];

            $bodyExample = $this->buildBodyExample($template);
            if ($bodyExample !== null) {
                $bodyComponent['example'] = $bodyExample;
            }

            $components[] = $bodyComponent;

            if (is_string($template->footer) && trim($template->footer) !== '') {
                $components[] = [
                    'type' => 'FOOTER',
                    'text' => $template->footer,
                ];
            }

            Log::debug('Submitting WhatsApp template to Meta', [
                'template_id' => $template->id,
                'template_name' => $template->name,
                'meta_template_id' => $template->meta_template_id,
                'waba_id' => $wabaId,
                'language' => $this->resolveLanguage($template),
                'category' => strtoupper($template->category->value ?? TemplateCategoryEnum::UTILITY->value),
                'header_type' => $template->header_type?->value,
                'header_text' => $template->header_text,
                'footer' => $template->footer,
                'body' => $template->body,
                'body_example' => $bodyExample,
            ]);

            // If a template with the same name already exists in Meta (e.g. a stale
            // draft whose local meta_template_id is null, or a rejected copy), resolve
            // the collision before creating a new one — otherwise Meta rejects the
            // submission with an "Invalid parameter" error.
            $stale = $this->resolveStaleTemplate($wabaId, $template);
            if ($stale !== null) {
                return $stale;
            }

            $response = $this->api->post("/{$wabaId}/message_templates", [
                'name' => $template->name,
                'language' => $this->resolveLanguage($template),
                'category' => strtoupper($template->category->value ?? TemplateCategoryEnum::UTILITY->value),
                'components' => $components,
            ]);

            if (! $response['success']) {
                return new TemplateSubmissionResult(success: false, error: $response['error'] ?? 'Failed to submit template');
            }

            $templateId = isset($response['data']['id']) ? $response['data']['id'] : null;

            if (! $templateId) {
                return TemplateSubmissionResult::fromError('Missing template ID in Meta response');
            }

            $template->meta_template_id = $templateId;
            $rawStatus = isset($response['data']['status']) && is_string($response['data']['status']) ? $response['data']['status'] : null;
            $template->status = WhatsAppTemplateStatusEnum::fromMetaTemplateStatus($rawStatus);
            $template->save();

            Cache::forget($this->templatesCacheKey());

            return TemplateSubmissionResult::fromMetaResponse(
                templateId: $templateId,
                status: $template->status->value,
            );
        } catch (LockTimeoutException $e) {
            return new TemplateSubmissionResult(success: false, error: 'Template submission is already in progress. Please wait.');
        } catch (Throwable $th) {
            Log::error('Template submission failed with exception', [
                'template_id' => $template->id,
                'error' => $th->getMessage(),
            ]);

            return new TemplateSubmissionResult(success: false, error: 'An unexpected error occurred during template submission.');
        } finally {
            $lock?->release();
        }
    }

    /**
     * Sync template status from Meta.
     */
    public function syncTemplateStatus(WhatsAppTemplate $template): void
    {
        $template = $template->fresh();

        if (! $template) {
            return;
        }

        if ($this->context->gymId !== $template->gym_id) {
            Log::warning('Template gym_id mismatch in syncTemplateStatus', [
                'template_id' => $template->id,
                'context_gym' => $this->context->gymId,
                'template_gym' => $template->gym_id,
            ]);

            return;
        }

        if (! $template->meta_template_id) {
            return;
        }

        $lock = Cache::lock("meta_template_sync:{$template->id}", self::LOCK_TTL);

        if (! $lock->get()) {
            return;
        }

        try {
            $response = $this->api->get("/{$template->meta_template_id}");

            if (! $response['success']) {
                if (in_array($response['status'] ?? null, [404, 410], true)) {
                    resolve(DeleteTemplateAction::class)($template, queueProviderDeletion: false);
                }

                return;
            }

            $rawStatus = is_string($response['data']['status'] ?? null)
                ? $response['data']['status']
                : 'unknown';

            if (WhatsAppTemplateStatusMapper::isDeletionStatus($rawStatus)) {
                resolve(DeleteTemplateAction::class)($template, queueProviderDeletion: false);

                return;
            }

            $newStatus = $this->mapStatus($rawStatus);

            if (! $newStatus) {
                return;
            }

            $template->status = $newStatus;
            if (isset($response['data']['language']) && is_string($response['data']['language']) && $response['data']['language'] !== '') {
                $template->language = TemplateFieldMapper::sanitizeLanguage($response['data']['language'], WhatsAppProviderTypeEnum::WABA);
            }
            if ($rawStatus === 'REJECTED') {
                $template->rejection_reason = $response['data']['rejection_reason'] ?? null;
            }

            $template->save();
        } catch (LockTimeoutException $e) {
            // Skip this run, another process is syncing
        } catch (Throwable $e) {
            Log::warning("Failed to sync Meta template status for {$template->id}", ['error' => $e->getMessage()]);
        } finally {
            $lock?->release();
        }
    }

    /**
     * Permanently delete a Gym template from the Meta account.
     */
    public function deleteTemplate(WhatsAppTemplate $template): TemplateDeletionResult
    {
        $template = $template->fresh() ?? $template;

        if ($template->is_default || blank($template->gym_id)) {
            return TemplateDeletionResult::success();
        }

        if ($template->status === WhatsAppTemplateStatusEnum::DISABLED) {
            return TemplateDeletionResult::permanentFailure(
                'Template is disabled in Meta and cannot be deleted.'
            );
        }

        if (blank($template->meta_template_id)) {
            return TemplateDeletionResult::success();
        }

        if ($this->context->gymId !== $template->gym_id) {
            return TemplateDeletionResult::permanentFailure('Template does not belong to this gym.');
        }

        $wabaId = $this->context->getWabaId();

        if (! $wabaId) {
            return TemplateDeletionResult::permanentFailure('WABA not configured');
        }

        try {
            $response = $this->api->delete(
                "/{$wabaId}/message_templates",
                [
                    'name' => $template->name,
                    'hsm_id' => $template->meta_template_id,
                ],
            );
        } catch (Throwable $th) {
            return TemplateDeletionResult::transientFailure($th->getMessage());
        }

        $status = $response['status'] ?? null;

        if ($response['success'] || (is_int($status) && in_array($status, [404, 410], true))) {
            Cache::forget($this->templatesCacheKey());

            return TemplateDeletionResult::success();
        }

        $error = is_string($response['error'] ?? null) ? $response['error'] : 'Failed to delete template';

        if ($this->isPermanentDeleteFailure($response, $error)) {
            return TemplateDeletionResult::permanentFailure($error);
        }

        return TemplateDeletionResult::transientFailure($error);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function isPermanentDeleteFailure(array $response, string $error): bool
    {
        $status = $response['status'] ?? null;

        if (is_int($status)) {
            if (WhatsAppFailureClassifier::isTransientServerError($status)
                || WhatsAppFailureClassifier::isRateLimitStatusCode($status)) {
                return false;
            }

            return true;
        }

        return preg_match('/\b(disabled|cannot be deleted|not allowed to be deleted|invalid parameter)\b/i', $error) === 1;
    }

    /**
     * Get templates from Meta.
     */
    public function getTemplates(int $gymId): TemplateCollectionResult
    {
        $wabaId = $this->context->getWabaId();

        if (! $wabaId) {
            return new TemplateCollectionResult(success: false, templates: [], error: 'WABA not configured');
        }

        try {
            $templates = Cache::flexible($this->templatesCacheKey(), [self::TEMPLATES_CACHE_TTL, self::TEMPLATES_CACHE_STALE], function () use ($wabaId) {
                $response = $this->api->get("/{$wabaId}/message_templates");

                if (! $response['success']) {
                    throw new RuntimeException($response['error'] ?? 'API Error');
                }

                return $response['data']['data'] ?? [];
            });
        } catch (Throwable $th) {
            Log::warning('Failed to fetch fresh Meta templates, falling back to cache.', ['error' => $th->getMessage()]);
            $templates = Cache::get($this->templatesCacheKey());
            if ($templates === null) {
                return new TemplateCollectionResult(success: false, templates: [], error: 'No templates found and API unavailable.');
            }
        }

        return new TemplateCollectionResult(success: true, templates: $templates, count: count($templates));
    }

    private function mapStatus(string $rawStatus): ?WhatsAppTemplateStatusEnum
    {
        return match (strtoupper($rawStatus)) {
            'PENDING' => WhatsAppTemplateStatusEnum::PENDING,
            'IN_REVIEW' => WhatsAppTemplateStatusEnum::IN_REVIEW,
            'APPROVED' => WhatsAppTemplateStatusEnum::APPROVED,
            'REJECTED' => WhatsAppTemplateStatusEnum::REJECTED,
            'DISABLED', 'IN_APPEAL', 'PAUSED', 'LIMIT_EXCEEDED', 'PENDING_DELETION' => WhatsAppTemplateStatusEnum::DISABLED,
            default => null,
        };
    }

    /**
     * Build the Meta BODY `example` payload from the template's variable placeholders.
     *
     * Mirrors the model's `formattedBody()` accessor: a placeholder value may be a
     * plain string OR an array with `example`/`placeholder` keys. Meta rejects an
     * `example` whose value contains the literal `{{n}}` token, and it rejects a
     * BODY component that has variables but no `example` at all — so we always
     * return an example when variables exist, using a safe sample as the fallback.
     *
     * @return array{body_text: array<int, array<int, string>>}|null
     */
    private function buildBodyExample(WhatsAppTemplate $template): ?array
    {
        preg_match_all('/\{\{(\d+)\}\}/', (string) $template->body, $matches);
        $indices = array_unique($matches[1]);

        if ($indices === []) {
            // No variables in the body — Meta does not require an example.
            return null;
        }

        $placeholders = $template->getVariablePlaceholders();

        $examples = [];

        foreach ($indices as $index) {
            $entry = $placeholders[$index] ?? null;

            if (is_string($entry) && $entry !== '') {
                // Stored as a plain scalar value (mirrors formattedBody()).
                $examples[] = $entry;

                continue;
            }

            if (is_array($entry)) {
                $example = $entry['example'] ?? null;
                if (is_scalar($example) && $example !== '') {
                    $examples[] = (string) $example;

                    continue;
                }

                $placeholder = $entry['placeholder'] ?? null;
                if (is_scalar($placeholder) && $placeholder !== '') {
                    $examples[] = (string) $placeholder;

                    continue;
                }
            }

            // Fallback: never emit the literal placeholder token, which Meta rejects.
            $examples[] = "Sample {$index}";
        }

        return ['body_text' => [$examples]];
    }

    /**
     * Build the Meta HEADER `example` payload from the template's header Variable map.
     *
     * Only the header map feeds `example.header_text`; body variables never leak
     * into the header and the header variable never enters `example.body_text`.
     *
     * @return array{header_text: array<int, string>}|null
     */
    private function buildHeaderExample(WhatsAppTemplate $template): ?array
    {
        if (preg_match('/\{\{(\d+)\}\}/', (string) $template->header_text) !== 1) {
            return null;
        }

        $placeholders = $template->getHeaderPlaceholders();
        $entry = $placeholders[1] ?? $placeholders['1'] ?? null;

        return ['header_text' => [$this->extractSafeExampleValue($entry, 'Sample 1')]];
    }

    private function extractSafeExampleValue(mixed $entry, string $fallback): string
    {
        if (is_string($entry) && $entry !== '' && ! str_contains($entry, '{{')) {
            return $entry;
        }

        if (is_array($entry)) {
            foreach (['example', 'placeholder'] as $key) {
                $value = $entry[$key] ?? null;

                if (! is_scalar($value)) {
                    continue;
                }

                $stringValue = (string) $value;

                if ($stringValue !== '' && ! str_contains($stringValue, '{{')) {
                    return $stringValue;
                }
            }
        }

        return $fallback;
    }

    /**
     * Resolve a stale template that already exists in Meta under the same name.
     *
     * Returns a {@see TemplateSubmissionResult} when the submission must stop (e.g.
     * the remote template is already approved), or null when it is safe to proceed
     * (after deleting any stale/rejected copy).
     */
    private function resolveStaleTemplate(string $wabaId, WhatsAppTemplate $template): ?TemplateSubmissionResult
    {
        $metaId = $template->meta_template_id;

        if ($metaId === null) {
            $metaId = $this->findMetaTemplateIdByName($wabaId, $template->name);
        }

        if ($metaId === null) {
            return null;
        }

        $statusResponse = $this->api->get("/{$metaId}");

        if (! $statusResponse['success']) {
            return null;
        }

        $rawStatus = is_string($statusResponse['data']['status'] ?? null)
            ? $statusResponse['data']['status']
            : 'unknown';
        $remoteStatus = $this->mapStatus($rawStatus);

        if ($remoteStatus === WhatsAppTemplateStatusEnum::APPROVED) {
            return TemplateSubmissionResult::fromError(
                'This template is already approved in Meta and cannot be resubmitted. Create a new template instead.'
            );
        }

        $deleted = $this->api->delete(
            "/{$wabaId}/message_templates",
            [
                'name' => $template->name,
                'hsm_id' => $metaId,
            ],
        );

        if (! $deleted['success']) {
            Log::warning('Could not delete stale Meta template prior to resubmission', [
                'meta_template_id' => $metaId,
                'error' => isset($deleted['error']) ? $deleted['error'] : 'unknown',
            ]);
        }

        return null;
    }

    /**
     * Look up a template's Meta id by name via the Graph API name filter.
     */
    private function findMetaTemplateIdByName(string $wabaId, string $name): ?string
    {
        $response = $this->api->get("/{$wabaId}/message_templates", ['name' => $name]);

        if (! $response['success']) {
            return null;
        }

        $data = $response['data']['data'] ?? [];

        if (! is_array($data) || $data === []) {
            return null;
        }

        $first = $data[0];

        $id = is_array($first) ? ($first['id'] ?? null) : null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * Resolve the Meta template language code.
     *
     * Delegates to TemplateFieldMapper::sanitizeLanguage to preserve ISO language
     * codes (e.g. `en`, `hi`, `en_US`, `en_GB`) while falling back to default locale if invalid.
     */
    public static function resolveLanguage(?WhatsAppTemplate $template = null): string
    {
        return TemplateFieldMapper::sanitizeLanguage($template?->language, WhatsAppProviderTypeEnum::WABA);
    }

    public static function defaultTemplateLanguage(): string
    {
        return config()->string('services.whatsapp.template_language', 'en_US');
    }

    public static function cacheKey(int $gymId, ?string $wabaId): string
    {
        return 'meta_templates:gym:' . $gymId . ':waba:' . $wabaId;
    }

    /**
     * Invalidate the cached template list for a gym/waba pair.
     *
     * Centralizes the `filled()` + `Cache::forget(self::cacheKey(...))` idiom so the
     * read path and both invalidation sites (WABA reconnect + template import) stay
     * consistent.
     */
    public static function invalidateCache(int $gymId, ?string $wabaId): void
    {
        if (filled($wabaId)) {
            Cache::forget(self::cacheKey($gymId, $wabaId));
        }
    }

    private function templatesCacheKey(): string
    {
        return self::cacheKey($this->context->gymId, $this->context->getWabaId());
    }
}

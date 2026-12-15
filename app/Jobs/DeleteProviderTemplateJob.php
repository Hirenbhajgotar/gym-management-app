<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\WhatsAppTemplate;
use App\Providers\WhatsAppProviderFactory;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Permanently delete a Gym template from its WhatsApp provider.
 *
 * Transient failures are thrown so the queue retries within the bounded tries
 * budget. Permanent failures (such as a disabled Meta template) stop retrying,
 * log and notify administrators. The soft-deleted local row is always retained
 * for the 30-day name-cooldown guard; provider deletion never force-deletes it.
 */
class DeleteProviderTemplateJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 120;

    public int $uniqueFor = 300;

    public function __construct(
        public int $templateId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->templateId;
    }

    public function handle(): void
    {
        $template = WhatsAppTemplate::withTrashed()->find($this->templateId);

        if (! $template) {
            Log::info('DeleteProviderTemplateJob: template no longer exists', [
                'template_id' => $this->templateId,
            ]);

            return;
        }

        if ($template->is_default || blank($template->gym_id)) {
            Log::info('DeleteProviderTemplateJob: skipping local-only Default blueprint', [
                'template_id' => $template->id,
            ]);

            return;
        }

        $result = WhatsAppProviderFactory::create($template->gym_id)
            ->deleteTemplate($template);

        if ($result->success) {
            Log::info('DeleteProviderTemplateJob: provider template deleted', [
                'template_id' => $template->id,
                'gym_id' => $template->gym_id,
                'name' => $template->name,
            ]);

            return;
        }

        if ($result->permanentFailure) {
            $message = $result->error ?? 'Unknown provider error';

            Log::error('DeleteProviderTemplateJob: permanent provider deletion failure', [
                'template_id' => $template->id,
                'gym_id' => $template->gym_id,
                'name' => $template->name,
                'error' => $message,
            ]);

            NotificationService::notifyAdmins(
                'WhatsApp template deletion failed permanently',
                "The provider template \"{$template->name}\" could not be permanently deleted: {$message}. The local record remains soft-deleted.",
                'danger',
            );

            return;
        }

        throw new RuntimeException(
            "Transient provider deletion failure for template {$template->id}: " . ($result->error ?? 'unknown error')
        );
    }

    public function failed(Throwable $exception): void
    {
        Log::error('DeleteProviderTemplateJob: retries exhausted', [
            'template_id' => $this->templateId,
            'error' => $exception->getMessage(),
        ]);

        NotificationService::notifyAdmins(
            'WhatsApp template provider deletion failed',
            "Provider deletion for template #{$this->templateId} did not complete after retries: {$exception->getMessage()}. The local record remains soft-deleted.",
            'danger',
        );
    }
}

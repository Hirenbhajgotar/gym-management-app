<?php

declare(strict_types=1);

namespace App\Actions\WhatsAppTemplate;

use App\Models\WhatsAppTemplate;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Submit eligible DRAFT Gym templates to Meta for approval in one batch.
 *
 * Provider failures are contained per template so one rejected submission
 * never prevents the remaining drafts from being submitted.
 */
final class SubmitDraftTemplatesAction
{
    public function __construct(private readonly SubmitTemplateAction $submitTemplateAction) {}

    public static function isEligibleForGym(WhatsAppTemplate $template, int $gymId): bool
    {
        return $template->gym_id !== null
            && (int) $template->gym_id === $gymId
            && $template->isEligibleForApprovalSubmission();
    }

    public function submitAllForGym(int $gymId): void
    {
        $drafts = WhatsAppTemplate::eligibleDraftsForGym($gymId)->get();

        $this->submit($drafts->all());
    }

    /**
     * @param  iterable<int, WhatsAppTemplate>  $templates
     */
    public function submitSelection(iterable $templates, int $gymId): void
    {
        $eligible = [];

        foreach ($templates as $template) {
            if (self::isEligibleForGym($template, $gymId)) {
                $eligible[] = $template;
            }
        }

        $this->submit($eligible);
    }

    /**
     * @param  array<int, WhatsAppTemplate>  $templates
     */
    private function submit(array $templates): void
    {
        $submitted = 0;

        /** @var array<int, array{template: WhatsAppTemplate, error: string}> $failures */
        $failures = [];

        foreach ($templates as $template) {
            try {
                $result = ($this->submitTemplateAction)($template);
            } catch (Throwable $e) {
                Log::error('Template batch submission failed with exception', [
                    'template_id' => $template->id,
                    'error' => $e->getMessage(),
                ]);

                $failures[] = ['template' => $template, 'error' => $e->getMessage()];

                continue;
            }

            if ($result->success) {
                $submitted++;

                continue;
            }

            $error = $result->error ?? 'Unknown error';

            Log::info('Template batch submission failed', [
                'template_id' => $template->id,
                'error' => $error,
            ]);

            $failures[] = ['template' => $template, 'error' => $error];
        }

        if ($submitted > 0) {
            Notification::make()
                ->success()
                ->title('Templates Submitted!')
                ->body("Submitted {$submitted} template(s) to Meta for approval.")
                ->send();
        }

        foreach ($failures as $failure) {
            Notification::make()
                ->danger()
                ->title('Submission Failed')
                ->body($failure['template']->display_name . ' (' . $failure['template']->name . ') was not submitted for Meta approval: ' . $failure['error'])
                ->send();
        }

        if ($submitted === 0 && $failures === []) {
            Notification::make()
                ->warning()
                ->title('No Draft Templates Selected')
                ->body('Select at least one draft template that still needs Meta approval.')
                ->send();
        }
    }
}

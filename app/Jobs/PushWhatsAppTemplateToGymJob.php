<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsappTemplate;
use App\Services\WhatsApp\TemplateNameCooldown;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class PushWhatsAppTemplateToGymJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public int $timeout = 120;

    public function __construct(
        public int $templateId,
        public ?int $pusherUserId = null
    ) {}

    public function handle(): void
    {
        $template = WhatsappTemplate::query()->find($this->templateId);

        if (! $template) {
            Log::warning('PushWhatsAppTemplateToGymJob: Template not found', [
                'template_id' => $this->templateId,
            ]);

            return;
        }

        $gyms = $this->getActiveGyms();

        if ($gyms->isEmpty()) {
            Log::info('PushWhatsAppTemplateToGymJob: No active gyms found');

            return;
        }

        $pushedCount = 0;

        foreach ($gyms as $gym) {
            if ($this->pushTemplateToGym($template, $gym)) {
                $pushedCount++;
            }
        }

        Log::info('PushWhatsAppTemplateToGymJob: Template pushed to gyms', [
            'template_id' => $this->templateId,
            'gym_count' => $pushedCount,
            'template_name' => $template->name,
            'pushed_by' => $this->pusherUserId,
        ]);
    }

    protected function getActiveGyms(): Collection
    {
        return Gym::query()->whereHas('users', function (Builder $query) {
            $query->where('users.is_active', true);
        })->get();
    }

    protected function pushTemplateToGym(WhatsappTemplate $template, Gym $gym): bool
    {
        $exists = WhatsappTemplate::query()->where('gym_id', $gym->id)
            ->where('name', $template->name)
            ->exists();

        if ($exists) {
            Log::debug('PushWhatsAppTemplateToGymJob: Template already exists, skipping', [
                'template_id' => $this->templateId,
                'gym_id' => $gym->id,
                'template_name' => $template->name,
            ]);

            return false;
        }

        $availableAfter = TemplateNameCooldown::availableAfter($gym->id, $template->name);

        if ($availableAfter !== null) {
            Log::warning('PushWhatsAppTemplateToGymJob: Template name is within the 30-day deletion cooldown, skipping', [
                'template_id' => $this->templateId,
                'gym_id' => $gym->id,
                'template_name' => $template->name,
                'available_after' => $availableAfter->toDateString(),
            ]);

            return false;
        }

        WhatsappTemplate::query()->create([
            'gym_id' => $gym->id,
            'name' => $template->name,
            'display_name' => $template->display_name,
            'body' => $template->body,
            'category' => $template->category,
            'header_type' => $template->header_type?->value,
            'header_text' => $template->header_text,
            'footer' => $template->footer,
            'media_path' => $template->media_path,
            'media_filename' => $template->media_filename,
            'media_mime' => $template->media_mime,
            'media_size' => $template->media_size,
            'variables' => $template->variables,
            'variable_count' => $template->variable_count,
            'variable_placeholder' => $template->variable_placeholder,
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
            'is_active' => true,
        ]);

        Log::info('PushWhatsAppTemplateToGymJob: Template pushed to gym', [
            'template_id' => $this->templateId,
            'gym_id' => $gym->id,
            'template_name' => $template->name,
        ]);

        return true;
    }

    public function failed(Throwable $exception): void
    {
        Log::error('PushWhatsAppTemplateToGymJob permanently failed', [
            'template_id' => $this->templateId,
            'error' => $exception->getMessage(),
        ]);
    }
}

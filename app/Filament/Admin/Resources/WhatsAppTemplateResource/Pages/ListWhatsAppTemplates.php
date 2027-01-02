<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages;

use App\Actions\WhatsAppTemplate\SubmitDraftTemplatesAction;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateNameCooldown;
use App\Support\TemplateVariableMap;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Cache;

class ListWhatsAppTemplates extends ListRecords
{
    protected static string $resource = WhatsAppTemplateResource::class;

    protected static string $view = 'filament.admin.resources.whatsapp-template-resource.list-whatsapp-templates';

    protected function getHeaderActions(): array
    {
        return [
            // Import from Global Defaults
            Action::make('importDefault')
                ->label('Import Default Templates')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Import Default Templates')
                ->modalDescription('Select the templates you want to import. Existing templates with the same name will be skipped.')
                ->form([
                    CheckboxList::make('template_names')
                        ->label('Select Templates')
                        ->options(
                            fn () => WhatsAppTemplate::getDefaults()
                                ->mapWithKeys(fn ($template) => [$template->name => $template->display_name ?? $template->name])
                                ->all()
                        )
                        ->columns(2)
                        ->required(),
                ])
                ->action(fn (array $data) => $this->importDefaultTemplatesAction($data)),

            Action::make('submitAllDrafts')
                ->label('Submit All Drafts')
                ->icon('heroicon-o-paper-airplane')
                ->color('primary')
                ->visible(fn (): bool => $this->getDraftTemplateCount() > 0)
                ->requiresConfirmation()
                ->modalHeading('Submit All Drafts for Meta Approval')
                ->modalDescription(fn (): string => sprintf(
                    'This will submit %d draft template(s) to Meta for review. Only approved templates can be used in broadcasts and automated notifications.',
                    $this->getDraftTemplateCount()
                ))
                ->modalSubmitActionLabel('Submit All Drafts')
                ->action(function (): void {
                    $tenantId = WhatsAppTemplateResource::getTenantKey();

                    if ($tenantId === null) {
                        Notification::make()
                            ->danger()
                            ->title('Error')
                            ->body('No gym selected.')
                            ->send();

                        return;
                    }

                    resolve(SubmitDraftTemplatesAction::class)->submitAllForGym($tenantId);
                }),

            CreateAction::make()
                ->label('New Template')
                ->icon('heroicon-o-plus'),
        ];
    }

    public function getDraftTemplateCount(): int
    {
        $tenantId = WhatsAppTemplateResource::getTenantKey();

        if ($tenantId === null) {
            return 0;
        }

        return WhatsAppTemplate::eligibleDraftsForGym($tenantId)->count();
    }

    private function importDefaultTemplatesAction(array $data): void
    {
        /** @var \App\Models\Gym|null $tenant */
        $tenant = Filament::getTenant();
        if (! $tenant) {
            Notification::make()
                ->danger()
                ->title('Error')
                ->body('No gym selected.')
                ->send();

            return;
        }

        $selectedNames = is_array($data['template_names'] ?? null) ? $data['template_names'] : [];

        if (blank($selectedNames)) {
            Notification::make()
                ->info()
                ->title('No Selection')
                ->body('Please select at least one template to import.')
                ->send();

            return;
        }

        $globalDefaults = WhatsAppTemplate::getDefaults()->keyBy('name');
        $existingNames = WhatsAppTemplate::query()
            ->where('gym_id', $tenant->id)
            ->pluck('name')
            ->all();

        /** @var \Illuminate\Support\Collection<int, WhatsAppTemplate> $templatesToImport */
        $templatesToImport = collect();
        $cooldownBlocked = [];
        $skippedCount = 0;

        foreach ($selectedNames as $selectedName) {
            if (! is_string($selectedName) || ! $globalDefaults->has($selectedName)) {
                $skippedCount++;

                continue;
            }

            if (in_array($selectedName, $existingNames, true)) {
                $skippedCount++;

                continue;
            }

            $availableAfter = TemplateNameCooldown::availableAfter($tenant->id, $selectedName);

            if ($availableAfter !== null) {
                $cooldownBlocked[$selectedName] = $availableAfter->toDateString();
                $skippedCount++;

                continue;
            }

            $template = $globalDefaults->get($selectedName);

            if (! $template instanceof WhatsAppTemplate) {
                $skippedCount++;

                continue;
            }

            $templatesToImport->push($template);
        }

        $importedCount = $templatesToImport->count();

        if ($templatesToImport->isNotEmpty()) {
            $importData = $templatesToImport->map(fn ($template) => [
                'gym_id' => $tenant->id,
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
                'variables' => json_encode($template->variables),
                'variable_count' => $template->variable_count,
                'variable_placeholder' => json_encode(
                    TemplateVariableMap::normalize($template->variable_placeholder) ?? ['header' => [], 'body' => []],
                    JSON_THROW_ON_ERROR
                ),
                'status' => WhatsAppTemplateStatusEnum::DRAFT,
                'is_default' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();

            WhatsAppTemplate::query()->insert($importData);

            Cache::forget(WhatsAppTemplate::NAVIGATION_BADGE_CACHE_KEY . $tenant->id);
        }

        if ($cooldownBlocked !== []) {
            $blockedDescriptions = [];

            foreach ($cooldownBlocked as $name => $availableAfter) {
                $blockedDescriptions[] = "{$name} (available after {$availableAfter})";
            }

            Notification::make()
                ->warning()
                ->title('Template Name Unavailable')
                ->body('The following template names are locked for 30 days after deletion: ' . implode(', ', $blockedDescriptions) . '.')
                ->send();
        }

        if ($importedCount > 0) {
            Notification::make()
                ->success()
                ->title('Templates Imported!')
                ->body("Imported {$importedCount} template(s). Skipped {$skippedCount} existing template(s).")
                ->send();
        } elseif ($cooldownBlocked === []) {
            Notification::make()
                ->info()
                ->title('No New Templates')
                ->body("Selected template(s) already exist ({$skippedCount} template(s)).")
                ->send();
        }
    }
}

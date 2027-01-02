<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages;

use App\Enums\TemplateCategoryEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Filament\Concerns\InteractsWithTemplateVariableInsertion;
use App\Models\Gym;
use App\Services\WhatsApp\TemplateContentValidator;
use App\Support\TemplateVariableMap;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateWhatsAppTemplate extends CreateRecord
{
    use InteractsWithTemplateVariableInsertion;

    protected static string $resource = WhatsAppTemplateResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        /** @var Gym|null $tenant */
        $tenant = Filament::getTenant();

        $data['gym_id'] = $tenant?->id;
        $data['status'] = WhatsAppTemplateStatusEnum::DRAFT;
        $data['whatsapp_account_id'] = $tenant?->whatsappAccount?->id;

        // Handle default template selection — merge variable_placeholder from default
        if (filled($data['_default_template'] ?? null)) {
            $rawKey = $data['_default_template'];
            $defaultKey = is_scalar($rawKey) ? (string) $rawKey : '';
            $templates = WhatsAppTemplateResource::getDefaultTemplatesForForm();
            if (isset($templates[$defaultKey])) {
                $template = $templates[$defaultKey];
                $data['name'] = $template['name'];
                $nameStr = is_scalar($template['name'] ?? null) ? (string) $template['name'] : '';
                $dispStr = is_scalar($template['display_name'] ?? null) ? (string) $template['display_name'] : ucwords(str_replace('_', ' ', $nameStr));
                $data['display_name'] = $dispStr;
                $data['body'] = $template['body'];
                $data['category'] = $template['category'] ?? TemplateCategoryEnum::UTILITY->value;

                $blueprintHeaderType = $template['header_type'] ?? null;
                if ($blueprintHeaderType instanceof WhatsAppTemplateHeaderTypeEnum) {
                    $data['header_type'] = $blueprintHeaderType->value;
                } elseif (filled($blueprintHeaderType)) {
                    $data['header_type'] = $blueprintHeaderType;
                }

                if (filled($template['header_text'] ?? null)) {
                    $data['header_text'] = $template['header_text'];
                }

                if (filled($template['footer'] ?? null)) {
                    $data['footer'] = $template['footer'];
                }

                if (filled($template['media_path'] ?? null)) {
                    $data['media_path'] = $template['media_path'];
                    $data['media_filename'] = $template['media_filename'] ?? basename((string) $template['media_path']);
                    $data['media_mime'] = $template['media_mime'] ?? null;
                    $data['media_size'] = $template['media_size'] ?? null;
                }

                if (filled($template['variable_placeholder'] ?? null)) {
                    $formPlaceholders = is_array($data['variable_placeholder'] ?? null) ? $data['variable_placeholder'] : [];
                    $defaultPlaceholders = is_array($template['variable_placeholder']) ? $template['variable_placeholder'] : [];

                    $mergedHeader = TemplateVariableMap::header($formPlaceholders);
                    if ($mergedHeader === []) {
                        $mergedHeader = TemplateVariableMap::header($defaultPlaceholders);
                    }

                    /** @var array<string, mixed> $merged */
                    $merged = TemplateVariableMap::body($defaultPlaceholders);

                    foreach (TemplateVariableMap::body($formPlaceholders) as $num => $formValues) {
                        if (is_array($formValues) && isset($formValues[0]) && is_array($formValues[0])) {
                            $formValues = $formValues[0];
                        }

                        if (! is_array($formValues)) {
                            continue;
                        }

                        foreach ($formValues as $key => $value) {
                            if (is_string($key) && filled($value)) {
                                /** @var array<string, mixed> $numMerged */
                                $numMerged = is_array($merged[$num] ?? null) ? $merged[$num] : [];
                                $numMerged[$key] = $value;
                                $merged[$num] = $numMerged;
                            }
                        }
                    }

                    $data['variable_placeholder'] = [
                        'header' => $mergedHeader,
                        'body' => $merged,
                    ];
                }
            }
        }

        // Remove the temporary field
        unset($data['_default_template']);

        // Normalize: fill null/missing values, build variables array
        $data = WhatsAppTemplateResource::normalizeTemplateData($data);

        TemplateContentValidator::assertFormContentData(
            $data,
            WhatsAppTemplateResource::providerTypeForCurrentTenant(),
        );

        return $data;
    }

    /**
     * Display a success notification after template creation.
     */
    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Template Created!')
            ->body('Your template has been saved as a draft. Submit it for Meta approval when ready.')
            ->send();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource\Pages;

use App\Filament\Concerns\InteractsWithTemplateVariableInsertion;
use App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateContentNormalizer;
use App\Services\WhatsApp\TemplateContentValidator;
use Filament\Resources\Pages\CreateRecord;

class CreateWhatsAppTemplate extends CreateRecord
{
    use InteractsWithTemplateVariableInsertion;

    protected static string $resource = WhatsAppTemplateResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['is_default'] = true;
        $data['gym_id'] = null;

        return $this->normalizeBlueprintData($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->normalizeBlueprintData($data);
    }

    protected function afterCreate(): void
    {
        /** @var WhatsAppTemplate $record */
        $record = $this->record;

        $record->is_default = true;
        $record->gym_id = null;
        $record->save();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeBlueprintData(array $data): array
    {
        $data = TemplateContentNormalizer::normalize($data);
        TemplateContentValidator::assertFormContentData($data, null);

        return $data;
    }
}

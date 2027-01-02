<?php

declare(strict_types=1);

namespace App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource\Pages;

use App\Actions\WhatsAppTemplate\DeleteTemplateAction;
use App\Filament\Concerns\InteractsWithTemplateVariableInsertion;
use App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource;
use App\Jobs\PushWhatsAppTemplateToGymJob;
use App\Models\Gym;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateContentNormalizer;
use App\Services\WhatsApp\TemplateContentValidator;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Builder;

class EditWhatsAppTemplate extends EditRecord
{
    use InteractsWithTemplateVariableInsertion;

    protected static string $resource = WhatsAppTemplateResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var WhatsAppTemplate $record */
        $record = $this->getRecord();

        $data = TemplateContentNormalizer::mergeStoredVariableMap($data, $record->variable_placeholder);
        $data = TemplateContentNormalizer::normalize($data);
        TemplateContentValidator::assertFormContentData($data, null);

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('push')
                ->label('Push to All Gyms')
                ->icon('heroicon-o-cloud-arrow-up')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Push Template to All Gyms')
                ->modalDescription(fn () => "This will copy \"{$this->getRecord()->display_name}\" to all gyms with active users that don't already have a template with the same name. Existing templates with the same name will NOT be overwritten.")
                ->before(function () {
                    $gymCount = Gym::query()->whereHas('users', function (Builder $query) {
                        $query->where('users.is_active', true);
                    })->count();

                    dispatch(new PushWhatsAppTemplateToGymJob($this->getRecord()->id));

                    Notification::make()
                        ->success()
                        ->title('Template Push Started')
                        ->body("Template is being pushed to {$gymCount} active gyms in the background.")
                        ->send();
                }),
            DeleteAction::make()
                ->using(function (WhatsAppTemplate $record): bool {
                    return resolve(DeleteTemplateAction::class)($record);
                }),
        ];
    }
}

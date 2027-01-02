<?php

declare(strict_types=1);

namespace App\Filament\Components;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateContentNormalizer;
use App\Services\WhatsApp\TemplateContentValidator;
use Closure;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Shared Header modality and Header text authoring section for the Admin and
 * SuperAdmin WhatsApp template forms.
 */
final class WhatsAppTemplateHeaderSchema
{
    public static function make(?string $providerType, Closure $isLocked): Section
    {
        $isTwilio = $providerType === WhatsAppProviderTypeEnum::TWILIO->value;

        return Section::make('Template Header')
            ->description('Choose what appears at the top of the message. Header and media layouts are mutually exclusive.')
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->iconColor('primary')
            ->schema([
                Select::make('header_type')
                    ->label('Header modality')
                    ->options(WhatsAppTemplateHeaderTypeEnum::toSelectArray())
                    ->default(WhatsAppTemplateHeaderTypeEnum::NONE->value)
                    ->live()
                    ->disabled($isLocked)
                    ->disableOptionWhen(fn (string $value): bool => $isTwilio
                        && $value === WhatsAppTemplateHeaderTypeEnum::TEXT->value)
                    ->rules([
                        fn (): Closure => TemplateContentValidator::headerTypeValidationRule($providerType),
                    ])
                    ->helperText($isTwilio
                        ? TemplateContentValidator::TWILIO_TEXT_HEADER_MESSAGE
                        : 'None sends a body-only message. Text adds a short title above the message body.'),

                TextInput::make('header_text')
                    ->label('Header text')
                    ->placeholder('e.g., Payment reminder for {{1}}')
                    ->extraInputAttributes(['data-wa-template-header-input' => 'true'])
                    ->hint(static function (Get $get, ?WhatsAppTemplate $record = null) use ($isLocked): ?Htmlable {
                        if ($isLocked($record)) {
                            return null;
                        }

                        if (TemplateContentNormalizer::normalizeModality($get('header_type')) !== WhatsAppTemplateHeaderTypeEnum::TEXT->value) {
                            return null;
                        }

                        return view('filament.components.whatsapp-template-editor-tools', ['target' => 'header']);
                    })
                    ->readOnly($isLocked)
                    ->live(debounce: 300)
                    ->visible(fn (Get $get): bool => TemplateContentNormalizer::normalizeModality($get('header_type')) === WhatsAppTemplateHeaderTypeEnum::TEXT->value)
                    ->required(fn (Get $get): bool => TemplateContentNormalizer::normalizeModality($get('header_type')) === WhatsAppTemplateHeaderTypeEnum::TEXT->value)
                    ->validationMessages([
                        'required' => TemplateContentValidator::HEADER_TEXT_REQUIRED_MESSAGE,
                    ])
                    ->rules([
                        fn (Get $get): Closure => TemplateContentValidator::headerTextValidationRule($get('header_type'), $providerType),
                    ])
                    ->helperText('Up to 60 characters. One variable allowed: {{1}}. Markdown characters (*, _, ~, `) are not allowed on Meta.'),
            ])
            ->columns(1)
            ->collapsible();
    }
}

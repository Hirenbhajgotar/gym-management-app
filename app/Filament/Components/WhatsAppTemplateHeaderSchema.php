<?php

declare(strict_types=1);

namespace App\Filament\Components;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateContentNormalizer;
use App\Services\WhatsApp\TemplateContentValidator;
use App\Services\WhatsApp\TemplateMediaStorage;
use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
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
                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                        if (! self::isMediaModality($state)) {
                            $set('media_path', null);
                            $set('media_filename', null);
                        }
                    })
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

                FileUpload::make('media_path')
                    ->label('Header media file')
                    ->disk(fn (): string => TemplateMediaStorage::diskName())
                    ->directory(fn (): string => TemplateMediaStorage::directory())
                    ->visibility(TemplateMediaStorage::visibility())
                    ->storeFileNamesIn('media_filename')
                    ->acceptedFileTypes(fn (Get $get): array => self::acceptedMimeTypes($get('header_type')))
                    ->maxSize(fn (Get $get): int => self::maxSizeInKilobytes($get('header_type')))
                    ->disabled($isLocked)
                    ->live()
                    ->visible(fn (Get $get): bool => self::isMediaModality($get('header_type')))
                    ->required(fn (Get $get, ?WhatsAppTemplate $record = null): bool => ! $isLocked($record)
                        && self::isMediaModality($get('header_type')))
                    ->validationMessages([
                        'required' => TemplateContentValidator::MEDIA_REQUIRED_MESSAGE,
                    ])
                    ->rules([
                        fn (Get $get, ?WhatsAppTemplate $record = null): Closure => $isLocked($record)
                            ? static function (string $attribute, mixed $value, Closure $fail): void {}
                            : TemplateContentValidator::mediaUploadValidationRule($get('header_type')),
                    ])
                    ->helperText(fn (Get $get): string => self::mediaHelperText($get('header_type')))
                    ->imagePreviewHeight('150'),
            ])
            ->columns(1)
            ->collapsible();
    }

    private static function isMediaModality(mixed $headerType): bool
    {
        return TemplateMediaStorage::isMediaModality(
            TemplateContentNormalizer::normalizeModality($headerType),
        );
    }

    /**
     * @return list<string>
     */
    private static function acceptedMimeTypes(mixed $headerType): array
    {
        $modality = TemplateContentNormalizer::normalizeModality($headerType);

        if (TemplateMediaStorage::isMediaModality($modality)) {
            return TemplateMediaStorage::allowedMimeTypesFor($modality);
        }

        return ['image/jpeg', 'image/png', 'application/pdf'];
    }

    private static function maxSizeInKilobytes(mixed $headerType): int
    {
        $modality = TemplateContentNormalizer::normalizeModality($headerType);
        $maxBytes = TemplateMediaStorage::maxBytesFor($modality)
            ?? TemplateMediaStorage::DOCUMENT_MAX_BYTES;

        return intdiv($maxBytes, 1024);
    }

    private static function mediaHelperText(mixed $headerType): string
    {
        return match (TemplateContentNormalizer::normalizeModality($headerType)) {
            WhatsAppTemplateHeaderTypeEnum::IMAGE->value => 'JPEG or PNG up to 5 MB. Use a clear image.',
            WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value => 'PDF up to 16 MB.',
            default => 'Upload a header image (JPEG or PNG up to 5 MB) or a PDF document (up to 16 MB).',
        };
    }
}

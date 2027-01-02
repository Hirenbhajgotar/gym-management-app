<?php

declare(strict_types=1);

namespace App\Filament\Components;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Services\WhatsApp\TemplateContentValidator;
use Closure;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;

/**
 * Shared optional Template footer authoring section for the Admin and
 * SuperAdmin WhatsApp template forms.
 */
final class WhatsAppTemplateFooterSchema
{
    public static function make(?string $providerType, Closure $isLocked): Section
    {
        $isTwilio = $providerType === WhatsAppProviderTypeEnum::TWILIO->value;

        return Section::make('Template Footer')
            ->description('Optional static text shown below the message body, such as legal or opt-out wording.')
            ->icon('heroicon-o-bars-3-bottom-left')
            ->iconColor('primary')
            ->schema([
                TextInput::make('footer')
                    ->label('Footer text')
                    ->placeholder('e.g., Reply STOP to opt out')
                    ->readOnly($isLocked)
                    ->live(debounce: 300)
                    ->rules([
                        fn (): Closure => TemplateContentValidator::footerValidationRule($providerType),
                    ])
                    ->helperText($isTwilio
                        ? 'Up to 60 characters. Variables are not allowed. ' . TemplateContentValidator::FOOTER_TWILIO_NEWLINES_MESSAGE . ' ' . TemplateContentValidator::FOOTER_TWILIO_EMOJI_MESSAGE
                        : 'Up to 60 characters. Static text only — variables are not allowed.'),
            ])
            ->columns(1)
            ->collapsible();
    }
}

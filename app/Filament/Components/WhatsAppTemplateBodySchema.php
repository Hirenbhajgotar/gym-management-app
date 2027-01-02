<?php

declare(strict_types=1);

namespace App\Filament\Components;

use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateBodySerializer;
use App\Services\WhatsApp\TemplateContentValidator;
use Closure;
use Filament\Forms\Components\RichEditor;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Shared rich body editor for the Admin and SuperAdmin WhatsApp template forms.
 *
 * The editor exposes only bold, italic, and strikethrough controls. Rich-editor
 * HTML is serialized to canonical Meta markers on save and markers are parsed
 * back into HTML on edit, so WYSIWYG editing never stores HTML.
 */
final class WhatsAppTemplateBodySchema
{
    /**
     * @var array<int, string>
     */
    public const TOOLBAR_BUTTONS = [
        'bold',
        'italic',
        'strike',
    ];

    public static function make(Closure $isLocked): RichEditor
    {
        return RichEditor::make('body')
            ->label('Body text')
            ->required()
            ->toolbarButtons(self::TOOLBAR_BUTTONS)
            ->extraInputAttributes(['data-wa-template-body-editor' => 'true'])
            ->hint(static function (?WhatsAppTemplate $record = null) use ($isLocked): ?Htmlable {
                if ($isLocked($record)) {
                    return null;
                }

                return view('filament.components.whatsapp-template-editor-tools', ['target' => 'body']);
            })
            ->placeholder('Hi {{1}}, your membership at {{2}} is due for renewal on {{3}}. Please renew to continue enjoying our services.')
            ->formatStateUsing(static fn (mixed $state): string => is_string($state)
                ? TemplateBodySerializer::markersToHtml($state)
                : '')
            ->dehydrateStateUsing(static fn (mixed $state): string => is_string($state)
                ? TemplateBodySerializer::htmlToMarkers($state)
                : '')
            ->mutateStateForValidationUsing(static fn (mixed $state): string => is_string($state)
                ? TemplateBodySerializer::htmlToMarkers($state)
                : '')
            ->live(debounce: 500)
            ->disabled($isLocked)
            ->rules([
                fn (): Closure => TemplateContentValidator::bodyValidationRule(),
            ]);
    }
}

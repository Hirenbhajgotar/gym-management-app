<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateBodySerializer;
use App\Services\WhatsApp\TemplateEditContract;
use App\Services\WhatsApp\TemplateVariableEditor;

/**
 * Livewire entry points for the WhatsApp template add-variable button.
 *
 * Numbering is computed per component map: the header inserts its own {{1}}
 * and the body inserts {{1}} then max+1, independent of the other component.
 */
trait InteractsWithTemplateVariableInsertion
{
    public function nextTemplateVariableToken(string $component): string
    {
        return TemplateVariableEditor::nextToken($component, $this->templateComponentMarkers($component));
    }

    public function insertNextTemplateVariable(string $component, ?int $position = null): string
    {
        $text = $this->templateComponentMarkers($component);
        $token = TemplateVariableEditor::nextToken($component, $text);

        if ($this->templateContentIsLocked()) {
            return $token;
        }

        $updated = TemplateVariableEditor::insertAt($text, $token, $position);

        if ($component === TemplateVariableEditor::COMPONENT_HEADER) {
            $this->data['header_text'] = $updated;
        } else {
            $this->data['body'] = TemplateBodySerializer::markersToHtml($updated);
        }

        return $token;
    }

    private function templateComponentMarkers(string $component): string
    {
        if ($component === TemplateVariableEditor::COMPONENT_HEADER) {
            $headerText = $this->data['header_text'] ?? null;

            return is_string($headerText) ? $headerText : '';
        }

        if ($component === TemplateVariableEditor::COMPONENT_BODY) {
            $body = $this->data['body'] ?? null;

            return is_string($body) ? TemplateBodySerializer::htmlToMarkers($body) : '';
        }

        return '';
    }

    private function templateContentIsLocked(): bool
    {
        $record = $this->getRecord();

        return $record instanceof WhatsAppTemplate && TemplateEditContract::isContentLocked($record);
    }
}

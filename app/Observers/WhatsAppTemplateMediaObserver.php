<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateMediaCleanup;

/**
 * Releases old template header media whenever a template stops referencing it.
 */
final class WhatsAppTemplateMediaObserver
{
    public function updated(WhatsAppTemplate $template): void
    {
        if (! $template->wasChanged('media_path')) {
            return;
        }

        $previousPath = $template->getOriginal('media_path');
        $currentPath = $template->getAttribute('media_path');

        if (! is_string($previousPath) || $previousPath === $currentPath) {
            return;
        }

        TemplateMediaCleanup::release($previousPath, (int) $template->getKey());
    }

    public function deleted(WhatsAppTemplate $template): void
    {
        $this->releaseForDeletedTemplate($template);
    }

    public function forceDeleted(WhatsAppTemplate $template): void
    {
        $this->releaseForDeletedTemplate($template);
    }

    private function releaseForDeletedTemplate(WhatsAppTemplate $template): void
    {
        $path = $template->getAttribute('media_path');

        if (! is_string($path)) {
            return;
        }

        TemplateMediaCleanup::release($path, (int) $template->getKey());
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\WhatsAppAccount;

use App\Models\WhatsAppAccount;
use App\Services\WhatsAppTemplateService;

class ImportDefaultTemplatesAction
{
    public function __construct(
        private readonly WhatsAppTemplateService $templateService,
    ) {}

    public function __invoke(WhatsAppAccount $account): bool
    {
        if (! $account->isEligibleForDefaultTemplateImport()) {
            return false;
        }

        $this->templateService->createDefaultTemplates($account->gym_id);

        $account->default_templates_imported_at = now();
        $account->save();

        return true;
    }
}

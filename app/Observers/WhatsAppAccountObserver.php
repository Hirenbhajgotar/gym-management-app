<?php

declare(strict_types=1);

namespace App\Observers;

use App\Helpers\ParserHelper;
use App\Jobs\ImportDefaultWhatsAppTemplatesJob;
use App\Models\WhatsAppAccount;
use App\Providers\WhatsAppProviderFactory;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class WhatsAppAccountObserver implements ShouldHandleEventsAfterCommit
{
    /**
     * Handle the WhatsAppAccount "created" event.
     */
    public function created(WhatsAppAccount $whatsAppAccount): void
    {
        $this->clearCache();
        $this->clearFactoryCache($whatsAppAccount);
        $this->importDefaultTemplatesIfEligible($whatsAppAccount);
    }

    /**
     * Handle the WhatsAppAccount "updated" event.
     */
    public function updated(WhatsAppAccount $whatsAppAccount): void
    {
        $this->clearCache();
        $this->clearFactoryCache($whatsAppAccount);
        $this->importDefaultTemplatesIfEligible($whatsAppAccount);
    }

    /**
     * Handle the WhatsAppAccount "deleted" event.
     */
    public function deleted(WhatsAppAccount $whatsAppAccount): void
    {
        $this->clearCache();
        $this->clearFactoryCache($whatsAppAccount);
    }

    /**
     * Handle the WhatsAppAccount "restored" event.
     */
    public function restored(WhatsAppAccount $whatsAppAccount): void
    {
        $this->clearCache();
        $this->clearFactoryCache($whatsAppAccount);
    }

    /**
     * Handle the WhatsAppAccount "force deleted" event.
     */
    public function forceDeleted(WhatsAppAccount $whatsAppAccount): void
    {
        $this->clearCache();
        $this->clearFactoryCache($whatsAppAccount);
    }

    private function clearCache(): void
    {
        ParserHelper::clearCache([
            WhatsAppAccount::NAVIGATION_BADGE_CACHE_KEY,
        ]);
    }

    private function clearFactoryCache(WhatsAppAccount $whatsAppAccount): void
    {
        WhatsAppProviderFactory::invalidateProviderCache($whatsAppAccount->gym_id);
    }

    private function importDefaultTemplatesIfEligible(WhatsAppAccount $whatsAppAccount): void
    {
        if (! $whatsAppAccount->isEligibleForDefaultTemplateImport()) {
            return;
        }

        dispatch(new ImportDefaultWhatsAppTemplatesJob($whatsAppAccount->gym_id));
    }
}

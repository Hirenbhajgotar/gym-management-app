<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\WhatsAppAccount\ImportDefaultTemplatesAction;
use App\Models\WhatsAppAccount;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportDefaultWhatsAppTemplatesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 180;

    public int $uniqueFor = 300;

    public function __construct(
        public readonly int $gymId,
    ) {
        $queue = config('queue.templates_queue');

        $this->onQueue(is_string($queue) && trim($queue) !== '' ? $queue : 'whatsapp-templates');
    }

    public function uniqueId(): string
    {
        return "import-default-whatsapp-templates:gym:{$this->gymId}";
    }

    public function handle(): void
    {
        $account = WhatsAppAccount::query()->where('gym_id', $this->gymId)->first();

        if (! $account) {
            Log::warning('ImportDefaultWhatsAppTemplatesJob: no WhatsApp account found', [
                'gym_id' => $this->gymId,
            ]);

            return;
        }

        $imported = resolve(ImportDefaultTemplatesAction::class)($account);

        if (! $imported) {
            Log::info('ImportDefaultWhatsAppTemplatesJob: skipped', [
                'gym_id' => $this->gymId,
                'already_imported' => $account->hasImportedDefaultTemplates(),
                'active' => $account->isActive(),
                'verified' => $account->isVerified(),
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('ImportDefaultWhatsAppTemplatesJob: job failed', [
            'gym_id' => $this->gymId,
            'error' => $exception->getMessage(),
            'exception' => get_class($exception),
        ]);
    }
}

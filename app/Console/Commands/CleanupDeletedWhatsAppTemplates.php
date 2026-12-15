<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\WhatsAppTemplate;
use App\Providers\WhatsAppProviderFactory;
use App\Services\NotificationService;
use App\Services\WhatsApp\TemplateNameCooldown;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class CleanupDeletedWhatsAppTemplates extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:cleanup-whatsapp-templates';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Permanently delete WhatsApp templates that have been soft-deleted for more than 30 days';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = TemplateNameCooldown::COOLDOWN_DAYS;
        $threshold = now()->subDays($days);
        $templates = WhatsAppTemplate::onlyTrashed()->where('deleted_at', '<=', $threshold)->get();

        if ($templates->isEmpty()) {
            $this->info("No deleted templates older than {$days} days found.");

            return self::SUCCESS;
        }

        foreach ($templates as $template) {
            $this->info("Processing template {$template->id} ({$template->name}) deleted on {$template->deleted_at}");

            if ($template->is_default || blank($template->gym_id)) {
                $this->info('Skipping Default blueprint; no provider deletion is performed.');

                continue;
            }

            try {
                $result = WhatsAppProviderFactory::create((int) $template->gym_id)->deleteTemplate($template);
            } catch (Throwable $e) {
                Log::error('CleanupDeletedWhatsAppTemplates: provider deletion failed with exception', [
                    'template_id' => $template->id,
                    'gym_id' => $template->gym_id,
                    'error' => $e->getMessage(),
                ]);
                $this->error('Provider deletion failed: ' . $e->getMessage());

                continue;
            }

            if (! $result->success) {
                $message = $result->error ?? 'Unknown provider error';

                if ($result->permanentFailure) {
                    Log::error('CleanupDeletedWhatsAppTemplates: permanent provider deletion failure', [
                        'template_id' => $template->id,
                        'gym_id' => $template->gym_id,
                        'name' => $template->name,
                        'error' => $message,
                    ]);

                    NotificationService::notifyAdmins(
                        'WhatsApp template deletion failed permanently',
                        "The provider template \"{$template->name}\" could not be permanently deleted: {$message}. The local record remains soft-deleted.",
                        'danger',
                    );

                    $this->error('Permanent provider deletion failure: ' . $message);
                } else {
                    Log::warning('CleanupDeletedWhatsAppTemplates: transient provider deletion failure', [
                        'template_id' => $template->id,
                        'gym_id' => $template->gym_id,
                        'name' => $template->name,
                        'error' => $message,
                    ]);

                    $this->error('Provider deletion failed: ' . $message);
                }

                continue;
            }

            $template->forceDelete();
            Log::info("Force deleted WhatsAppTemplate {$template->id} locally");
            $this->info("Permanently deleted template {$template->id} locally.");
        }

        $this->info('Cleanup complete.');

        return self::SUCCESS;
    }
}

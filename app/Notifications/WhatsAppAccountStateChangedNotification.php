<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Gym;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A persisted WhatsApp account or phone number state change.
 *
 * These notices deliberately have no per-type settings gate: a state change is
 * operationally important enough that a hidden toggle must not suppress it.
 * The gym owner receives mail and a database record; managers and receptionists
 * receive only the database record. Both records share one panel-agnostic link.
 */
class WhatsAppAccountStateChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    private const SIGNATURE = 'The Fluxfitness Team';

    /**
     * @param  list<array{label: string, previous: string, current: string}>  $changes
     */
    public function __construct(
        public Gym $gym,
        public array $changes,
        public bool $isOwner = false,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->isOwner ? ['mail', 'database'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('WhatsApp account state changed — ' . $this->gym->name)
            ->greeting("Hello {$notifiable->name},")
            ->line('Meta reported a change to your WhatsApp account or phone number:')
            ->lines($this->changeLines())
            ->action('Review WhatsApp settings', $this->link())
            ->salutation(self::SIGNATURE);
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $first = $this->changes[0] ?? null;
        $body = $first === null
            ? 'Meta reported a WhatsApp account state change.'
            : $this->describe($first, markdown: false);

        if (count($this->changes) > 1) {
            $body .= ' (+' . (count($this->changes) - 1) . ' more)';
        }

        return FilamentNotification::make()
            ->info()
            ->icon('heroicon-o-information-circle')
            ->title('WhatsApp account state changed')
            ->body($body)
            ->actions([
                Action::make('review')
                    ->label('Review WhatsApp settings')
                    ->url($this->link()),
            ])
            ->getDatabaseMessage();
    }

    /**
     * @return list<string>
     */
    private function changeLines(): array
    {
        return array_map(fn (array $change): string => $this->describe($change), $this->changes);
    }

    /**
     * @param  array{label: string, previous: string, current: string}  $change
     */
    private function describe(array $change, bool $markdown = true): string
    {
        $label = $markdown ? "**{$change['label']}:**" : "{$change['label']}:";

        return "{$label} {$change['previous']} → {$change['current']}";
    }

    /**
     * A single neutral URL that resolves to the reader's panel at click time,
     * so the one stored record works in both the admin and staff panels.
     */
    private function link(): string
    {
        return route('whatsapp.state-notifications', ['tenant' => $this->gym->slug]);
    }
}

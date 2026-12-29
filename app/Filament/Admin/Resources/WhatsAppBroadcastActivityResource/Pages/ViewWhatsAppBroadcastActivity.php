<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource\Pages;

use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Filament\Admin\Pages\WhatsApp\MessageActivity;
use App\Filament\Admin\Pages\WhatsApp\MessageActivityBroadcast;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Models\Gym;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppTemplate;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Infolists\Components\Actions\Action as InfolistAction;
use Filament\Infolists\Components\Grid;
use Filament\Infolists\Components\Group;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\TextEntry\TextEntrySize;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\IconPosition;

/**
 * Read-only broadcast run details. Recipient-level outcomes live on the
 * dedicated drill-down page reached from this infolist.
 */
class ViewWhatsAppBroadcastActivity extends ViewRecord
{
    protected static string $resource = WhatsAppBroadcastActivityResource::class;

    public function getTitle(): string
    {
        /** @var WhatsAppBroadcast $record */
        $record = $this->getRecord();

        return $record->title;
    }

    public function getSubheading(): ?string
    {
        return 'Read-only summary of this broadcast run and its delivery outcomes.';
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        $tenant = Filament::getTenant();
        /** @var WhatsAppBroadcast $record */
        $record = $this->getRecord();

        return [
            Action::make('viewRecipients')
                ->label('View Recipients')
                ->icon('heroicon-o-users')
                ->color('primary')
                ->url($tenant === null ? null : MessageActivityBroadcast::getUrl(
                    ['broadcast' => $record->getKey()],
                    true,
                    'admin',
                    $tenant,
                )),

            Action::make('otherSends')
                ->label('Other Sends')
                ->icon('heroicon-o-list-bullet')
                ->color('gray')
                ->outlined()
                ->url($tenant === null ? null : MessageActivity::getUrl([], true, 'admin', $tenant)),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        $tenant = Filament::getTenant();
        $recipientsUrl = static fn (WhatsAppBroadcast $record): ?string => $tenant === null
            ? null
            : MessageActivityBroadcast::getUrl(
                ['broadcast' => $record->getKey()],
                true,
                'admin',
                $tenant,
            );

        $templateUrl = static function (WhatsAppBroadcast $record) use ($tenant): ?string {
            $template = $record->template;

            if (
                ! $tenant instanceof Gym
                || ! $template instanceof WhatsAppTemplate
                || $template->trashed()
                || ($template->gym_id !== null && (int) $template->gym_id !== (int) $tenant->getKey())
                || ! WhatsAppTemplateResource::canEdit($template)
            ) {
                return null;
            }

            return WhatsAppTemplateResource::getUrl(
                'edit',
                ['record' => $template->getKey()],
                true,
                'admin',
                $tenant,
            );
        };

        $templateDisplayName = static function (WhatsAppBroadcast $record): ?string {
            $template = $record->template;

            if (! $template instanceof WhatsAppTemplate) {
                return null;
            }

            $name = filled($template->display_name) ? $template->display_name : $template->name;

            return $template->trashed() ? $name . ' (deleted)' : $name;
        };

        return $infolist
            ->schema([
                Section::make('Outcome')
                    ->schema([
                        Grid::make(['default' => 2, 'sm' => 3, 'lg' => 5])->schema([
                            TextEntry::make('target_count')
                                ->label('Targeted')
                                ->numeric()
                                ->size(TextEntrySize::Large)
                                ->weight('bold'),

                            TextEntry::make('sent_count')
                                ->label('Sent')
                                ->numeric()
                                ->size(TextEntrySize::Large)
                                ->weight('bold')
                                ->color(fn (int $state): string => $state > 0 ? 'success' : 'gray'),

                            TextEntry::make('failed_count')
                                ->label('Failed')
                                ->numeric()
                                ->size(TextEntrySize::Large)
                                ->weight('bold')
                                ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),

                            TextEntry::make('delivery_rate')
                                ->label('Delivery rate')
                                ->state(static function (WhatsAppBroadcast $record): string {
                                    $total = $record->sent_count + $record->failed_count;

                                    if ($total === 0) {
                                        return '—';
                                    }

                                    return number_format($record->getDeliveryRate(), 1) . '%';
                                })
                                ->size(TextEntrySize::Large)
                                ->weight('bold')
                                ->color(static function (WhatsAppBroadcast $record): string {
                                    $total = $record->sent_count + $record->failed_count;

                                    if ($total === 0) {
                                        return 'gray';
                                    }

                                    $rate = $record->getDeliveryRate();

                                    return match (true) {
                                        $rate >= 95.0 => 'success',
                                        $rate >= 70.0 => 'warning',
                                        default => 'danger',
                                    };
                                }),

                            TextEntry::make('credits_used')
                                ->label('Credits used')
                                ->numeric()
                                ->size(TextEntrySize::Large)
                                ->weight('bold'),
                        ]),
                    ]),

                Grid::make(['default' => 1, 'lg' => 12])->schema([
                    Group::make([
                        Section::make('Broadcast run')
                            ->schema([
                                Grid::make(['default' => 1, 'sm' => 2])->schema([
                                    TextEntry::make('title')
                                        ->label('Broadcast run')
                                        ->weight('bold')
                                        ->url($recipientsUrl),

                                    TextEntry::make('status')
                                        ->label('Run status')
                                        ->badge()
                                        ->color(fn (?WhatsAppBroadcastStatusEnum $state): string => $state?->getColor() ?? 'gray'),

                                    TextEntry::make('template.display_name')
                                        ->label('Template')
                                        ->state($templateDisplayName)
                                        ->placeholder('—')
                                        ->url($templateUrl)
                                        ->color(static fn (WhatsAppBroadcast $record): string => $templateUrl($record) !== null ? 'primary' : 'gray')
                                        ->icon(static fn (WhatsAppBroadcast $record): ?string => $templateUrl($record) !== null ? 'heroicon-m-arrow-top-right-on-square' : null)
                                        ->iconPosition(IconPosition::After)
                                        ->columnSpanFull(),

                                    TextEntry::make('description')
                                        ->label('Notes')
                                        ->visible(fn (WhatsAppBroadcast $record): bool => filled($record->description))
                                        ->columnSpanFull(),
                                ]),

                                Grid::make(['default' => 1, 'sm' => 3])->schema([
                                    TextEntry::make('scheduled_at')
                                        ->label('Scheduled')
                                        ->dateTime('M d, Y g:i A')
                                        ->placeholder('—'),

                                    TextEntry::make('started_at')
                                        ->label('Started')
                                        ->dateTime('M d, Y g:i A')
                                        ->placeholder('—'),

                                    TextEntry::make('completed_at')
                                        ->label('Completed')
                                        ->dateTime('M d, Y g:i A')
                                        ->placeholder('—'),
                                ]),

                                TextEntry::make('skip_reason')
                                    ->label('Skip reason')
                                    ->visible(fn (WhatsAppBroadcast $record): bool => filled($record->skip_reason))
                                    ->icon('heroicon-m-exclamation-triangle')
                                    ->color('warning')
                                    ->weight('medium')
                                    ->columnSpanFull(),
                            ]),

                        Section::make('Recipients')
                            ->description('Inspect the delivery status of every recipient in this broadcast run.')
                            ->compact()
                            ->schema([
                                TextEntry::make('recipients')
                                    ->hiddenLabel()
                                    ->state('View broadcast recipients')
                                    ->icon('heroicon-m-arrow-right')
                                    ->iconPosition(IconPosition::After)
                                    ->color('primary')
                                    ->weight('semibold')
                                    ->url($recipientsUrl),
                            ]),
                    ])->columnSpan(['default' => 1, 'lg' => 7]),

                    Section::make('Template preview')
                        ->headerActions([
                            InfolistAction::make('openTemplate')
                                ->label('Open template')
                                ->icon('heroicon-m-arrow-top-right-on-square')
                                ->iconPosition(IconPosition::After)
                                ->link()
                                ->visible(static fn (WhatsAppBroadcast $record): bool => $templateUrl($record) !== null)
                                ->url($templateUrl),
                        ])
                        ->schema([
                            ViewEntry::make('template_preview')
                                ->hiddenLabel()
                                ->view('filament.admin.resources.whatsapp-broadcast-activity-resource.template-preview')
                                ->viewData(static function (WhatsAppBroadcast $record) use ($templateDisplayName): array {
                                    $template = $record->template;
                                    $statusLabel = $template instanceof WhatsAppTemplate
                                        ? ($template->trashed() ? 'Deleted' : ($template->status?->getLabel() ?? 'Template'))
                                        : 'Unavailable';

                                    return [
                                        'resolvedBody' => static::resolveTemplateBody($record),
                                        'heading' => $templateDisplayName($record) ?? 'Template preview',
                                        'statusLabel' => $statusLabel,
                                    ];
                                }),
                        ])
                        ->columnSpan(['default' => 1, 'lg' => 5]),
                ]),
            ]);
    }

    private static function resolveTemplateBody(WhatsAppBroadcast $record): string
    {
        $template = $record->template;

        if (! $template instanceof WhatsAppTemplate || ! is_string($template->body)) {
            return '';
        }

        $body = $template->body;
        $values = [];

        if (is_array($template->variable_placeholder)) {
            foreach ($template->variable_placeholder as $key => $value) {
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $values[(string) $key] = (string) $value;
                }
            }
        }

        if (is_array($record->message_variables)) {
            foreach ($record->message_variables as $key => $value) {
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $values[(string) $key] = (string) $value;
                }
            }
        }

        foreach ($values as $key => $value) {
            $token = str_starts_with($key, '{{') && str_ends_with($key, '}}')
                ? $key
                : '{{' . $key . '}}';
            $body = str_replace($token, $value, $body);
        }

        return $body;
    }
}

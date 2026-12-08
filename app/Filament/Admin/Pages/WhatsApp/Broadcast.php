<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\WhatsApp;

use App\Enums\TemplateCategoryEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Filament\BasePages\BasePage;
use App\Forms\Components\SummaryStatCard;
use App\Forms\Components\TemplatePicker;
use App\Forms\Components\TemplatePreview;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\MembershipPlan;
use App\Models\Trainer;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\BroadcastMemberQuery;
use App\Services\WhatsApp\BroadcastOrchestrator;
use App\Services\WhatsApp\BroadcastRateLimiter;
use App\Services\WhatsAppBillingService;
use App\Services\WhatsAppVariableResolver;
use Exception;
use Filament\Actions\Action as PageAction;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Forms\Components\Actions;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Split;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Actions\Action as TableAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * @property Form $form
 * @property-read Collection<int, WhatsAppTemplate> $templates
 */
class Broadcast extends BasePage implements HasActions, HasForms, HasTable
{
    use InteractsWithActions, InteractsWithForms, InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'Broadcast';

    protected static ?string $title = 'Broadcast';

    protected static ?string $navigationGroup = 'WhatsApp';

    protected static string $view = 'filament.tenant.pages.whatsapp-broadcast';

    protected static ?int $navigationSort = 5;

    public bool $filtersApplied = false;

    /** @var array<string, mixed> */
    public array $data = [];

    /** @var array<string, mixed> */
    public array $selectedTemplate = [];

    /** @var array<int, mixed> */
    public array $targetMembers = [];

    public int $targetCount = 0;

    /** @var array<string, mixed> */
    public array $messagePreview = [];

    public ?int $scheduledHour = null;

    /** @var array<string, mixed> */
    public array $filters = [
        'plans' => [],
        'trainers' => [],
        'membership_type' => [],
        'payment_status' => [],
    ];

    /** @var array<int, int> */
    public array $selectedMemberIds = [];

    /** @var array<int, int> */
    public array $excludedMemberIds = [];

    protected BroadcastOrchestrator $broadcastOrchestrator;

    public function boot(BroadcastOrchestrator $broadcastOrchestrator): void
    {
        $this->broadcastOrchestrator = $broadcastOrchestrator;
    }

    public function mount(): void
    {
        $this->initializeForm();
    }

    public function defaultRolePermissions(): array
    {
        return [];
    }

    /**
     * @return Collection<int, WhatsAppTemplate>
     */
    #[Computed]
    public function templates(): Collection
    {
        return WhatsAppTemplate::query()
            ->where(function ($query) {
                $query->where('gym_id', $this->getGymId());

                if (config('services.twilio.use_sandbox')) {
                    $query->orWhereNull('gym_id');
                }
            })
            ->approved()
            ->isActive()
            ->get();
    }

    private function initializeForm(): void
    {
        $this->data = [
            'broadcast_mode' => 'filter',
            'selected_member_id' => null,
            'template_id' => '',
            'variables' => [],
            'schedule_type' => 'now',
            'scheduled_at' => null,
            'filters' => [
                'plans' => null,
                'trainers' => null,
                'membership_type' => null,
                'payment_status' => null,
            ],
        ];

        $this->selectedTemplate = [];
        $this->selectedMemberIds = [];
        $this->excludedMemberIds = [];
        $this->targetCount = 0;
        $this->filtersApplied = false;

        /** @var Form $form */
        $form = $this->form;
        $form->fill($this->data);
        $this->resetValidation();
    }

    private function isSingleMemberMode(): bool
    {
        return ($this->data['broadcast_mode'] ?? 'filter') === 'member';
    }

    /**
     * Single source of truth for Recipient selection. The count, recipient
     * table and dispatch path all resolve members through this query.
     *
     * @return Builder<GymMember>
     */
    private function getRecipientQuery(): Builder
    {
        if ($this->isSingleMemberMode()) {
            /** @var mixed $memberId */
            $memberId = $this->data['selected_member_id'] ?? null;
            $query = BroadcastMemberQuery::build($this->getGymId(), [
                'member_id' => filled($memberId) && is_scalar($memberId) ? (int) $memberId : 0,
            ]);
        } else {
            /** @var array<string, mixed> $filters */
            $filters = (array) ($this->data['filters'] ?? []);
            $query = BroadcastMemberQuery::build($this->getGymId(), $filters);
        }

        if ($this->excludedMemberIds !== []) {
            $query->whereNotIn('id', $this->excludedMemberIds);
        }

        return $query;
    }

    /**
     * Recompute the authoritative recipient IDs and count from the current
     * mode, filters and exclusions. Count, modal table and dispatch all read
     * from this shared path.
     */
    private function recomputeRecipients(): void
    {
        /** @var array<int, int> $ids */
        $ids = array_map(
            static fn (mixed $id): int => (int) $id,
            $this->getRecipientQuery()->pluck('id')->toArray(),
        );

        $this->selectedMemberIds = $ids;
        $this->targetCount = count($ids);
    }

    /**
     * Resolve the single selected member into the authoritative recipient IDs
     * and count. The eligibility guards live in BroadcastMemberQuery, so the
     * summary and the eventual dispatch list cannot drift apart.
     */
    private function resolveSingleMember(): void
    {
        $this->recomputeRecipients();

        $this->filtersApplied = $this->targetCount > 0;
    }

    private function applySingleMember(): void
    {
        if (blank($this->data['selected_member_id'] ?? null)) {
            throw ValidationException::withMessages([
                'data.selected_member_id' => 'Member selection required: Please select a member before applying.',
            ]);
        }

        $this->resolveSingleMember();

        /** @var mixed $selectedMemberId */
        $selectedMemberId = $this->data['selected_member_id'] ?? null;

        if ($this->targetCount === 0 && ! in_array((int) $selectedMemberId, $this->excludedMemberIds, true)) {
            throw ValidationException::withMessages([
                'data.selected_member_id' => 'The selected member is not eligible for WhatsApp broadcasts.',
            ]);
        }
    }

    public function getFilteredMemberCount(): int
    {
        return $this->getRecipientQuery()->count();
    }

    public function applyFilters(): void
    {
        $this->resetValidation();

        if ($this->isSingleMemberMode()) {
            $this->applySingleMember();

            return;
        }

        $filters = $this->data['filters'] ?? [];
        $activeFilters = array_filter((array) $filters, fn ($value) => filled($value));

        if (blank($activeFilters)) {
            throw ValidationException::withMessages([
                'data.filters.plans' => 'Audience Filtering required: Please select at least one filter before applying.',
            ]);
        }

        $this->recomputeRecipients();

        if ($this->targetCount === 0) {
            throw ValidationException::withMessages([
                'data.filters.plans' => '0 members match the selected criteria. Please adjust your filters.',
            ]);
        }

        $this->filtersApplied = true;
    }

    public function updatedFilters(): void
    {
        $this->applyFilters();
    }

    public function clearFilters(): void
    {
        $this->data['filters'] = [
            'plans' => null,
            'trainers' => null,
            'membership_type' => null,
            'payment_status' => null,
        ];

        $this->filtersApplied = false;
        $this->excludedMemberIds = [];
        /** @var Form $form */
        $form = $this->form;
        $form->fill($this->data);
        // $this->resetTableSearch();
        // $this->resetTable();
        // $this->targetCount = $this->getAllMemberCount();
        $this->targetCount = 0;
        $this->selectedMemberIds = [];
        $this->resetValidation();
    }

    public function switchMode(string $mode): void
    {
        if (! in_array($mode, ['filter', 'member'], true)) {
            return;
        }

        $this->data['broadcast_mode'] = $mode;
        $this->data['selected_member_id'] = null;
        $this->selectedMemberIds = [];
        $this->excludedMemberIds = [];
        $this->targetCount = 0;
        $this->filtersApplied = false;
        $this->resetValidation();
        $this->resetErrorBag();
    }

    /**
     * Excluded members stay in page state only; a filter change or a member
     * re-selection cannot bring them back until they are restored or the
     * exclusions are cleared by Clear Filters / a mode switch.
     */
    public function excludeMember(int $memberId): void
    {
        if (! in_array($memberId, $this->excludedMemberIds, true)) {
            $this->excludedMemberIds[] = $memberId;
        }

        $this->recomputeRecipients();
        $this->resetErrorBag();
    }

    public function restoreMember(int $memberId): void
    {
        $this->excludedMemberIds = array_values(array_filter(
            $this->excludedMemberIds,
            static fn (int $id): bool => $id !== $memberId,
        ));

        $this->recomputeRecipients();
    }

    /**
     * @return Collection<int, GymMember>
     */
    public function getExcludedMembers(): Collection
    {
        return GymMember::query()
            ->where('gym_id', $this->getGymId())
            ->whereIn('id', $this->excludedMemberIds)
            ->orderBy('id')
            ->get();
    }

    /**
     * The table view includes its own action modals. Mark them as rendered
     * while building the recipients modal so the embedded table cannot render
     * the modal that contains it again.
     */
    private function prepareRecipientModalRendering(): void
    {
        $this->hasActionsModalRendered = true;
        $this->hasTableModalRendered = true;
        $this->hasFormsModalRendered = true;
    }

    private function renderRecipientModalContent(): \Illuminate\Contracts\View\View
    {
        $this->prepareRecipientModalRendering();

        return view('filament.tenant.pages.broadcast-recipients', ['page' => $this]);
    }

    /**
     * Registered as a page action so the recipients modal can also be opened
     * programmatically, in addition to the button beside the summary card.
     */
    public function viewRecipientsAction(): PageAction
    {
        return PageAction::make('viewRecipients')
            ->label('View recipients')
            ->button()
            ->icon('heroicon-o-list-bullet')
            ->modalHeading(fn (): string => 'Recipients (' . number_format($this->targetCount) . ')')
            ->modalWidth('4xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(fn () => $this->renderRecipientModalContent());
    }

    /**
     * The single dispatch control, registered as a page action so it is
     * mountable from the page view and testable through mountAction().
     */
    public function sendBroadcastAction(): PageAction
    {
        return PageAction::make('sendBroadcastAction')
            ->label('Send Broadcast')
            ->icon('heroicon-o-paper-airplane')
            ->color('primary')
            ->requiresConfirmation()
            ->disabled(fn (): bool => blank($this->data['template_id'] ?? null) || $this->targetCount === 0)
            ->tooltip(fn (): ?string => blank($this->data['template_id'] ?? null) || $this->targetCount === 0
                ? $this->getSendBlockedGuidance()
                : null)
            ->modalHeading('Confirm Broadcast Dispatch')
            ->modalDescription(fn (): string => $this->getBroadcastSummary())
            ->modalSubmitActionLabel('Yes, Send Broadcast')
            ->visible(fn (): bool => ! config('services.twilio.use_sandbox'))
            ->action(function (): void {
                $this->sendBroadcast();
            });
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Split::make([
                    Section::make([
                        Section::make('Audience Filtering')
                            ->icon('heroicon-o-funnel')
                            ->schema([
                                Radio::make('broadcast_mode')
                                    ->label('Audience Mode')
                                    ->options([
                                        'filter' => 'Audience filter',
                                        'member' => 'Single member',
                                    ])
                                    ->default('filter')
                                    ->live()
                                    ->afterStateUpdated(fn (?string $state) => $this->switchMode((string) $state)),

                                Select::make('selected_member_id')
                                    ->label('Select Member')
                                    ->searchable()
                                    ->options(function (): array {
                                        /** @var array<int, string> $options */
                                        $options = BroadcastMemberQuery::build($this->getGymId(), [])
                                            ->pluck('name', 'id')
                                            ->toArray();

                                        return $options;
                                    })
                                    ->visible(fn (Get $get): bool => $get('broadcast_mode') === 'member')
                                    ->live()
                                    ->afterStateUpdated(fn () => $this->resolveSingleMember()),

                                Group::make()
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                Select::make('filters.plans')
                                                    ->label('Membership Plan')
                                                    ->multiple()
                                                    ->options(fn () => MembershipPlan::query()->where('gym_id', $this->getGymId())->isActive()->pluck('name', 'id')),

                                                Select::make('filters.trainers')
                                                    ->label('Trainer')
                                                    ->multiple()
                                                    ->options(fn () => Trainer::query()->where('gym_id', $this->getGymId())->pluck('name', 'id')),
                                            ]),

                                        Grid::make(2)
                                            ->schema([
                                                Select::make('filters.membership_type')
                                                    ->label('Active / Inactive')
                                                    ->multiple()
                                                    ->options([
                                                        'active' => 'Active (Membership Valid)',
                                                        'inactive' => 'Inactive (Membership Expired)',
                                                    ]),

                                                Select::make('filters.payment_status')
                                                    ->label('Payment Status')
                                                    ->multiple()
                                                    ->options([
                                                        'pending' => 'Pending',
                                                        'completed' => 'Completed',
                                                        'failed' => 'Failed',
                                                        'expired' => 'Expired',
                                                    ]),
                                            ]),

                                        Grid::make(2)
                                            ->schema([
                                                Actions::make([
                                                    Action::make('clearFilters')
                                                        ->label('Clear Filters')
                                                        ->color('gray')
                                                        ->icon('heroicon-o-x-mark')
                                                        ->action(fn () => $this->clearFilters()),

                                                    Action::make('updateFilters')
                                                        ->label('Apply Filters')
                                                        ->icon('heroicon-o-funnel')
                                                        ->action(fn () => $this->updatedFilters()),
                                                ]),
                                            ]),
                                    ]),
                            ]),

                        Grid::make(['default' => 1, 'sm' => 2])
                            ->schema([
                                SummaryStatCard::make('')
                                    ->icon('heroicon-o-user-group')
                                    ->color('success')
                                    ->stats(function (): string {
                                        $count = count($this->selectedMemberIds);

                                        return 'Total Recipients: ' . number_format($count) . ' | ' . $this->getBillingSummary($count);
                                    }),

                                Actions::make([
                                    Action::make('viewRecipients')
                                        ->label('View recipients')
                                        ->button()
                                        ->icon('heroicon-o-list-bullet')
                                        ->modalHeading(fn (): string => 'Recipients (' . number_format($this->targetCount) . ')')
                                        ->modalWidth('4xl')
                                        ->modalSubmitAction(false)
                                        ->modalCancelActionLabel('Close')
                                        ->modalContent(fn () => $this->renderRecipientModalContent()),
                                ]),
                            ]),

                        Section::make('Template Selection')
                            ->icon('heroicon-o-squares-2x2')
                            ->headerActions([
                                Action::make('manageTemplates')
                                    ->label('Manage Templates')
                                    ->icon('heroicon-o-arrow-top-right-on-square')
                                    ->iconPosition(IconPosition::Before)
                                    ->color('success')
                                    ->link()
                                    ->url(WhatsAppTemplateResource::getUrl())
                                    ->openUrlInNewTab()
                                    ->extraAttributes([
                                        'onclick' => 'window.open(this.href, \'_blank\'); return false;',
                                    ]),
                            ])
                            ->schema(function () {
                                if (blank($this->templates)) {
                                    return [
                                        Placeholder::make('no_templates')
                                            ->hiddenLabel()
                                            ->content('No approved WhatsApp templates found.'),
                                    ];
                                }

                                return [
                                    TemplatePicker::make('template_id')
                                        ->options($this->templates)
                                        ->searchable()
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(fn () => $this->updateTemplatePreview()),
                                ];
                            }),

                        Radio::make('schedule_type')
                            ->label('')
                            ->required()
                            ->options([
                                'now' => 'Send Now',
                                'later' => 'Schedule for Later',
                            ])
                            ->default('now')
                            ->inline()
                            ->inlineLabel(false)
                            ->live(),

                        DateTimePicker::make('scheduled_at')
                            ->label('Schedule Date & Time')
                            ->visible(fn (callable $get) => $get('schedule_type') === 'later')
                            ->minDate(now())
                            ->required(fn (callable $get) => $get('schedule_type') === 'later'),
                    ]),
                    Section::make([
                        // Rate Limit Quota Display
                        Section::make('Broadcast Quota')
                            ->schema([
                                Placeholder::make('quota_info')
                                    ->label('')
                                    ->content(function () {
                                        $gymId = $this->getGymId();

                                        $rateLimiter = resolve(BroadcastRateLimiter::class);

                                        $quota = $rateLimiter->getQuota($gymId);

                                        $remaining = $quota['remaining'];

                                        /** @var WhatsAppBroadcast|null $lastBroadcast */
                                        $lastBroadcast = WhatsAppBroadcast::query()->where('gym_id', $gymId)
                                            ->excludingTerminalStatuses()
                                            ->latest()
                                            ->first();

                                        $cooldownText = '';
                                        if ($lastBroadcast && $lastBroadcast->created_at?->gt(now()->subHour())) {
                                            $nextAllowed = $lastBroadcast->created_at->copy()->addHour();
                                            $minutesLeft = (int) now()->diffInMinutes($nextAllowed, false);
                                            $clockIcon = Blade::render('<x-filament::icon icon="heroicon-o-clock" class="h-3.5 w-3.5 shrink-0" />');
                                            $cooldownText = "<div class='flex items-center gap-1 text-amber-600 dark:text-amber-400 text-xs mt-1'>{$clockIcon}<span>Next broadcast available in {$minutesLeft} minute(s)</span></div>";
                                        }

                                        $statusColor = (is_int($remaining) ? $remaining : 0) > 0 ? 'emerald' : 'red';
                                        $remainingText = is_int($remaining) ? $remaining : 0;

                                        return new HtmlString("
                                            <div class='flex items-center gap-4'>
                                                <div class='flex items-center gap-2'>
                                                    <span class='text-sm text-gray-600 dark:text-gray-400'>Today&#039;s Quota:</span>
                                                    <span class='font-bold text-{$statusColor}-600 dark:text-{$statusColor}-400'>{$remainingText}/2 remaining</span>
                                                </div>
                                            </div>
                                            {$cooldownText}
                                        ");
                                    }),
                            ])
                            ->compact(),

                        Section::make('Template Preview')
                            ->schema([
                                TemplatePreview::make('template_preview')
                                    ->template(fn () => $this->data['template_id'] ?? $this->selectedTemplate['id'] ?? null)
                                    ->sampleContext(fn (): array => [
                                        'custom' => $this->data['variables'] ?? [],
                                    ])
                                    ->live(),
                            ])
                            ->compact(),

                        Section::make('Template Variables')
                            ->visible(function (Get $get): bool {
                                $templateId = $get('template_id');
                                if (blank($templateId)) {
                                    return false;
                                }
                                /** @var WhatsAppTemplate|null $tpl */
                                $tpl = WhatsAppTemplate::query()->find($templateId);

                                return $tpl !== null && WhatsAppVariableResolver::hasCustomVariables($tpl);
                            })
                            ->schema(function (Get $get): array {
                                $templateId = $get('template_id');
                                if (blank($templateId)) {
                                    return [];
                                }
                                /** @var WhatsAppTemplate|null $template */
                                $template = WhatsAppTemplate::query()->find($templateId);
                                if (! $template) {
                                    return [];
                                }
                                $customVars = WhatsAppVariableResolver::getCustomVariables($template);
                                $fields = [];
                                foreach ($customVars as $varKey => $info) {
                                    $label = $info['placeholder'];
                                    $placeholder = $info['example'];
                                    $fields[] = TextInput::make("variables.{$varKey}")
                                        ->label($label)
                                        ->placeholder($placeholder)
                                        ->required()
                                        ->live();
                                }

                                return $fields;
                            })
                            ->compact(),
                    ])->grow(false),
                ]),
            ])
            ->statePath('data');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->getRecipientQuery())
            ->defaultPaginationPageOption(10)
            ->paginated([10, 25, 50])
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->searchable(),
                TextColumn::make('phone')
                    ->searchable(),
                TextColumn::make('membershipPlan.name')
                    ->label('Plan')
                    ->searchable(),
                TextColumn::make('membership_type')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'premium' => 'warning',
                        'vip' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'active' => 'success',
                        'expired' => 'danger',
                        'pending' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')
                    ->label('Joined')
                    ->date()
                    ->sortable(),
            ])
            ->actions([
                TableAction::make('removeRecipient')
                    ->label('Remove')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->action(fn (GymMember $record) => $this->excludeMember($record->id)),
            ])
            ->emptyStateHeading('No members found')
            ->emptyStateDescription('Try adjusting your filters.');
    }

    private function updateTemplatePreview(): void
    {
        $templateId = $this->data['template_id'] ?? null;

        if ($templateId) {
            $template = WhatsAppTemplate::query()->find($templateId);
            /** @var array<string, mixed> $templateArray */
            $templateArray = is_array($arr = $template?->toArray()) ? $arr : [];

            $templateArray['formatted_body'] = $template?->formatted_body ?? $template?->body;

            $this->selectedTemplate = $templateArray;
        } else {
            $this->selectedTemplate = [];
        }
    }

    /**
     * Shared billing line so the summary card and the confirmation modal
     * cannot show different cost or credit figures for the same audience.
     */
    private function getBillingSummary(int $count): string
    {
        $isSelfManaged = WhatsAppAccount::query()
            ->where('gym_id', $this->getGymId())
            ->selfManageBillingMode()
            ->exists();

        if (! $isSelfManaged) {
            return 'Required Credits: ' . number_format($count);
        }

        $templateId = $this->data['template_id'] ?? null;

        /** @var mixed $category */
        $category = filled($templateId)
            ? WhatsAppTemplate::query()->where('id', $templateId)->value('category')
            : null;

        $perMessageCost = WhatsAppBillingService::getCategoryPerMessageCost(
            $category instanceof TemplateCategoryEnum || is_string($category) ? $category : null,
        );
        $expectedCost = $count * $perMessageCost;

        $costFormatted = $expectedCost > 0 && $expectedCost < 0.01
            ? number_format($expectedCost, 3)
            : number_format($expectedCost, 2);

        return 'Expected Cost: $' . $costFormatted;
    }

    public function getSendBlockedGuidance(): string
    {
        $hasTemplate = filled($this->data['template_id'] ?? null);
        $hasRecipients = $this->targetCount > 0;

        if (! $hasTemplate && ! $hasRecipients) {
            return 'Select an approved template and add at least one recipient to enable sending.';
        }

        if (! $hasTemplate) {
            return 'Select an approved template to enable sending.';
        }

        return 'Add at least one recipient by applying audience filters or selecting a member.';
    }

    /**
     * Human-readable summary rendered in the send confirmation modal. Billing
     * comes from getBillingSummary() so it matches the summary card exactly.
     */
    public function getBroadcastSummary(): string
    {
        $templateId = $this->data['template_id'] ?? null;
        $template = filled($templateId)
            ? WhatsAppTemplate::query()->find($templateId)
            : null;

        $templateLabel = $template
            ? (filled($template->display_name) ? $template->display_name : $template->name)
            : 'Not selected';

        if ($template?->category instanceof TemplateCategoryEnum) {
            $templateLabel .= ' (' . $template->category->getLabel() . ')';
        }

        $lines = [
            'Recipients: ' . number_format($this->targetCount),
            'Template: ' . $templateLabel,
            'Schedule: ' . $this->getScheduleSummary(),
            $this->getBillingSummary($this->targetCount),
        ];

        $excludedCount = count($this->excludedMemberIds);

        if ($excludedCount > 0) {
            $lines[] = 'Excluded: ' . number_format($excludedCount) . ' recipient(s)';
        }

        return implode(' · ', $lines);
    }

    private function getScheduleSummary(): string
    {
        if (($this->data['schedule_type'] ?? 'now') !== 'later') {
            return 'Send now';
        }

        $scheduledAt = $this->data['scheduled_at'] ?? null;

        if (blank($scheduledAt)) {
            return 'Scheduled for not set';
        }

        return 'Scheduled for ' . Carbon::parse($scheduledAt)->format('M d, Y g:i A');
    }

    public function sendBroadcast(): void
    {
        if ($this->targetCount === 0) {
            Notification::make()
                ->title('No Recipients Selected')
                ->body('Please apply filters to select at least one member before sending a broadcast.')
                ->danger()
                ->send();

            $this->addError('data.filters.plans', 'Please select at least one member before sending a broadcast.');

            return;
        }

        try {
            /** @var Form $form */
            $form = $this->form;
            $form->validate();
        } catch (ValidationException $e) {
            Notification::make()
                ->title('Validation Error')
                ->body('Please select a WhatsApp template and fill in all required fields.')
                ->danger()
                ->send();

            $this->setErrorBag($e->validator->getMessageBag());

            return;
        }

        try {
            $data = [
                'template_id' => $this->data['template_id'],
                'variables' => $this->data['variables'] ?? [],
                'schedule_type' => $this->data['schedule_type'] ?? 'now',
                'scheduled_at' => $this->data['scheduled_at'] ?? null,
                'filters' => $this->data['filters'] ?? [],
            ];

            $scheduleType = $this->data['schedule_type'] ?? 'now';

            $broadcast = $this->broadcastOrchestrator->createAndDispatch(
                $data,
                $this->getGymId(),
                $this->selectedMemberIds,
            );

            Notification::make()
                ->title($scheduleType === 'now' ? 'Broadcast Started!' : 'Broadcast Scheduled!')
                ->body($scheduleType === 'now'
                    ? 'Sending messages to ' . number_format($broadcast->target_count) . ' members.'
                    : 'Scheduled for ' . ($broadcast->scheduled_at?->format('M d, Y g:i A') ?? ''))
                ->success()
                ->send();

            $this->initializeForm();

        } catch (Exception $e) {
            Notification::make()
                ->title('Broadcast Failed')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function refresh(): void
    {
        $this->updateTemplatePreview();
    }

    protected function getGymId(): int
    {
        /** @var Gym|null $tenant */
        $tenant = Filament::getTenant();

        return $tenant ? $tenant->id : 0;
    }

    protected function getGym(): ?Model
    {
        return Filament::getTenant();
    }
}

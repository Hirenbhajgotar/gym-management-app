<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\WhatsApp;

use App\Enums\BroadcastAudienceModeEnum;
use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\TemplateCategoryEnum;
use App\Filament\Admin\Pages\GymSettings;
use App\Filament\Admin\Resources\BroadcastSeriesResource;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Filament\BasePages\BasePage;
use App\Forms\Components\SummaryStatCard;
use App\Forms\Components\TemplatePicker;
use App\Forms\Components\TemplatePreview;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\MembershipPlan;
use App\Models\Trainer;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\BroadcastMemberQuery;
use App\Services\WhatsApp\BroadcastOrchestrator;
use App\Services\WhatsApp\BroadcastRateLimiter;
use App\Services\WhatsApp\BroadcastSeriesService;
use App\Services\WhatsAppBillingService;
use App\Services\WhatsAppVariableResolver;
use Exception;
use Filament\Actions\Action as PageAction;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Forms\Components\Actions;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Throwable;

/**
 * @property Form $form
 * @property-read Collection<int, WhatsAppTemplate> $templates
 * @property-read ?WhatsAppAccount $whatsappAccount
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

    public int $targetCount = 0;

    /** @var array<int, int> */
    public array $selectedMemberIds = [];

    /** @var array<int, int> */
    public array $excludedMemberIds = [];

    public ?int $lastBroadcastId = null;

    public ?int $lastSeriesId = null;

    protected BroadcastOrchestrator $broadcastOrchestrator;

    protected BroadcastRateLimiter $broadcastRateLimiter;

    protected BroadcastSeriesService $broadcastSeriesService;

    private ?bool $sendBlockedCache = null;

    public function boot(
        BroadcastOrchestrator $broadcastOrchestrator,
        BroadcastRateLimiter $broadcastRateLimiter,
        BroadcastSeriesService $broadcastSeriesService,
    ): void {
        $this->broadcastOrchestrator = $broadcastOrchestrator;
        $this->broadcastRateLimiter = $broadcastRateLimiter;
        $this->broadcastSeriesService = $broadcastSeriesService;
    }

    public function mount(): void
    {
        $this->initializeForm();
    }

    public function getSubheading(): ?string
    {
        return 'Send a WhatsApp message to a filtered audience or a hand-picked set of members.';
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

    #[Computed]
    public function whatsappAccount(): ?WhatsAppAccount
    {
        return WhatsAppAccount::query()
            ->where('gym_id', $this->getGymId())
            ->first();
    }

    /**
     * Active series shown in the composer banner. This is a read-only view of
     * the tenant's standing campaigns: rendering the banner never changes the
     * composer draft or creates a run.
     *
     * @return Collection<int, BroadcastSeries>
     */
    #[Computed]
    public function activeSeries(): Collection
    {
        return BroadcastSeries::query()
            ->where('gym_id', $this->getGymId())
            ->active()
            ->orderBy('next_run_at')
            ->limit(3)
            ->get();
    }

    #[Computed]
    public function lastBroadcast(): ?WhatsAppBroadcast
    {
        if (! $this->lastBroadcastId) {
            return null;
        }

        return WhatsAppBroadcast::query()
            ->where('gym_id', $this->getGymId())
            ->with('template')
            ->find($this->lastBroadcastId);
    }

    /**
     * The series just saved by the composer. Kept separate from
     * lastBroadcast because saving a series creates no broadcast row.
     */
    #[Computed]
    public function lastSeries(): ?BroadcastSeries
    {
        if (! $this->lastSeriesId) {
            return null;
        }

        return BroadcastSeries::query()
            ->where('gym_id', $this->getGymId())
            ->with('template')
            ->find($this->lastSeriesId);
    }

    private function initializeForm(): void
    {
        $this->data = [
            'broadcast_mode' => 'filter',
            'selected_member_ids' => [],
            'template_id' => '',
            'variables' => [],
            'schedule_type' => 'now',
            'scheduled_at' => null,
            'recurring_enabled' => false,
            'recurring_cadence' => BroadcastSeriesCadenceEnum::DAILY->value,
            'recurring_weekday' => 1,
            'recurring_day' => 1,
            'recurring_month' => 1,
            'recurring_clock_times' => [['time' => '09:00']],
            'recurring_end_date' => null,
            'recurring_max_runs' => null,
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
     * Whether the composer is saving a recurring series instead of a one-time
     * scheduled broadcast.
     */
    private function isRecurringSeries(): bool
    {
        return ($this->data['schedule_type'] ?? 'now') === 'later'
            && (bool) ($this->data['recurring_enabled'] ?? false);
    }

    /**
     * Whether a recurring-series field should be visible for the form state.
     *
     * @param  array<int, BroadcastSeriesCadenceEnum>|null  $cadences  Restrict to these cadences; null shows the field for every cadence.
     */
    private function recurringFieldsVisible(callable $get, ?array $cadences = null): bool
    {
        if ($get('schedule_type') !== 'later' || ! (bool) $get('recurring_enabled')) {
            return false;
        }

        if ($cadences === null) {
            return true;
        }

        $cadence = BroadcastSeriesCadenceEnum::tryFrom((string) $get('recurring_cadence'));

        return $cadence !== null && in_array($cadence, $cadences, true);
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
            /** @var array<int, mixed> $selectedMemberIds */
            $selectedMemberIds = (array) ($this->data['selected_member_ids'] ?? []);
            $memberIds = array_values(array_map(
                static fn (mixed $id): int => is_scalar($id) ? (int) $id : 0,
                array_filter($selectedMemberIds, static fn (mixed $id): bool => filled($id)),
            ));

            $query = BroadcastMemberQuery::build($this->getGymId(), [
                'member_ids' => $memberIds === [] ? [0] : $memberIds,
            ]);
        } else {
            /** @var array<string, mixed> $filters */
            $filters = (array) ($this->data['filters'] ?? []);
            $query = BroadcastMemberQuery::build($this->getGymId(), $filters);
        }

        if ($this->excludedMemberIds !== []) {
            $query->whereNotIn('id', $this->excludedMemberIds);
        }

        return $query->with('membershipPlan');
    }

    /**
     * Resolve the currently selected template inside the current gym scope.
     * Mirrors the scope used by templates() so summary, billing and preview
     * lookups can never read a template belonging to another gym.
     */
    private function getSelectedTemplate(): ?WhatsAppTemplate
    {
        $templateId = $this->data['template_id'] ?? null;

        if (blank($templateId)) {
            return null;
        }

        /** @var WhatsAppTemplate|null $template */
        $template = WhatsAppTemplate::query()
            ->where(function ($query) {
                $query->where('gym_id', $this->getGymId());

                if (config('services.twilio.use_sandbox')) {
                    $query->orWhereNull('gym_id');
                }
            })
            ->find($templateId);

        return $template;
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
     * Recompute the selected members into the authoritative recipient IDs and
     * count without validating. The eligibility guards live in
     * BroadcastMemberQuery, so the summary and the eventual dispatch list
     * cannot drift apart.
     */
    private function recomputeSelectedMembers(): void
    {
        $this->recomputeRecipients();

        $this->filtersApplied = $this->targetCount > 0;
        $this->flushCachedTableRecords();
    }

    private function applySelectedMembers(): void
    {
        /** @var array<int, mixed> $selectedMemberIds */
        $selectedMemberIds = (array) ($this->data['selected_member_ids'] ?? []);

        if (blank($selectedMemberIds)) {
            throw ValidationException::withMessages([
                'data.selected_member_ids' => 'Select at least one member before applying.',
            ]);
        }

        $this->recomputeSelectedMembers();

        if ($this->targetCount === 0) {
            $excludedSelection = array_intersect(
                array_map(static fn (mixed $id): int => is_scalar($id) ? (int) $id : 0, $selectedMemberIds),
                $this->excludedMemberIds,
            );

            if ($excludedSelection !== []) {
                throw ValidationException::withMessages([
                    'data.selected_member_ids' => 'Those members are excluded. Restore them or pick different members.',
                ]);
            }

            throw ValidationException::withMessages([
                'data.selected_member_ids' => 'These members are not eligible for WhatsApp broadcasts.',
            ]);
        }
    }

    /**
     * Apply the active audience filters (or the single-member selection) and
     * recompute the recipient count shown by the summary and table.
     */
    public function applyFilters(): void
    {
        $this->resetValidation();

        if ($this->isSingleMemberMode()) {
            $this->applySelectedMembers();

            return;
        }

        $filters = $this->data['filters'] ?? [];
        $activeFilters = array_filter((array) $filters, fn ($value) => filled($value));

        if (blank($activeFilters)) {
            throw ValidationException::withMessages([
                'data.broadcast_mode' => 'Select at least one audience filter, then apply.',
            ]);
        }

        $this->recomputeRecipients();

        if ($this->targetCount === 0) {
            throw ValidationException::withMessages([
                'data.broadcast_mode' => 'No members match these filters. Adjust or clear them.',
            ]);
        }

        $this->filtersApplied = true;
        $this->flushCachedTableRecords();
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
        $this->targetCount = 0;
        $this->selectedMemberIds = [];
        $this->flushCachedTableRecords();
        $this->resetValidation();
    }

    /**
     * Switch between audience-filter and selected-members modes, clearing every
     * derived selection, exclusion, filter value and validation error so the
     * two modes cannot leak state into one another.
     */
    public function switchMode(string $mode): void
    {
        if (! in_array($mode, ['filter', 'member'], true)) {
            return;
        }

        $this->data['broadcast_mode'] = $mode;
        $this->data['selected_member_ids'] = [];
        $this->data['filters'] = [
            'plans' => null,
            'trainers' => null,
            'membership_type' => null,
            'payment_status' => null,
        ];
        $this->selectedMemberIds = [];
        $this->excludedMemberIds = [];
        $this->targetCount = 0;
        $this->filtersApplied = false;
        $this->flushCachedTableRecords();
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
        $this->resetTable();
        $this->resetErrorBag();
    }

    /**
     * Lift an exclusion so the member can become a recipient again, then
     * recompute the audience from the current filters or member selection.
     */
    public function restoreMember(int $memberId): void
    {
        $this->excludedMemberIds = array_values(array_filter(
            $this->excludedMemberIds,
            static fn (int $id): bool => $id !== $memberId,
        ));

        $this->recomputeRecipients();
        $this->resetTable();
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
            ->modalHeading('Recipients')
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
            ->icon(fn (): string => $this->isSendBlocked() ? 'heroicon-o-lock-closed' : 'heroicon-o-paper-airplane')
            ->color(fn (): string => $this->isSendBlocked() ? 'gray' : 'primary')
            ->requiresConfirmation()
            ->disabled(fn (): bool => $this->isSendBlocked())
            ->modalHeading('Confirm Broadcast Dispatch')
            ->modalDescription(fn (): ?string => null)
            ->modalContent(fn () => view('filament.tenant.pages.broadcast-confirmation', $this->getBroadcastConfirmationData()))
            ->modalSubmitActionLabel(fn (): string => ($this->data['schedule_type'] ?? 'now') === 'later' ? 'Schedule Broadcast' : 'Send Broadcast Now')
            ->visible(fn (): bool => ! config('services.twilio.use_sandbox'))
            ->extraAttributes(['class' => 'w-full'])
            ->action(function (): void {
                $this->sendBroadcast();
            });
    }

    /**
     * Whether the send control is blocked for the current composer state.
     *
     * Creating a recurring series creates no broadcast run and reserves no
     * credits, so the send allowance and wallet must not block it. The gate is
     * applied when each due slot generates a run through the orchestrator.
     */
    public function isSendBlocked(): bool
    {
        if ($this->sendBlockedCache !== null) {
            return $this->sendBlockedCache;
        }

        if (blank($this->data['template_id'] ?? null) || $this->targetCount === 0) {
            return $this->sendBlockedCache = true;
        }

        if ($this->isRecurringSeries()) {
            return $this->sendBlockedCache = false;
        }

        if ($this->isOneTimeScheduleWithoutDateTime()) {
            return $this->sendBlockedCache = true;
        }

        if (! $this->broadcastRateLimiter->canSend($this->getGymId(), $this->targetCount)) {
            return $this->sendBlockedCache = true;
        }

        return $this->sendBlockedCache = ! $this->isSelfManagedBilling() && ! $this->hasEnoughCredits();
    }

    /**
     * A one-time Schedule for Later broadcast needs a concrete date and time.
     * A recurring series does not: it is driven by its clock times instead.
     */
    private function isOneTimeScheduleWithoutDateTime(): bool
    {
        return ($this->data['schedule_type'] ?? 'now') === 'later'
            && ! $this->isRecurringSeries()
            && blank($this->data['scheduled_at'] ?? null);
    }

    private function hasEnoughCredits(): bool
    {
        $credit = $this->getMessageCredit();

        return $credit !== null && $credit->canSendMessage($this->targetCount);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Placeholder::make('webhook_subscription_banner')
                    ->hiddenLabel()
                    ->columnSpanFull()
                    ->visible(function (): bool {
                        $account = $this->whatsappAccount;

                        return $account !== null
                            && $account->isWabaProvider()
                            && filled($account->waba_id)
                            && ! $account->isWebhookSubscribed();
                    })
                    ->content(fn (): HtmlString => new HtmlString(
                        Blade::render('<x-whatsapp.webhook-banner :account="$account" />', [
                            'account' => $this->whatsappAccount,
                        ]),
                    )),

                Placeholder::make('active_series_banner')
                    ->hiddenLabel()
                    ->columnSpanFull()
                    ->visible(fn (): bool => $this->activeSeries()->isNotEmpty())
                    ->content(function (): HtmlString {
                        /** @var Gym|null $tenant */
                        $tenant = Filament::getTenant();

                        return new HtmlString(view('filament.tenant.pages.broadcast-series-banner', [
                            'series' => $this->activeSeries(),
                            'seriesUrl' => BroadcastSeriesResource::getUrl('index', [], true, 'admin', $tenant),
                        ])->render());
                    }),

                Grid::make(['default' => 1, 'lg' => 3])
                    ->extraAttributes(['class' => 'wa-broadcast-layout'])
                    ->schema([
                        Group::make([
                            Section::make('Audience Filtering')
                                ->icon('heroicon-o-funnel')
                                ->description('Pick a mode, then narrow the audience or choose members directly.')
                                ->schema([
                                    Radio::make('broadcast_mode')
                                        ->label('Audience Mode')
                                        ->options([
                                            'filter' => 'Audience filter',
                                            'member' => 'Selected members',
                                        ])
                                        ->default('filter')
                                        ->live()
                                        ->afterStateUpdated(fn (?string $state) => $this->switchMode((string) $state)),

                                    Select::make('selected_member_ids')
                                        ->label('Select Members')
                                        ->multiple()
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
                                        ->afterStateUpdated(fn () => $this->recomputeSelectedMembers()),

                                    Group::make()
                                        ->visible(fn (Get $get): bool => $get('broadcast_mode') === 'filter')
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
                                                            ->color('gray')
                                                            ->action(fn () => $this->updatedFilters()),
                                                    ]),
                                                ]),
                                        ]),
                                ]),

                            Section::make('Template Selection')
                                ->icon('heroicon-o-squares-2x2')
                                ->description('Approved templates only. Variables resolve in the preview before sending.')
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
                                                ->content(fn (): HtmlString => new HtmlString(
                                                    view('filament.tenant.pages.broadcast-no-templates')->render(),
                                                )),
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

                            Section::make('Schedule')
                                ->icon('heroicon-o-clock')
                                ->schema([
                                    Radio::make('schedule_type')
                                        ->label('Send timing')
                                        ->required()
                                        ->options([
                                            'now' => 'Send Now',
                                            'later' => 'Schedule for Later',
                                        ])
                                        ->default('now')
                                        ->inline()
                                        ->inlineLabel(false)
                                        ->live(),

                                    Toggle::make('recurring_enabled')
                                        ->label('Repeat as a series')
                                        ->helperText('Creates a broadcast series. No allowance or credits are used until the first run is generated.')
                                        ->visible(fn (callable $get): bool => $get('schedule_type') === 'later')
                                        ->live(),

                                    Grid::make(['default' => 1, 'sm' => 2])
                                        ->visible(fn (callable $get): bool => $this->recurringFieldsVisible($get))
                                        ->schema([
                                            Select::make('recurring_cadence')
                                                ->label('Cadence')
                                                ->options(BroadcastSeries::cadenceOptions())
                                                ->default(BroadcastSeriesCadenceEnum::DAILY->value)
                                                ->native(false)
                                                ->live()
                                                ->required(fn (callable $get): bool => $this->recurringFieldsVisible($get)),

                                            Select::make('recurring_weekday')
                                                ->label('Weekday')
                                                ->options(BroadcastSeries::weekdayOptions())
                                                ->default(1)
                                                ->native(false)
                                                ->live()
                                                ->visible(fn (callable $get): bool => $this->recurringFieldsVisible($get, [BroadcastSeriesCadenceEnum::WEEKLY]))
                                                ->required(fn (callable $get): bool => $this->recurringFieldsVisible($get, [BroadcastSeriesCadenceEnum::WEEKLY])),

                                            Select::make('recurring_month')
                                                ->label('Month')
                                                ->options($this->monthOptions())
                                                ->default(1)
                                                ->native(false)
                                                ->live()
                                                ->visible(fn (callable $get): bool => $this->recurringFieldsVisible($get, [BroadcastSeriesCadenceEnum::YEARLY]))
                                                ->required(fn (callable $get): bool => $this->recurringFieldsVisible($get, [BroadcastSeriesCadenceEnum::YEARLY])),

                                            Select::make('recurring_day')
                                                ->label('Day of month')
                                                ->options(fn (callable $get): array => $this->dayOfMonthOptions(
                                                    (int) ($get('recurring_month') ?? 1),
                                                ))
                                                ->default(1)
                                                ->native(false)
                                                ->live()
                                                ->visible(fn (callable $get): bool => $this->recurringFieldsVisible($get, [BroadcastSeriesCadenceEnum::MONTHLY, BroadcastSeriesCadenceEnum::YEARLY]))
                                                ->required(fn (callable $get): bool => $this->recurringFieldsVisible($get, [BroadcastSeriesCadenceEnum::MONTHLY, BroadcastSeriesCadenceEnum::YEARLY])),
                                        ]),

                                    Repeater::make('recurring_clock_times')
                                        ->label('Send times')
                                        ->live()
                                        ->schema([
                                            TimePicker::make('time')
                                                ->label('Time')
                                                ->seconds(false)
                                                ->default('09:00')
                                                ->required()
                                                ->live(),
                                        ])
                                        ->minItems(1)
                                        ->defaultItems(1)
                                        ->deletable(fn (Repeater $component): bool => count($component->getState() ?? []) > 1)
                                        ->addActionLabel('Add another time')
                                        ->helperText('Uses the app timezone. A run may start up to five minutes after the chosen time.')
                                        ->visible(fn (callable $get): bool => $this->recurringFieldsVisible($get))
                                        ->required(fn (callable $get): bool => $this->recurringFieldsVisible($get))
                                        ->columnSpanFull(),

                                    Placeholder::make('recurring_schedule_summary')
                                        ->hiddenLabel()
                                        ->visible(fn (callable $get): bool => $this->recurringFieldsVisible($get))
                                        ->content(fn (): HtmlString => new HtmlString(
                                            view('filament.tenant.pages.broadcast-series-schedule', [
                                                'summary' => $this->getRecurringScheduleSummary(),
                                            ])->render(),
                                        )),

                                    Grid::make(['default' => 1, 'sm' => 2])
                                        ->visible(fn (callable $get): bool => $this->recurringFieldsVisible($get))
                                        ->schema([
                                            DatePicker::make('recurring_end_date')
                                                ->label('End date')
                                                ->native(false)
                                                ->live()
                                                ->minDate(today())
                                                ->helperText('Optional. The series completes after the last run on this date.')
                                                ->visible(fn (callable $get): bool => $this->recurringFieldsVisible($get)),

                                            TextInput::make('recurring_max_runs')
                                                ->label('Maximum runs')
                                                ->live()
                                                ->numeric()
                                                ->integer()
                                                ->minValue(1)
                                                ->helperText('Optional. Leave both bounds empty to keep running until the 500-run safety cap.')
                                                ->visible(fn (callable $get): bool => $this->recurringFieldsVisible($get)),
                                        ]),

                                    DateTimePicker::make('scheduled_at')
                                        ->label('Schedule Date & Time')
                                        ->visible(fn (callable $get): bool => $get('schedule_type') === 'later' && ! (bool) $get('recurring_enabled'))
                                        ->live()
                                        ->minDate(now())
                                        ->required(fn (callable $get): bool => $get('schedule_type') === 'later' && ! (bool) $get('recurring_enabled')),
                                ]),
                        ])->columnSpan(['default' => 1, 'lg' => 2]),

                        Group::make([
                            Grid::make(1)
                                ->schema([
                                    SummaryStatCard::make('')
                                        ->icon('heroicon-o-user-group')
                                        ->color('success')
                                        ->stats(fn (): array => $this->getSummaryStats(count($this->selectedMemberIds))),

                                    Placeholder::make('view_recipients')
                                        ->hiddenLabel()
                                        ->content(fn (): HtmlString => new HtmlString(
                                            view('filament.tenant.pages.broadcast-view-recipients')->render(),
                                        )),
                                ]),

                            Section::make('Broadcast Quota')
                                ->schema([
                                    Placeholder::make('quota_info')
                                        ->label('')
                                        ->content(function (): HtmlString {
                                            $gymId = $this->getGymId();

                                            $rateLimiter = resolve(BroadcastRateLimiter::class);

                                            $quota = $rateLimiter->getQuota($gymId);

                                            $remaining = $quota['remaining'];
                                            $cooldownMinutes = $rateLimiter->getCooldownMinutes($gymId);
                                            $minutesLeft = $rateLimiter->getCooldown($gymId);

                                            /** @var Gym|null $tenant */
                                            $tenant = Filament::getTenant();

                                            return new HtmlString(
                                                view('filament.tenant.pages.broadcast-quota', [
                                                    'remaining' => is_int($remaining) ? $remaining : 0,
                                                    'limit' => (int) ($quota['limit'] ?? 0),
                                                    'cooldownMinutes' => $cooldownMinutes,
                                                    'minutesLeft' => $minutesLeft,
                                                    'manageLimitsUrl' => GymSettings::getUrl(
                                                        ['tab' => GymSettings::BROADCAST_LIMITS_TAB_ID],
                                                        true,
                                                        'admin',
                                                        $tenant,
                                                    ),
                                                ])->render(),
                                            );
                                        }),
                                ])
                                ->compact(),

                            Section::make('Template Preview')
                                ->schema([
                                    TemplatePreview::make('template_preview')
                                        ->template(fn () => $this->getSelectedTemplate())
                                        ->sampleContext(fn (): array => [
                                            'custom' => $this->data['variables'] ?? [],
                                        ])
                                        ->live(),
                                ])
                                ->compact(),

                            Section::make('Template Variables')
                                ->visible(function (): bool {
                                    $template = $this->getSelectedTemplate();

                                    return $template !== null && WhatsAppVariableResolver::hasCustomVariables($template);
                                })
                                ->schema(function (): array {
                                    $template = $this->getSelectedTemplate();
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

                            Placeholder::make('send_action')
                                ->hiddenLabel()
                                ->content(fn (): HtmlString => new HtmlString(
                                    view('filament.tenant.pages.broadcast-send-action')->render(),
                                )),
                        ])
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->extraAttributes(['class' => 'wa-broadcast-rail']),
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
                    ->sortable()
                    ->description(fn (GymMember $record): string => (string) $record->email),
                TextColumn::make('email')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')
                    ->searchable(),
                TextColumn::make('membershipPlan.name')
                    ->label('Plan')
                    ->searchable(),
                TextColumn::make('membership_type')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->color(fn (string $state) => match ($state) {
                        'premium' => 'warning',
                        'vip' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('status')
                    ->badge()
                    ->description(fn (GymMember $record): string => ucfirst((string) $record->membership_type))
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
            ->emptyStateHeading('No recipients yet')
            ->emptyStateDescription('Apply filters or select members to see recipients.');
    }

    /**
     * Select a template from the picker and refresh the preview in one round
     * trip. Keeping this as a page action lets each card scope its own
     * wire:loading indicator, so a click always shows visible feedback.
     */
    public function selectTemplate(int|string $templateId): void
    {
        $templateId = (string) $templateId;

        if (! $this->templates->contains(fn ($template): bool => (string) $template->id === $templateId)) {
            return;
        }

        $this->data['template_id'] = $templateId;
        $this->updateTemplatePreview();
        $this->resetValidation();
    }

    private function updateTemplatePreview(): void
    {
        $template = $this->getSelectedTemplate();

        if ($template !== null) {
            /** @var array<string, mixed> $templateArray */
            $templateArray = is_array($arr = $template->toArray()) ? $arr : [];

            $templateArray['formatted_body'] = $template->formatted_body ?? $template->body;

            $this->selectedTemplate = $templateArray;
        } else {
            $this->selectedTemplate = [];
        }
    }

    /**
     * Build the summary card stats. Self-managed accounts pay Meta directly, so
     * they see an INR estimate of Meta's per-message cost; app-billed accounts
     * see the credits required and their prepaid wallet balance.
     *
     * @return array<int, array{label: string, value: string}>
     */
    private function getSummaryStats(int $count): array
    {
        $stats = [
            ['label' => 'Total Recipients', 'value' => number_format($count)],
        ];

        $hasTemplate = filled($this->data['template_id'] ?? null);

        if (! $hasTemplate || $count === 0) {
            $isSelfManaged = $this->isSelfManagedBilling();

            $stats[] = [
                'label' => $isSelfManaged ? 'Expected Cost' : 'Required Credits',
                'value' => '—',
            ];

            if (! $isSelfManaged) {
                $credit = $this->getMessageCredit();
                $remaining = (int) ($credit?->remaining_credits ?? 0);
                $balance = (float) ($credit?->getBalance() ?? 0.0);

                $stats[] = [
                    'label' => 'Wallet (' . number_format($remaining) . ' credits)',
                    'value' => $this->formatInr($balance),
                ];
            }

            return $stats;
        }

        if ($this->isSelfManagedBilling()) {
            $stats[] = [
                'label' => 'Expected Cost',
                'value' => $this->formatInr($this->getSelfManagedCost($count), approx: true),
            ];
            $stats[] = [
                'label' => 'Rate (' . $this->getSelectedCategoryLabel() . ')',
                'value' => $this->formatInr($this->getPerMessageCostInr()) . '/msg',
            ];

            return $stats;
        }

        $credit = $this->getMessageCredit();
        $remaining = (int) ($credit?->remaining_credits ?? 0);
        $balance = (float) ($credit?->getBalance() ?? 0.0);

        $stats[] = [
            'label' => 'Required Credits',
            'value' => number_format($count),
        ];
        $stats[] = [
            'label' => 'Wallet (' . number_format($remaining) . ' credits)',
            'value' => $this->formatInr($balance),
        ];

        return $stats;
    }

    private function isSelfManagedBilling(): bool
    {
        return WhatsAppAccount::query()
            ->where('gym_id', $this->getGymId())
            ->selfManageBillingMode()
            ->exists();
    }

    private function getMessageCredit(): ?WhatsAppMessageCredit
    {
        return WhatsAppMessageCredit::query()
            ->where('gym_id', $this->getGymId())
            ->first();
    }

    private function getSelfManagedCost(int $count): float
    {
        return $count * $this->getPerMessageCostInr();
    }

    private function getPerMessageCostInr(): float
    {
        /** @var mixed $category */
        $category = $this->getSelectedTemplate()?->category;

        $perMessageCostUsd = WhatsAppBillingService::getCategoryPerMessageCost(
            $category instanceof TemplateCategoryEnum || is_string($category) ? $category : null,
        );

        return $perMessageCostUsd * $this->getUsdToInrRate();
    }

    private function getSelectedCategoryLabel(): string
    {
        $category = $this->getSelectedTemplate()?->category;

        return $category instanceof TemplateCategoryEnum ? $category->getLabel() : 'Utility';
    }

    private function getCreditPriceInr(): float
    {
        return (float) ($this->getMessageCredit()?->selling_price_per_msg ?? 0.0);
    }

    private function getUsdToInrRate(): float
    {
        $rate = (float) config('services.twilio.exchange_rate', 90.0);

        return $rate > 0 ? $rate : 90.0;
    }

    private function formatInr(float $amount, bool $approx = false): string
    {
        return ($approx ? '≈ ' : '') . '₹' . number_format($amount, 2);
    }

    /**
     * Shared billing line so the summary card and the confirmation modal
     * cannot show different cost or credit figures for the same audience.
     */
    private function getBillingSummary(int $count): string
    {
        $hasTemplate = filled($this->data['template_id'] ?? null);

        if (! $hasTemplate || $count === 0) {
            return 'Select a template and audience to see the cost.';
        }

        if ($this->isSelfManagedBilling()) {
            return 'This send costs ' . $this->formatInr($this->getSelfManagedCost($count), approx: true)
                . ' (' . number_format($count) . ' × ' . $this->formatInr($this->getPerMessageCostInr())
                . ' ' . strtolower($this->getSelectedCategoryLabel()) . ', paid to Meta).';
        }

        $credit = $this->getMessageCredit();
        $available = (int) ($credit?->remaining_credits ?? 0);
        $price = $this->getCreditPriceInr();
        $usedCost = $count * $price;
        $left = max(0, $available - $count);
        $leftCost = $left * $price;

        $sentence = 'This send uses ' . number_format($count) . ' of your ' . number_format($available) . ' credits';

        if ($price > 0) {
            $sentence .= ' (' . $this->formatInr($usedCost) . '). ' . number_format($left) . ' credits (' . $this->formatInr($leftCost) . ') left.';
        } else {
            $sentence .= '. ' . number_format($left) . ' credits left.';
        }

        return $sentence;
    }

    /**
     * Explain what the user still needs to provide before Send is enabled.
     */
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

        if (! $hasRecipients) {
            return 'Add at least one recipient by applying audience filters or selecting members.';
        }

        if ($this->isRecurringSeries()) {
            return 'Ready to create a series. No allowance is used until the first run is generated.';
        }

        if ($this->isOneTimeScheduleWithoutDateTime()) {
            return 'Choose a schedule date and time to enable scheduling.';
        }

        $gymId = $this->getGymId();
        $quota = $this->broadcastRateLimiter->getQuota($gymId);
        $remaining = (int) ($quota['remaining'] ?? 0);
        $basis = (string) ($quota['basis'] ?? 'broadcasts');

        if ($basis === 'recipients' && $remaining < $this->targetCount) {
            return 'Meta\'s 24-hour recipient budget has ' . number_format($remaining)
                . ' recipient(s) left; this send needs ' . number_format($this->targetCount)
                . '. Adjust the audience or wait for the window to reset.';
        }

        if ($remaining <= 0) {
            $used = (int) ($quota['used'] ?? 0);
            $limit = (int) ($quota['limit'] ?? 0);

            return 'Daily broadcast limit reached (' . number_format($used) . ' of ' . number_format($limit) . ' used). You can send again tomorrow.';
        }

        $cooldown = $this->broadcastRateLimiter->getCooldown($gymId);

        if ($cooldown !== null) {
            $gapMinutes = $this->broadcastRateLimiter->getCooldownMinutes($gymId);

            return 'Please wait ' . number_format($cooldown) . ' more minute(s) before sending another broadcast (minimum ' . number_format($gapMinutes) . ' minutes between sends).';
        }

        if (! $this->isSelfManagedBilling() && ! $this->hasEnoughCredits()) {
            $credit = $this->getMessageCredit();
            $available = (int) ($credit?->remaining_credits ?? 0);

            return 'Insufficient credits: this send needs ' . number_format($this->targetCount) . ' and your wallet has ' . number_format($available) . '.';
        }

        return 'Add at least one recipient by applying audience filters or selecting members.';
    }

    /**
     * Data for the send confirmation modal. Built from the same recipient,
     * billing and schedule state as the summary rail so the two cannot drift.
     *
     * @return array{recipients: string, excluded: string, template: string, schedule: string, billing: string, is_now: bool, is_recurring: bool}
     */
    public function getBroadcastConfirmationData(): array
    {
        $template = $this->getSelectedTemplate();

        $templateLabel = $template
            ? (filled($template->display_name) ? $template->display_name : $template->name)
            : 'Not selected';

        if ($template?->category instanceof TemplateCategoryEnum) {
            $templateLabel .= ' (' . $template->category->getLabel() . ')';
        }

        return [
            'recipients' => number_format($this->targetCount),
            'excluded' => number_format(count($this->excludedMemberIds)),
            'template' => $templateLabel,
            'schedule' => $this->getScheduleSummary(),
            'billing' => $this->getBillingSummary($this->targetCount),
            'is_now' => ($this->data['schedule_type'] ?? 'now') !== 'later',
            'is_recurring' => $this->isRecurringSeries(),
        ];
    }

    private function getScheduleSummary(): string
    {
        if (($this->data['schedule_type'] ?? 'now') !== 'later') {
            return 'Send now';
        }

        if ($this->isRecurringSeries()) {
            return $this->getRecurringScheduleSummary();
        }

        $scheduledAt = $this->data['scheduled_at'] ?? null;

        if (blank($scheduledAt)) {
            return 'Not scheduled yet';
        }

        return Carbon::parse($scheduledAt)->format('M d, Y g:i A');
    }

    /**
     * Human-readable recurrence for the summary rail, confirmation modal and
     * post-save notification. The cadence anchor and both optional bounds are
     * included so the operator can verify what was stored.
     */
    public function getRecurringScheduleSummary(): string
    {
        $cadence = BroadcastSeriesCadenceEnum::tryFrom((string) ($this->data['recurring_cadence'] ?? '')) ?? BroadcastSeriesCadenceEnum::DAILY;
        $times = $this->formatClockTimes($this->collectRecurringClockTimes());

        $summary = match ($cadence) {
            BroadcastSeriesCadenceEnum::WEEKLY => 'Every '
                . (BroadcastSeries::weekdayOptions()[(int) ($this->data['recurring_weekday'] ?? 1)] ?? 'Monday')
                . ' at ' . $times,
            BroadcastSeriesCadenceEnum::MONTHLY => 'Monthly on the '
                . $this->ordinal((int) ($this->data['recurring_day'] ?? 1))
                . ' at ' . $times,
            BroadcastSeriesCadenceEnum::YEARLY => 'Yearly on '
                . $this->monthOptions()[(int) ($this->data['recurring_month'] ?? 1)]
                . ' ' . (int) ($this->data['recurring_day'] ?? 1)
                . ' at ' . $times,
            BroadcastSeriesCadenceEnum::DAILY => 'Daily at ' . $times,
        };

        $bounds = [];

        $endDate = $this->data['recurring_end_date'] ?? null;

        if (filled($endDate)) {
            $bounds[] = 'until ' . Carbon::parse($endDate)->format('M d, Y');
        }

        $maxRuns = $this->data['recurring_max_runs'] ?? null;

        if (filled($maxRuns) && is_numeric($maxRuns)) {
            $runs = (int) $maxRuns;
            $bounds[] = 'up to ' . $runs . ' ' . ($runs === 1 ? 'run' : 'runs');
        }

        if ($bounds !== []) {
            $summary .= ' (' . implode(', ', $bounds);

            if (count($bounds) === 2) {
                $summary .= '; whichever comes first';
            }

            $summary .= ')';
        }

        return $summary;
    }

    /**
     * @return array<int, string>
     */
    private function collectRecurringClockTimes(): array
    {
        $raw = $this->data['recurring_clock_times'] ?? [];
        $values = is_array($raw) ? Arr::flatten($raw) : [$raw];

        $times = [];

        foreach ($values as $value) {
            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            try {
                $times[] = Carbon::parse($value)->format('H:i');
            } catch (Throwable) {
                continue;
            }
        }

        $times = array_values(array_unique($times));

        if ($times === []) {
            return ['09:00'];
        }

        sort($times);

        return $times;
    }

    /**
     * @param  array<int, string>  $times
     */
    private function formatClockTimes(array $times): string
    {
        return implode(' and ', array_map(
            static fn (string $time): string => Carbon::parse($time)->format('g:i A'),
            $times,
        ));
    }

    private function ordinal(int $day): string
    {
        $suffix = match (true) {
            $day % 100 >= 11 && $day % 100 <= 13 => 'th',
            $day % 10 === 1 => 'st',
            $day % 10 === 2 => 'nd',
            $day % 10 === 3 => 'rd',
            default => 'th',
        };

        return $day . $suffix;
    }

    /**
     * @return array<int, string>
     */
    private function monthOptions(): array
    {
        return [
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
        ];
    }

    /**
     * February offers 29 so a leap-day yearly anchor stays selectable; the
     * service clamps it to February 28 in non-leap years.
     *
     * @return array<int, int>
     */
    private function dayOfMonthOptions(int $month = 1): array
    {
        $month = max(1, min(12, $month));
        $days = in_array($month, [4, 6, 9, 11], true) ? 30 : ($month === 2 ? 29 : 31);

        return array_combine(range(1, $days), range(1, $days));
    }

    public function sendBroadcast(): void
    {
        if ($this->targetCount === 0) {
            Notification::make()
                ->title('No Recipients Selected')
                ->body('Apply audience filters or select members before sending a broadcast.')
                ->danger()
                ->send();

            $this->addError('data.broadcast_mode', 'Add at least one recipient by applying audience filters or selecting members.');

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
            if ($this->isRecurringSeries()) {
                $series = $this->broadcastSeriesService->createSeries([
                    'template_id' => $this->data['template_id'],
                    'variables' => $this->data['variables'] ?? [],
                    'audience_mode' => $this->isSingleMemberMode()
                        ? BroadcastAudienceModeEnum::MEMBER
                        : BroadcastAudienceModeEnum::FILTER,
                    'filters' => $this->isSingleMemberMode() ? [] : (array) ($this->data['filters'] ?? []),
                    'cadence' => BroadcastSeriesCadenceEnum::tryFrom((string) ($this->data['recurring_cadence'] ?? '')) ?? BroadcastSeriesCadenceEnum::DAILY,
                    'anchor_weekday' => $this->data['recurring_weekday'] ?? null,
                    'anchor_day' => $this->data['recurring_day'] ?? null,
                    'anchor_month' => $this->data['recurring_month'] ?? null,
                    'clock_times' => (array) ($this->data['recurring_clock_times'] ?? []),
                    'end_date' => $this->data['recurring_end_date'] ?? null,
                    'max_runs' => $this->data['recurring_max_runs'] ?? null,
                ], $this->getGymId(), $this->selectedMemberIds);

                $body = $this->getRecurringScheduleSummary() . '. ';

                $body .= $series->next_run_at !== null
                    ? 'First run ' . $series->next_run_at->format('M d, Y g:i A') . '.'
                    : 'No run falls within the chosen bounds, so the series is completed.';

                Notification::make()
                    ->title('Broadcast Series Created!')
                    ->body($body)
                    ->success()
                    ->send();

                $this->lastSeriesId = $series->id;
                $this->flushCachedTableRecords();

                return;
            }

            $filters = $this->isSingleMemberMode()
                ? ['member_ids' => array_values(array_map(
                    static fn (mixed $id): int => is_scalar($id) ? (int) $id : 0,
                    (array) ($this->data['selected_member_ids'] ?? []),
                ))]
                : (array) ($this->data['filters'] ?? []);

            $data = [
                'template_id' => $this->data['template_id'],
                'variables' => $this->data['variables'] ?? [],
                'schedule_type' => $this->data['schedule_type'] ?? 'now',
                'scheduled_at' => $this->data['scheduled_at'] ?? null,
                'filters' => $filters,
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

            $this->lastBroadcastId = $broadcast->id;
            $this->flushCachedTableRecords();

        } catch (Exception $e) {
            Notification::make()
                ->title('Broadcast Failed')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * Leave the post-send summary and return to a clean composer. Filters,
     * template, variables, exclusions and recipient state are all reset so a
     * second broadcast cannot inherit the previous audience by accident.
     */
    public function sendAnother(): void
    {
        $this->lastBroadcastId = null;
        $this->lastSeriesId = null;
        $this->initializeForm();
        $this->resetErrorBag();
        $this->flushCachedTableRecords();
    }

    protected function getGymId(): int
    {
        /** @var Gym|null $tenant */
        $tenant = Filament::getTenant();

        return $tenant ? $tenant->id : 0;
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Enums\DefaultRole;
use App\Enums\NotificationType;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Filament\BasePages\BasePage;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\Payment;
use App\Models\WhatsAppAccount;
use App\Services\InvoiceService;
use App\Services\NotificationChannelResolver;
use App\Services\ReportCacheService;
use App\Services\StaffAttendanceService;
use App\Services\WhatsApp\BroadcastLimitResolver;
use App\Traits\HasTenantAccess;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\Tabs\Tab;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * @property Form $form
 */
class GymSettings extends BasePage implements HasActions, HasForms
{
    use HasTenantAccess, InteractsWithActions, InteractsWithForms;

    protected static string $view = 'filament.admin.pages.gym-settings';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $slug = 'settings';

    protected ?string $heading = 'Settings';

    public ?array $data = [];

    /**
     * Server-side tab selection for deep links. Filament's persistTab() writes
     * to browser storage only, so a URL must be honoured here too.
     */
    public string $activeSettingsTab = 'notifications';

    private const SETTINGS_TAB_IDS = ['notifications', 'membership', 'attendance', 'broadcast_limits'];

    private const BROADCAST_LIMIT_KEYS = ['broadcast_daily_limit', 'broadcast_cooldown_minutes'];

    public const BROADCAST_LIMITS_TAB_ID = 'broadcast_limits';

    public function defaultRolePermissions(): array
    {
        return [];
    }

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->hasAnyRole([
            DefaultRole::SUPER_ADMIN->value,
            DefaultRole::ADMIN->value,
            DefaultRole::GYM_OWNER->value,
        ]) ?? false;
    }

    /**
     * Load stored gym settings into the form.
     *
     * `fill()` replaces the whole state, so a field default alone does not
     * survive when the gym has no row for the key yet. The present-day minimum
     * hours default is seeded into the payload explicitly for that reason.
     */
    public function mount(): void
    {
        $requestedTab = request()->query('tab');

        if (is_string($requestedTab) && in_array($requestedTab, self::SETTINGS_TAB_IDS, true)) {
            $this->activeSettingsTab = $requestedTab;
        }

        $gym = $this->getGym();
        if (! $gym) {
            return;
        }

        $settings = GymSetting::query()->where('gym_id', $gym->id)
            ->get()
            ->mapWithKeys(fn (GymSetting $setting): array => [
                (string) $setting->key => $setting->getRawOriginal('value'),
            ])
            ->all();

        $settings[NotificationChannelResolver::EMAIL_NOTIFICATIONS_KEY] = $this->toFormBoolean(
            $settings[NotificationChannelResolver::EMAIL_NOTIFICATIONS_KEY] ?? null,
            default: true,
        );

        $settings[NotificationChannelResolver::TEMPLATE_STATUS_NOTIFICATIONS_KEY] = $this->toFormBoolean(
            $settings[NotificationChannelResolver::TEMPLATE_STATUS_NOTIFICATIONS_KEY] ?? null,
            default: true,
        );

        $settings[NotificationChannelResolver::LOW_BALANCE_ALERTS_KEY] = $this->toFormBoolean(
            $settings[NotificationChannelResolver::LOW_BALANCE_ALERTS_KEY] ?? null,
            default: true,
        );

        $account = $gym->whatsAppAccount;

        if ($account?->broadcast_daily_limit !== null) {
            $settings['broadcast_daily_limit'] = $account->broadcast_daily_limit;
        }

        if ($account?->broadcast_cooldown_minutes !== null) {
            $settings['broadcast_cooldown_minutes'] = $account->broadcast_cooldown_minutes;
        }

        $settings[StaffAttendanceService::PRESENT_DAY_MIN_HOURS_KEY] ??= StaffAttendanceService::DEFAULT_PRESENT_DAY_MIN_HOURS;

        $this->form->fill(
            collect($settings)
                ->map(function ($value) {
                    if ($value === 'true') {
                        return true;
                    }

                    if ($value === 'false') {
                        return false;
                    }

                    return $value;
                })
                ->all(),
        );
    }

    private function toFormBoolean(mixed $value, bool $default = false): bool
    {
        if (blank($value)) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Tabs::make('Settings')
                ->tabs([
                    $this->getNotificationTab(),
                    $this->getMembershipTab(),
                    $this->getAttendanceTab(),
                    $this->getBroadcastLimitsTab(),
                ])
                ->columnSpanFull()
                ->activeTab(fn (): int => (int) array_search($this->activeSettingsTab, self::SETTINGS_TAB_IDS, true) + 1)
                ->persistTab(fn (): bool => ! $this->hasSettingsDeepLink())
                ->id('tenant-settings-tabs'),
        ]);
    }

    private function hasSettingsDeepLink(): bool
    {
        $requestedTab = request()->query('tab');

        return is_string($requestedTab) && in_array($requestedTab, self::SETTINGS_TAB_IDS, true);
    }

    private function getBroadcastLimitsTab(): Tab
    {
        $gym = $this->getGym();
        $gymId = $gym?->id ?? 0;
        $resolver = resolve(BroadcastLimitResolver::class);
        $account = $gym?->whatsAppAccount;
        $allowance = $resolver->dailyAllowance($gymId);
        $cooldown = $resolver->cooldownMinutes($gymId);

        $isSynced = $account?->broadcast_limit_source === BroadcastLimitResolver::SOURCE_META;
        $sourceLabel = $isSynced ? 'Synced from Meta' : 'Manual or provider default';
        $unlimitedAllowance = (int) config('services.whatsapp.messaging_limit.unlimited_allowance', 1000000);
        $allowanceSummary = $isSynced && $allowance === $unlimitedAllowance
            ? 'Unlimited'
            : $allowance . ' broadcasts per day';

        return Tab::make(self::BROADCAST_LIMITS_TAB_ID)
            ->label('Broadcast Limits')
            ->icon('heroicon-o-paper-airplane')
            ->schema([
                Section::make('Broadcast Allowance')
                    ->description('These limits gate Send Now, Schedule for Later and every broadcast run.')
                    ->schema([
                        Placeholder::make('broadcast_limit_status')
                            ->label('Current allowance')
                            ->content("{$allowanceSummary}. Source: {$sourceLabel}. Cooldown policy: {$cooldown} minutes."),

                        TextInput::make('broadcast_daily_limit')
                            ->label('Broadcasts per day')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(100000)
                            ->placeholder((string) $allowance)
                            ->helperText('Leave blank to use the current default of ' . $allowance . ' broadcasts per day.'),

                        TextInput::make('broadcast_cooldown_minutes')
                            ->label('Cooldown between broadcasts (minutes)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(10080)
                            ->placeholder((string) $cooldown)
                            ->helperText('Leave blank to use the current cooldown of ' . $cooldown . ' minutes. No provider exposes a cooldown, so this is a local policy.'),
                    ])
                    ->columns(2),
            ]);
    }

    private function getNotificationTab(): Tab
    {
        return Tab::make('notifications')
            ->label('Notifications')
            ->icon('heroicon-o-bell')
            ->schema([
                Tabs::make('Notification Preferences')->tabs([
                    $this->getWhatsAppNotificationTab(),
                ]),
            ]);
    }

    private function getWhatsAppNotificationTab(): Tab
    {
        $gym = $this->getGym();
        $account = $gym?->whatsAppAccount;
        $whatsappConfigured = $account?->isActive() === true && $account?->isVerified() === true;

        return Tab::make('whatsapp')
            ->label('WhatsApp Settings')
            ->icon('heroicon-o-device-phone-mobile')
            ->schema([
                Section::make('WhatsApp Configuration Status')
                    ->schema([
                        ViewField::make('whatsapp_status')
                            ->view('filament.forms.components.whatsapp-status-indicator')
                            ->viewData([
                                'configured' => $whatsappConfigured,
                                'gym' => $gym,
                            ]),
                    ])
                    ->columns(1),

                Section::make('Notification Master Switches')
                    ->description('Channel-level switches. Turning one off stops only that channel; per-type switches below still control each notification type across every channel.')
                    ->schema([
                        Toggle::make('email_notifications')
                            ->label('Email Notifications')
                            ->default(true)
                            ->helperText('Enable/disable email notifications for all notification types'),

                        Toggle::make('whatsapp_notifications')
                            ->label('WhatsApp Notifications')
                            ->default(true)
                            ->disabled(! $whatsappConfigured)
                            ->helperText(
                                $whatsappConfigured
                                ? 'Enable/disable WhatsApp notifications for all notification types'
                                : 'Configure your WhatsApp account first to enable WhatsApp notifications',
                            ),
                    ])
                    ->columns(2),

                Section::make('Specific Notification Types')
                    ->description('Each switch controls its notification type across every channel. Turning a type off stops both email and WhatsApp for it.')
                    ->schema([
                        $this->notificationTypeToggle(NotificationType::MEMBERSHIP_EXPIRY, $gym),

                        $this->notificationTypeToggle(NotificationType::BIRTHDAY, $gym),

                        $this->notificationTypeToggle(NotificationType::ATTENDANCE_REMINDER, $gym),

                        $this->notificationTypeToggle(NotificationType::CLASS_REMINDER, $gym),

                        $this->notificationTypeToggle(NotificationType::PAYMENT_REMINDER, $gym),

                        $this->notificationTypeToggle(NotificationType::FOLLOWUP_REMINDER, $gym),

                        $this->notificationTypeToggle(NotificationType::LEAD_REMINDER, $gym),

                        $this->notificationTypeToggle(NotificationType::WELCOME, $gym),

                        $this->notificationTypeToggle(NotificationType::PROMOTIONAL, $gym),

                        $this->notificationTypeToggle(NotificationType::BIOMETRIC_CONSENT, $gym),
                    ])
                    ->columns(2),

                Section::make('Low Balance Alerts')
                    ->description('Owner-facing email alerts when WhatsApp message credits run low.')
                    ->schema([
                        Toggle::make(NotificationChannelResolver::LOW_BALANCE_ALERTS_KEY)
                            ->label('Low Balance Alerts')
                            ->default(true)
                            ->helperText('Email the gym owner when WhatsApp message credits fall below the low-balance threshold.'),
                    ])
                    ->columns(2),

                Section::make('Template Status Notifications')
                    ->description('Template approval, rejection and status-change alerts are delivered by email and in-app notification only.')
                    ->schema([
                        Toggle::make(NotificationChannelResolver::TEMPLATE_STATUS_NOTIFICATIONS_KEY)
                            ->label('Template Status Notifications')
                            ->default(true)
                            ->helperText('Notify the gym owner when a WhatsApp template is approved, rejected or changes status.'),
                    ])
                    ->columns(2),
            ]);
    }

    private function notificationTypeToggle(NotificationType $type, ?Gym $gym): Toggle
    {
        $toggle = Toggle::make($type->value)
            ->label($type->getLabel());

        if ($gym === null) {
            return $toggle->helperText($type->getDescription());
        }

        $availabilityFailure = NotificationChannelResolver::notificationTemplateAvailabilityFailure($gym, $type);

        if ($availabilityFailure !== null) {
            return $toggle
                ->disabled()
                ->helperText($this->templateAvailabilityHint($availabilityFailure, $gym));
        }

        $deliveryFailure = NotificationChannelResolver::notificationTemplateDeliveryFailure($gym, $type);

        return $toggle->helperText(
            $deliveryFailure !== null
                ? $type->getDescription() . ' ' . $deliveryFailure
                : $type->getDescription()
        );
    }

    private function templateAvailabilityHint(string $reason, Gym $gym): HtmlString
    {
        $templatesUrl = e(WhatsAppTemplateResource::getUrl('index', [], false, 'admin', $gym));

        return new HtmlString(
            e($reason) . ' <a href="' . $templatesUrl . '" class="font-medium underline">Open Templates</a>'
        );
    }

    private function getMembershipTab(): Tab
    {
        return Tab::make('membership')
            ->label('Membership Settings')
            ->icon('heroicon-o-credit-card')
            ->schema([
                Section::make('Membership Configuration')
                    ->schema([
                        Select::make(
                            'default_membership_duration',
                        )
                            ->label('Default Membership Duration')
                            ->options([
                                '1' => '1 Month',
                                '3' => '3 Months',
                                '6' => '6 Months',
                                '12' => '1 Year',
                            ])
                            ->default('1'),

                        TextInput::make('grace_period_days')
                            ->label('Membership Access Grace (Days)')
                            ->numeric()
                            ->default(
                                config('subscription.grace_period_days', 7),
                            )
                            ->helperText(
                                'How long a member can still enter the gym after their membership expires. Access ends when this period is over.',
                            ),

                        TextInput::make('expired_member_grace_days')
                            ->label('Biometric Credential Deletion Delay (Days)')
                            ->numeric()
                            ->minValue(0)
                            ->default(
                                config('biometrics.adms.expired_member_grace_days', 10),
                            )
                            ->helperText(
                                'Extra days after the access grace ends before the member\'s fingerprint is erased from biometric devices (ADMS). By then access is already blocked — this only delays physical credential removal.',
                            ),

                        Toggle::make('auto_renew_memberships')
                            ->label('Auto Renew Memberships')
                            ->default(false)
                            ->helperText(
                                'Automatically renew memberships when they expire',
                            ),

                        Toggle::make(
                            'require_membership_for_attendance',
                        )
                            ->label('Require Active Membership for Attendance')
                            ->default(true),
                    ])
                    ->columns(2),

                Section::make('Freeze Extension Settings')
                    ->description('Configure minimum and maximum days for member freeze plan extensions.')
                    ->schema([
                        TextInput::make('min_freeze_days')
                            ->label('Minimum Freeze Days for Extension')
                            ->numeric()
                            ->minValue(1)
                            ->rules(['lte:max_freeze_days'])
                            ->default(7)
                            ->placeholder('7')
                            ->helperText('Minimum days a member must freeze to qualify for membership plan extension.'),

                        TextInput::make('max_freeze_days')
                            ->label('Maximum Freeze Extension Days')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(365)
                            ->rules(['gte:min_freeze_days'])
                            ->default(60)
                            ->placeholder('60')
                            ->helperText('Maximum total days of plan extension allowed per freeze session.'),
                    ])
                    ->columns(2),

                Section::make('Pricing Settings')
                    ->schema([
                        TextInput::make(
                            'minimum_membership_amount',
                        )
                            ->label('Minimum Membership Amount')
                            ->numeric()
                            ->prefix('₹'),

                        Toggle::make('show_prices_to_members')
                            ->label('Show Prices to Members')
                            ->default(true),
                    ])
                    ->columns(2),
            ]);
    }

    private function getAttendanceTab(): Tab
    {
        return Tab::make('attendance')
            ->label('Attendance Settings')
            ->icon('heroicon-o-user-group')
            ->schema([
                Section::make('Attendance Configuration')
                    ->schema([
                        Toggle::make('require_check_in')
                            ->label('Require Check-in/Check-out')
                            ->default(true)
                            ->helperText('Members must check in and out'),

                        Select::make('check_in_method')
                            ->label('Check-in Method')
                            ->options([
                                'qr' => 'QR Code',
                                'manual' => 'Manual Entry',
                                'rfid' => 'RFID Card',
                            ])
                            ->default('qr'),

                        Toggle::make('qr_checkin_otp_enabled')
                            ->label('CheckIn/CheckOut OTP')
                            ->helperText('Require OTP verification for QR code attendance check-in')
                            ->live(),

                        TextInput::make('max_daily_visits')
                            ->label('Maximum Daily Visits')
                            ->numeric()
                            ->default(2)
                            ->helperText(
                                'Maximum number of visits per day allowed',
                            ),

                        Toggle::make('send_attendance_summary')
                            ->label('Send Daily Attendance Summary')
                            ->default(false),

                        TextInput::make(StaffAttendanceService::PRESENT_DAY_MIN_HOURS_KEY)
                            ->label('Minimum worked hours for a staff present day')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(24)
                            ->default(StaffAttendanceService::DEFAULT_PRESENT_DAY_MIN_HOURS)
                            ->helperText('Completed staff sessions must total at least these hours on a calendar date to count as a present day.'),
                    ])
                    ->columns(2),
            ]);
    }

    /**
     * Persist settings and invalidate cached views whose policy depends on them.
     *
     * Present-day figures are cached; a changed policy must not leave the staff
     * overview or the page built from it showing the old threshold.
     */
    public function save(): void
    {
        $data = $this->form->getState();
        $gym = $this->getGym();
        if (! $gym) {
            return;
        }

        foreach ($data as $key => $value) {
            if (in_array($key, self::BROADCAST_LIMIT_KEYS, true)) {
                continue;
            }

            $this->saveSetting($gym->id, $key, $value);
        }

        $this->saveBroadcastLimits($gym, $data);

        resolve(ReportCacheService::class)->invalidateStaffAttendanceOverview($gym->id);

        Notification::make()
            ->title('Settings saved successfully!')
            ->success()
            ->send();
    }

    /**
     * Persist one generic gym setting.
     *
     * The value column is JSON, but MariaDB rejects raw scalar numbers in it,
     * so scalar numbers are stored as text and the accessor casts them back
     * using the stored type.
     */
    private function saveSetting(int $gymId, string $key, $value): void
    {
        $type = match (true) {
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'float',
            default => gettype($value),
        };

        $storedValue = is_scalar($value) && ! is_bool($value) ? (string) $value : $value;

        GymSetting::query()->updateOrCreate(
            ['gym_id' => $gymId, 'key' => $key],
            ['value' => $storedValue, 'type' => $type],
        );
    }

    /**
     * Save the broadcast limits to the WhatsApp account.
     *
     * A synced Meta allowance is authoritative and is never overwritten here;
     * the cooldown remains a local policy the gym can still edit.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveBroadcastLimits(Gym $gym, array $data): void
    {
        $account = $gym->whatsAppAccount
            ?? WhatsAppAccount::query()->firstOrCreate(['gym_id' => $gym->id]);

        if ($account->broadcast_limit_source === BroadcastLimitResolver::SOURCE_META) {
            $account->update([
                'broadcast_cooldown_minutes' => $this->nullableLimit($data, 'broadcast_cooldown_minutes'),
            ]);

            return;
        }

        $account->update([
            'broadcast_daily_limit' => $this->nullableLimit($data, 'broadcast_daily_limit'),
            'broadcast_cooldown_minutes' => $this->nullableLimit($data, 'broadcast_cooldown_minutes'),
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_MANUAL,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function nullableLimit(array $data, string $key): ?int
    {
        if (! array_key_exists($key, $data) || blank($data[$key])) {
            return null;
        }

        return (int) $data[$key];
    }

    public function downloadInvoice(int $paymentId)
    {
        $gym = $this->getGym();
        abort_unless($gym, 404);

        $payment = Payment::query()->where('gym_id', $gym->id)
            ->findOrFail($paymentId);

        return resolve(InvoiceService::class)->downloadInvoice($payment);
    }
}

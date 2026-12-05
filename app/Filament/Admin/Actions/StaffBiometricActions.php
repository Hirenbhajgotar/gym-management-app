<?php

declare(strict_types=1);

namespace App\Filament\Admin\Actions;

use App\Enums\BiometricTypeEnum;
use App\Exceptions\Biometrics\BiometricConsentRequiredException;
use App\Models\BiometricDevice;
use App\Models\Gym;
use App\Models\Trainer;
use App\Models\User;
use App\Services\Biometrics\StaffBiometricEnrollmentService;
use Filament\Facades\Filament;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Row actions for the terminal credential lifecycle of staff members.
 *
 * These are deliberately separate from EnrollBiometricAction, which keeps
 * serving gym members with unchanged behavior. A trainer row is resolved to
 * its staged user identity (ADR-0021) before any credential work is done.
 * Consent itself is never recorded here: staff give it themselves in their
 * panel (#382 US30), and operators only honor an existing consent record.
 */
class StaffBiometricActions
{
    public const ENROLL = 'enroll_biometric';

    public const STATUS = 'biometric_credential_status';

    public const REENROLL = 'reenroll_biometric';

    public const DEENROLL = 'deenroll_biometric';

    public const WITHDRAW_CONSENT = 'withdraw_biometric_consent';

    public const OFFBOARD = 'offboard_staff';

    public static function enroll(): Action
    {
        return self::make(self::ENROLL, 'Enroll Biometric', 'heroicon-o-finger-print')
            ->modalHeading('Enroll staff biometric credential')
            ->modalSubmitActionLabel('Initiate Enrollment')
            ->form(self::enrollmentForm())
            ->action(function (mixed $record, array $data): void {
                self::forStaff($record, function (User $staff, int $gymId, StaffBiometricEnrollmentService $service) use ($data): void {
                    if (! $service->hasActiveConsent($staff, $gymId)) {
                        self::notify('Biometric Consent Required', 'The staff member must give their own consent before enrollment.', false);

                        return;
                    }

                    $device = self::resolveDevice($data['device_id'] ?? null, $gymId);

                    if ($device === null) {
                        self::notify('Device Not Available', 'The selected device is not active or ADMS-enabled.', false);

                        return;
                    }

                    try {
                        $service->enroll(
                            $staff,
                            $device,
                            $gymId,
                            (string) ($data['biometric_type'] ?? BiometricTypeEnum::Fingerprint->value),
                            Auth::user()
                        );
                    } catch (BiometricConsentRequiredException) {
                        self::notify('Biometric Consent Required', 'Consent was withdrawn before enrollment could be queued.', false);

                        return;
                    } catch (AuthorizationException $e) {
                        self::notify('Enrollment Refused', $e->getMessage(), false);

                        return;
                    } catch (Throwable) {
                        self::notify('Enrollment Initiation Failed', 'Failed to queue the enrollment command. Please try again.', false);

                        return;
                    }

                    self::notify('Biometric Enrollment Initiated', 'A privileged terminal profile is queued for this staff member.', true);
                });
            });
    }

    public static function status(): Action
    {
        return self::make(self::STATUS, 'Credential Status', 'heroicon-o-information-circle')
            ->modalHeading('Staff biometric credential status')
            ->modalSubmitAction(false)
            ->form([
                Placeholder::make('credential_status')
                    ->label('')
                    ->content(function (mixed $record): HtmlString {
                        [$staff, $gymId] = self::resolveStaffAndGym($record);

                        if ($staff === null || $gymId === null) {
                            return new HtmlString('No linked staff identity.');
                        }

                        $status = app(StaffBiometricEnrollmentService::class)->credentialStatus($staff, $gymId);

                        $lines = [
                            'Credential: ' . ($status['enrolled'] ? 'Enrolled' : 'Not enrolled'),
                            'Terminal PIN: ' . ($status['pin'] ?? '—'),
                            'Admin privilege: ' . ($status['privilege'] ?? '—'),
                            'Consent: ' . ($status['consent_active'] ? 'Active' : 'Not recorded'),
                        ];

                        return new HtmlString(e(implode(' | ', $lines)));
                    }),
            ]);
    }

    public static function reenroll(): Action
    {
        return self::make(self::REENROLL, 'Re-enroll Biometric', 'heroicon-o-arrow-path')
            ->modalHeading('Re-enroll staff biometric credential')
            ->modalSubmitActionLabel('Re-enroll')
            ->form(self::enrollmentForm())
            ->action(function (mixed $record, array $data): void {
                self::forStaff($record, function (User $staff, int $gymId, StaffBiometricEnrollmentService $service) use ($data): void {
                    if (! $service->hasActiveConsent($staff, $gymId)) {
                        self::notify('Biometric Consent Required', 'Re-enrollment requires active staff consent.', false);

                        return;
                    }

                    $device = self::resolveDevice($data['device_id'] ?? null, $gymId);

                    if ($device === null) {
                        self::notify('Device Not Available', 'The selected device is not active or ADMS-enabled.', false);

                        return;
                    }

                    $service->enroll($staff, $device, $gymId, (string) ($data['biometric_type'] ?? BiometricTypeEnum::Fingerprint->value), Auth::user());
                    self::notify('Biometric Re-enrollment Initiated', 'The previous credential was superseded and a new privileged profile is queued.', true);
                });
            });
    }

    public static function deenroll(): Action
    {
        return self::make(self::DEENROLL, 'De-enroll Biometric', 'heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('De-enroll staff biometric credential')
            ->action(function (mixed $record): void {
                self::forStaff($record, function (User $staff, int $gymId, StaffBiometricEnrollmentService $service): void {
                    $commands = $service->revokeCredential($staff, $gymId, 'de_enrolled', Auth::user());

                    self::notify(
                        'Biometric Credential Revoked',
                        count($commands) > 0 ? 'The credential and terminal admin privilege are being removed.' : 'No live credential was found.',
                        true
                    );
                });
            });
    }

    public static function withdrawConsent(): Action
    {
        return self::make(self::WITHDRAW_CONSENT, 'Withdraw Biometric Consent', 'heroicon-o-shield-exclamation')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Withdraw staff biometric consent')
            ->action(function (mixed $record): void {
                self::forStaff($record, function (User $staff, int $gymId, StaffBiometricEnrollmentService $service): void {
                    $service->withdrawConsent($staff, $gymId, Auth::user());

                    self::notify('Consent Withdrawn', 'The credential and terminal admin privilege have been revoked.', true);
                });
            });
    }

    public static function offboard(): Action
    {
        return self::make(self::OFFBOARD, 'Offboard Staff', 'heroicon-o-user-minus')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Offboard staff member')
            ->action(function (mixed $record): void {
                self::forStaff($record, function (User $staff, int $gymId, StaffBiometricEnrollmentService $service): void {
                    $service->offboard($staff, $gymId, Auth::user());

                    self::notify('Staff Offboarded', 'Credentials and terminal privilege were revoked; attendance history was preserved.', true);
                });
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function all(): array
    {
        return [
            self::enroll(),
            self::status(),
            self::reenroll(),
            self::deenroll(),
            self::withdrawConsent(),
            self::offboard(),
        ];
    }

    private static function make(string $name, string $label, string $icon): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->visible(function (mixed $record = null): bool {
                [$staff, $gymId] = self::resolveStaffAndGym($record);

                return $staff !== null && $gymId !== null && self::gymHasAdmsDevices($gymId);
            })
            ->authorize(function (mixed $record = null): bool {
                $staff = self::resolveStaff($record);

                return $staff !== null && Auth::user()?->can('manageStaffBiometricCredential', $staff) === true;
            });
    }

    /**
     * One shared shape for every mutating action: resolve the staff identity and
     * gym once, report a missing identity through the same notification, then
     * hand the resolved collaborators to the action-specific rule.
     *
     * @param  callable(User, int, StaffBiometricEnrollmentService): void  $callback
     */
    private static function forStaff(mixed $record, callable $callback): void
    {
        [$staff, $gymId] = self::resolveStaffAndGym($record);

        if ($staff === null || $gymId === null) {
            self::notify('Staff Identity Missing', 'This staff member has no linked user account.', false);

            return;
        }

        $callback($staff, $gymId, app(StaffBiometricEnrollmentService::class));
    }

    /**
     * @return array{0: User|null, 1: int|null}
     */
    private static function resolveStaffAndGym(mixed $record): array
    {
        $staff = self::resolveStaff($record);

        return [$staff, self::resolveGymId($record, $staff)];
    }

    /**
     * @return array<int, Component>
     */
    private static function enrollmentForm(): array
    {
        return [
            Placeholder::make('consent_notice')
                ->label('')
                ->visible(function (mixed $record = null): bool {
                    [$staff, $gymId] = self::resolveStaffAndGym($record);

                    return $staff !== null && $gymId !== null
                        && ! app(StaffBiometricEnrollmentService::class)->hasActiveConsent($staff, $gymId);
                })
                ->content(new HtmlString(
                    '<div class="p-3 text-sm text-amber-800 bg-amber-50 rounded-lg">No active staff consent is on file. The staff member must give consent from their own panel before enrollment can proceed.</div>'
                )),

            Select::make('device_id')
                ->label('Biometric Device')
                ->placeholder('Select target device...')
                ->options(function (mixed $record = null): array {
                    [, $gymId] = self::resolveStaffAndGym($record);

                    if ($gymId === null) {
                        return [];
                    }

                    return BiometricDevice::query()
                        ->where('gym_id', $gymId)
                        ->active()
                        ->pluck('device_name', 'id')
                        ->all();
                })
                ->required()
                ->searchable(),

            Select::make('biometric_type')
                ->label('Biometric Type')
                ->options(BiometricTypeEnum::class)
                ->default(BiometricTypeEnum::Fingerprint->value)
                ->required(),
        ];
    }

    private static function resolveStaff(mixed $record): ?User
    {
        if ($record instanceof User) {
            return $record;
        }

        if ($record instanceof Trainer) {
            $record->loadMissing('user');
            $user = $record->user;

            return $user instanceof User ? $user : null;
        }

        return null;
    }

    private static function resolveGymId(mixed $record, ?User $staff): ?int
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Gym) {
            return (int) $tenant->id;
        }

        if ($record instanceof Trainer && $record->gym_id !== null) {
            return (int) $record->gym_id;
        }

        if ($staff !== null) {
            /** @var Gym|null $gym */
            $gym = $staff->gyms()->first();

            if ($gym !== null) {
                return (int) $gym->id;
            }
        }

        return null;
    }

    private static function resolveDevice(mixed $rawDeviceId, int $gymId): ?BiometricDevice
    {
        $deviceId = is_numeric($rawDeviceId) ? (int) $rawDeviceId : 0;

        /** @var BiometricDevice|null $device */
        $device = BiometricDevice::query()
            ->where('gym_id', $gymId)
            ->whereKey($deviceId)
            ->active()
            ->admsEnabled()
            ->first();

        return $device;
    }

    private static function gymHasAdmsDevices(int $gymId): bool
    {
        return Cache::remember("biometric:gym:{$gymId}:has_adms_devices", 60, static fn (): bool => BiometricDevice::query()
            ->where('gym_id', $gymId)
            ->active()
            ->admsEnabled()
            ->exists());
    }

    private static function notify(string $title, string $body, bool $success): void
    {
        $notification = Notification::make()->title($title)->body(e($body));
        $success ? $notification->success()->send() : $notification->danger()->send();
    }
}

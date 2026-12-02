<?php

declare(strict_types=1);

namespace App\Filament\Admin\Actions;

use App\Jobs\SendStaffBiometricConsentNotificationJob;
use App\Models\Gym;
use App\Models\Trainer;
use App\Models\User;
use App\Services\Biometric\BiometricConsentUrlFactory;
use App\Services\NotificationChannelResolver;
use Filament\Facades\Filament;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Illuminate\Support\Facades\Auth;

/**
 * Consent-link row actions for staff subjects (manager, receptionist, trainer).
 *
 * An operator may request or copy a signed link, but never records consent on
 * the staff member's behalf — the subject must click the link themselves.
 */
class StaffBiometricConsentActions
{
    public const COPY_LINK = 'copy_staff_consent_link';

    public const REQUEST = 'request_biometric_consent';

    public static function request(): Action
    {
        return Action::make(self::REQUEST)
            ->label('Request Biometric Consent')
            ->icon('heroicon-o-paper-airplane')
            ->form([
                Toggle::make('send_email')
                    ->label('Send by email')
                    ->default(true),
                Toggle::make('send_whatsapp')
                    ->label('Send by WhatsApp')
                    ->default(false)
                    ->helperText(function (): string {
                        $tenant = Filament::getTenant();

                        return $tenant instanceof Gym
                            && NotificationChannelResolver::canSendBiometricConsentViaWhatsApp($tenant)
                                ? 'Uses the gym\'s approved consent template.'
                                : 'WhatsApp consent is not configured for this gym.';
                    }),
            ])
            ->visible(function (mixed $record = null): bool {
                [$staff, $gymId] = self::resolveStaffAndGym($record);

                return $staff !== null && $gymId !== null;
            })
            ->authorize(function (mixed $record = null): bool {
                $staff = self::resolveStaff($record);

                return $staff !== null && Auth::user()?->can('manageStaffBiometricCredential', $staff) === true;
            })
            ->action(function (mixed $record, array $data): void {
                [$staff, $gymId] = self::resolveStaffAndGym($record);

                if ($staff === null || $gymId === null) {
                    return;
                }

                $sendEmail = (bool) ($data['send_email'] ?? false);
                $sendWhatsApp = (bool) ($data['send_whatsapp'] ?? false);

                if (! $sendEmail && ! $sendWhatsApp) {
                    Notification::make()
                        ->title('Select at least one channel')
                        ->danger()
                        ->send();

                    return;
                }

                dispatch(new SendStaffBiometricConsentNotificationJob(
                    $staff,
                    Gym::query()->findOrFail($gymId),
                    $sendEmail,
                    $sendWhatsApp,
                ));

                Notification::make()
                    ->title('Consent request queued')
                    ->body('The staff member must open the link and give consent themselves.')
                    ->success()
                    ->send();
            });
    }

    /**
     * Signed link state for a copyable table column. Rendered once with the
     * table, so clicking Copy needs no Livewire round-trip.
     */
    public static function consentLinkState(mixed $record): ?string
    {
        [$staff, $gymId] = self::resolveStaffAndGym($record);

        if ($staff === null || $gymId === null || ! self::canManage($record)) {
            return null;
        }

        $gym = Gym::query()->find($gymId);

        return $gym === null ? null : BiometricConsentUrlFactory::makeForStaff($staff, $gym);
    }

    public static function canManage(mixed $record): bool
    {
        $staff = self::resolveStaff($record);

        return $staff !== null && Auth::user()?->can('manageStaffBiometricCredential', $staff) === true;
    }

    public static function copyLink(): Action
    {
        return Action::make(self::COPY_LINK)
            ->label('Copy Consent Link')
            ->icon('heroicon-o-link')
            ->visible(function (mixed $record = null): bool {
                [$staff, $gymId] = self::resolveStaffAndGym($record);

                return $staff !== null && $gymId !== null;
            })
            ->authorize(function (mixed $record = null): bool {
                $staff = self::resolveStaff($record);

                return $staff !== null && Auth::user()?->can('manageStaffBiometricCredential', $staff) === true;
            })
            ->action(function (mixed $record, mixed $livewire): void {
                [$staff, $gymId] = self::resolveStaffAndGym($record);

                if ($staff === null || $gymId === null) {
                    return;
                }

                $gym = Gym::query()->findOrFail($gymId);
                $livewire->js(sprintf(
                    'navigator.clipboard.writeText(%s);',
                    json_encode(BiometricConsentUrlFactory::makeForStaff($staff, $gym))
                ));

                Notification::make()
                    ->title('Consent link copied')
                    ->body('Share this link with the staff member. They must open it and give consent themselves.')
                    ->success()
                    ->send();
            });
    }

    /**
     * @return array{0: User|null, 1: int|null}
     */
    private static function resolveStaffAndGym(mixed $record): array
    {
        $staff = self::resolveStaff($record);

        if ($record instanceof Trainer) {
            $record->loadMissing('gym');
        }

        $tenant = Filament::getTenant();
        $gymId = $tenant instanceof Gym
            ? (int) $tenant->id
            : ($record instanceof Trainer && $record->gym_id !== null ? (int) $record->gym_id : null);

        return [$staff, $gymId];
    }

    private static function resolveStaff(mixed $record): ?User
    {
        if ($record instanceof User) {
            return $record;
        }

        if ($record instanceof Trainer) {
            $record->loadMissing('user');

            return $record->user instanceof User ? $record->user : null;
        }

        return null;
    }
}

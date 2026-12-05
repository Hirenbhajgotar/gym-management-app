<?php

declare(strict_types=1);

namespace App\Filament\Staff\Pages;

use App\Services\Biometrics\StaffBiometricEnrollmentService;
use App\Support\Biometrics\StaffCredentialPolicy;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Facades\Auth;

class Dashboard extends BaseDashboard
{
    public static function shouldRegisterNavigation(): bool
    {
        return Auth::user()->hasAnyRole(['manager', 'receptionist']);
    }

    /**
     * Consent to biometric enrollment is personal: only the staff member
     * themselves can give it here, and this page never records an operator's
     * click as the staff member's consent (#382 US30).
     *
     * @return array<int, Action>
     */
    public function getHeaderActions(): array
    {
        return [
            Action::make('give_biometric_consent')
                ->label('Give biometric consent')
                ->icon('heroicon-o-finger-print')
                ->visible(function (): bool {
                    $staff = Auth::user();
                    $gymId = (int) (Filament::getTenant()?->id ?? 0);

                    if (! $staff instanceof \App\Models\User || $gymId === 0) {
                        return false;
                    }

                    return StaffCredentialPolicy::isStaffAt($staff, $gymId)
                        && ! app(StaffBiometricEnrollmentService::class)->hasActiveConsent($staff, $gymId);
                })
                ->action(function (): void {
                    /** @var \App\Models\User $staff */
                    $staff = Auth::user();
                    $gymId = (int) Filament::getTenant()?->id;
                    abort_unless($gymId > 0, 403);

                    app(StaffBiometricEnrollmentService::class)->recordConsent(
                        $staff,
                        $gymId,
                        $staff,
                        (string) request()->ip()
                    );

                    Notification::make()
                        ->title('Biometric consent recorded')
                        ->body('Your consent is on file; an operator can now enroll your terminal credential.')
                        ->success()
                        ->send();
                }),
        ];
    }
}

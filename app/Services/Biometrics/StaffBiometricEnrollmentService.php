<?php

declare(strict_types=1);

namespace App\Services\Biometrics;

use App\Enums\AdmsCommandStatusEnum;
use App\Enums\BiometricDeviceStatusEnum;
use App\Enums\BiometricProvidersEnum;
use App\Enums\BiometricTemplateSyncStatusEnum;
use App\Enums\BiometricTypeEnum;
use App\Exceptions\Biometrics\BiometricConsentRequiredException;
use App\Models\AdmsDeviceCommand;
use App\Models\BiometricConsent;
use App\Models\BiometricDevice;
use App\Models\BiometricTemplate;
use App\Models\User;
use App\Support\Biometrics\StaffCredentialPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Terminal credential lifecycle for staff members (spec #382, ticket #390).
 *
 * Staff identity is the existing gym-scoped user (ADR-0021), so this service
 * keys consent and templates by user id rather than introducing another staff
 * table. It is the single producer of elevated `user_add` commands: the PIN is
 * prefixed, the privilege is snapshotted from the device configuration, and
 * every grant and revocation lands in the ADMS command ledger. Member and
 * trainer enrollment paths are untouched and continue to emit privilege 0.
 */
class StaffBiometricEnrollmentService
{
    /**
     * Queue a hardware credential for a staff member on one terminal.
     *
     * @return BiometricTemplate the newly queued placeholder template
     */
    public function enroll(
        User $staff,
        BiometricDevice $device,
        int $gymId,
        BiometricTypeEnum|string $biometricType = BiometricTypeEnum::Fingerprint,
        ?User $operator = null
    ): BiometricTemplate {
        $type = is_string($biometricType) ? BiometricTypeEnum::tryFrom($biometricType) : $biometricType;

        if ($type === null) {
            throw new InvalidArgumentException('The selected biometric modality is invalid.');
        }

        throw_unless(
            StaffCredentialPolicy::isStaffAt($staff, $gymId),
            AuthorizationException::class,
            'The user is not a staff member of this gym.'
        );

        throw_unless(
            (int) $device->gym_id === $gymId,
            AuthorizationException::class,
            'The selected device does not belong to this gym.'
        );

        throw_unless(
            $device->status === BiometricDeviceStatusEnum::Active && $device->is_enabled && $device->adms_enabled,
            AuthorizationException::class,
            'The selected device is not active or ADMS-enabled.'
        );

        throw_unless(
            $this->hasActiveConsent($staff, $gymId),
            BiometricConsentRequiredException::class,
            'Staff biometric consent must be recorded before enrollment.'
        );

        $pin = StaffCredentialPolicy::pin($staff);
        $privilege = StaffCredentialPolicy::adminPrivilege($device);

        /** @var BiometricTemplate $template */
        $template = DB::transaction(function () use ($staff, $device, $gymId, $type, $pin, $privilege, $operator): BiometricTemplate {
            // Re-read consent inside the transaction: a withdrawal that committed
            // after the page loaded must not leave a live elevated credential.
            throw_unless(
                $this->hasActiveConsent($staff, $gymId),
                BiometricConsentRequiredException::class,
                'Staff biometric consent must be recorded before enrollment.'
            );

            AdmsDeviceCommand::cancelActive($device->id, [$pin]);
            AdmsDeviceCommand::cancelDeleteCommands($device->id, [$pin]);

            BiometricTemplate::query()
                ->where('gym_id', $gymId)
                ->where('user_id', $staff->id)
                ->where('enrolled_by_device_id', $device->id)
                ->whereIn('sync_status', BiometricTemplateSyncStatusEnum::liveOrPendingCredentialStates())
                ->update([
                    'is_active' => false,
                    'sync_status' => BiometricTemplateSyncStatusEnum::Superseded,
                    'superseded_reason' => 'staff_re_enrollment',
                ]);

            /** @var BiometricTemplate $template */
            $template = BiometricTemplate::query()->create([
                'gym_member_id' => null,
                'user_id' => $staff->id,
                'gym_id' => $gymId,
                'enrolled_by_device_id' => $device->id,
                'biometric_type' => $type,
                'provider_type' => BiometricProvidersEnum::DeviceNative->value,
                'template_ref' => $pin,
                'is_active' => false,
                'sync_status' => BiometricTemplateSyncStatusEnum::Pending,
                'enrolled_at' => null,
            ]);

            $idempotencyKey = AdmsDeviceCommand::idempotencyKeyFor(
                $gymId,
                $device->id,
                'staff-' . $staff->id,
                $template->id
            );

            /** @var AdmsDeviceCommand $command */
            $command = AdmsDeviceCommand::query()->create([
                'gym_id' => $gymId,
                'device_id' => $device->id,
                'command_type' => 'user_add',
                'command_payload' => [
                    'Pin' => $pin,
                    'Name' => (string) $staff->name,
                    'Privilege' => $privilege,
                    'subject_type' => 'staff',
                    'staff_user_id' => $staff->id,
                ],
                'status' => AdmsCommandStatusEnum::PENDING,
                'idempotency_key' => $idempotencyKey,
            ]);
            $deviceConfig = is_array($device->provider_config) ? $device->provider_config : [];
            $command->forceFill([
                'device_serial' => $device->device_serial,
                'user_table' => $deviceConfig['adms_user_table'] ?? null,
            ])->saveQuietly();

            AdmsDeviceCommand::cancelActive($device->id, [$pin], $idempotencyKey);

            activity('biometric')
                ->causedBy($operator)
                ->performedOn($staff)
                ->withProperties([
                    'gym_id' => $gymId,
                    'device_id' => $device->id,
                    'staff_user_id' => $staff->id,
                    'template_id' => $template->id,
                    'event' => 'terminal_privilege_granted',
                    'privilege' => $privilege,
                    'pin' => $pin,
                ])
                ->log('Staff biometric enrollment initiated');

            return $template;
        });

        return $template;
    }

    /**
     * Record staff consent before any credential is provisioned.
     */
    public function recordConsent(User $staff, int $gymId, ?User $operator = null, string $ipAddress = '127.0.0.1'): BiometricConsent
    {
        throw_unless(
            StaffCredentialPolicy::isStaffAt($staff, $gymId),
            AuthorizationException::class,
            'The user is not a staff member of this gym.'
        );

        /** @var BiometricConsent $consent */
        $consent = BiometricConsent::query()->create([
            'gym_member_id' => null,
            'user_id' => $staff->id,
            'gym_id' => $gymId,
            'ip_address' => $ipAddress,
            'version' => '1.0',
            'consented_at' => now(),
        ]);

        activity('biometric')
            ->causedBy($operator)
            ->performedOn($staff)
            ->withProperties([
                'gym_id' => $gymId,
                'staff_user_id' => $staff->id,
                'event' => 'staff_biometric_consent_recorded',
            ])
            ->log('Staff biometric consent recorded');

        return $consent;
    }

    /**
     * Withdraw consent: end the consent and revoke every credential and the
     * terminal admin privilege that came with it. Attendance history is never
     * touched by this path.
     *
     * @return array<int, AdmsDeviceCommand>
     */
    public function withdrawConsent(User $staff, int $gymId, ?User $operator = null): array
    {
        return DB::transaction(function () use ($staff, $gymId, $operator): array {
            BiometricConsent::query()
                ->where('gym_id', $gymId)
                ->where('user_id', $staff->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $commands = $this->revokeCredential($staff, $gymId, 'consent_withdrawn', $operator);

            activity('biometric')
                ->causedBy($operator)
                ->performedOn($staff)
                ->withProperties([
                    'gym_id' => $gymId,
                    'staff_user_id' => $staff->id,
                    'event' => 'staff_biometric_consent_withdrawn',
                ])
                ->log('Staff biometric consent withdrawn');

            return $commands;
        });
    }

    /**
     * Offboard a leaver: revoke credentials and elevated privilege on every
     * terminal they were enrolled on, while preserving their attendance rows.
     *
     * @return array<int, AdmsDeviceCommand>
     */
    public function offboard(User $staff, int $gymId, ?User $operator = null): array
    {
        return DB::transaction(function () use ($staff, $gymId, $operator): array {
            $commands = $this->revokeCredential($staff, $gymId, 'offboarding', $operator);

            BiometricConsent::query()
                ->where('gym_id', $gymId)
                ->where('user_id', $staff->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            activity('biometric')
                ->causedBy($operator)
                ->performedOn($staff)
                ->withProperties([
                    'gym_id' => $gymId,
                    'staff_user_id' => $staff->id,
                    'event' => 'staff_offboarded',
                    'revoke_command_ids' => array_map(static fn (AdmsDeviceCommand $command): int => $command->id, $commands),
                ])
                ->log('Staff offboarded; attendance history preserved');

            return $commands;
        });
    }

    /**
     * Revoke the credential and the terminal admin privilege for every device
     * this staff member holds a live credential on in the gym.
     *
     * @return array<int, AdmsDeviceCommand>
     */
    public function revokeCredential(User $staff, int $gymId, string $reason, ?User $operator = null): array
    {
        $templates = BiometricTemplate::query()
            ->where('gym_id', $gymId)
            ->where('user_id', $staff->id)
            ->whereIn('sync_status', BiometricTemplateSyncStatusEnum::liveOrPendingCredentialStates())
            ->with('enrolledByDevice')
            ->get();

        $commands = [];
        $pin = StaffCredentialPolicy::pin($staff);

        foreach ($templates as $template) {
            $device = $template->enrolledByDevice;

            if (! $device instanceof BiometricDevice) {
                continue;
            }

            AdmsDeviceCommand::cancelActive($device->id, [$pin]);
            AdmsDeviceCommand::cancelDeleteCommands($device->id, [$pin]);

            /** @var AdmsDeviceCommand $privilegeCommand */
            $privilegeCommand = AdmsDeviceCommand::query()->create([
                'gym_id' => $gymId,
                'device_id' => $device->id,
                'command_type' => 'user_update',
                'command_payload' => [
                    'Pin' => $pin,
                    'Name' => (string) $staff->name,
                    'Privilege' => 0,
                    'subject_type' => 'staff',
                    'staff_user_id' => $staff->id,
                    'reason' => $reason,
                ],
                'status' => AdmsCommandStatusEnum::PENDING,
            ]);
            $privilegeCommand->forceFill(['device_serial' => $device->device_serial])->saveQuietly();
            $commands[] = $privilegeCommand;

            /** @var AdmsDeviceCommand $deleteCommand */
            $deleteCommand = AdmsDeviceCommand::query()->create([
                'gym_id' => $gymId,
                'device_id' => $device->id,
                'command_type' => 'user_delete',
                'command_payload' => [
                    'Pin' => $pin,
                    'Name' => (string) $staff->name,
                    'Privilege' => 0,
                    'subject_type' => 'staff',
                    'staff_user_id' => $staff->id,
                    'reason' => $reason,
                ],
                'status' => AdmsCommandStatusEnum::PENDING,
                'idempotency_key' => AdmsDeviceCommand::deleteIdempotencyKeyFor($device->id, $pin),
            ]);
            $deleteCommand->forceFill(['device_serial' => $device->device_serial])->saveQuietly();
            $commands[] = $deleteCommand;

            $template->forceFill([
                'is_active' => false,
                'sync_status' => BiometricTemplateSyncStatusEnum::Superseded,
                'superseded_reason' => $reason,
            ])->saveQuietly();
        }

        activity('biometric')
            ->causedBy($operator)
            ->performedOn($staff)
            ->withProperties([
                'gym_id' => $gymId,
                'staff_user_id' => $staff->id,
                'event' => 'terminal_privilege_revoked',
                'reason' => $reason,
                'command_ids' => array_map(static fn (AdmsDeviceCommand $command): int => $command->id, $commands),
            ])
            ->log('Staff terminal credential and privilege revoked');

        return $commands;
    }

    /**
     * Observable credential state for the Filament status row action.
     *
     * @return array<string, mixed>
     */
    public function credentialStatus(User $staff, int $gymId): array
    {
        $templates = BiometricTemplate::query()
            ->where('gym_id', $gymId)
            ->where('user_id', $staff->id)
            ->orderBy('id')
            ->get();

        /** @var Collection<int, BiometricTemplate> $templates */
        $live = $templates->filter(static fn (BiometricTemplate $template): bool => $template->sync_status !== null
            && $template->sync_status->representsLiveOrPendingCredential());
        $first = $live->first();

        return [
            'enrolled' => $live->isNotEmpty(),
            'pin' => $first?->resolvedCommandPin(),
            'consent_active' => $this->hasActiveConsent($staff, $gymId),
            'credentials' => $templates->map(static fn (BiometricTemplate $template): array => [
                'device_id' => $template->enrolled_by_device_id,
                'sync_status' => $template->sync_status->value,
                'is_active' => $template->is_active,
            ])->all(),
            'privilege' => $first !== null && $first->enrolledByDevice !== null
                ? StaffCredentialPolicy::adminPrivilege($first->enrolledByDevice)
                : null,
        ];
    }

    public function hasActiveConsent(User $staff, int $gymId): bool
    {
        return BiometricConsent::query()
            ->where('gym_id', $gymId)
            ->where('user_id', $staff->id)
            ->whereNull('revoked_at')
            ->exists();
    }
}

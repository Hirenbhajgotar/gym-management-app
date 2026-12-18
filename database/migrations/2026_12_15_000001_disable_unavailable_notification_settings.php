<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Switches off stored per-type notification settings whose matching Gym
 * template does not exist for the owning gym.
 *
 * Availability means a non-deleted gym-scoped WhatsApp template whose name
 * equals the notification setting key, regardless of approval status. Existing
 * settings that are already on and have no such template are updated to off so
 * stored settings agree with the new rule. Settings that are already off and
 * non-per-type settings are left untouched.
 */
return new class() extends Migration
{
    /**
     * @var list<string>
     */
    private const PER_TYPE_KEYS = [
        'birthday_notifications',
        'membership_expiry_notifications',
        'attendance_reminders',
        'class_reminders',
        'payment_reminders',
        'followup_reminders',
        'lead_reminders_notifications',
        'welcome_notifications',
        'promotional_notifications',
        'biometric_consent_notifications',
    ];

    public function up(): void
    {
        $now = now();

        DB::table('gym_settings')
            ->whereIn('key', self::PER_TYPE_KEYS)
            ->get(['id', 'gym_id', 'key', 'value'])
            ->each(function (object $row) use ($now): void {
                if (! filter_var($row->value, FILTER_VALIDATE_BOOLEAN)) {
                    return;
                }

                $hasMatchingTemplate = DB::table('whatsapp_templates')
                    ->where('gym_id', $row->gym_id)
                    ->where('name', $row->key)
                    ->whereNull('deleted_at')
                    ->exists();

                if ($hasMatchingTemplate) {
                    return;
                }

                DB::table('gym_settings')
                    ->where('id', $row->id)
                    ->update([
                        'value' => 'false',
                        'type' => 'boolean',
                        'updated_at' => $now,
                    ]);
            });
    }

    /**
     * This data migration is intentionally irreversible: the previous on/off
     * intent of settings switched off here cannot be recovered afterwards, so
     * down() deliberately leaves stored values untouched.
     */
    public function down(): void {}
};

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Filament\Admin\Pages\GymSettings;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class GymSettingsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    /**
     * @var array<string, bool>
     */
    private const PER_TYPE_SETTINGS = [
        'membership_expiry_notifications' => true,
        'birthday_notifications' => false,
        'attendance_reminders' => true,
        'payment_reminders' => false,
        'followup_reminders' => true,
        'lead_reminders_notifications' => true,
    ];

    private function gymWithPerTypeSettings(): Gym
    {
        $gym = Gym::factory()->create();

        resolve(PermissionRegistrar::class)->setPermissionsTeamId($gym->id);

        Role::query()->firstOrCreate([
            'name' => DefaultRole::GYM_OWNER->value,
            'guard_name' => 'web',
            'gym_id' => $gym->id,
        ]);

        $user = User::factory()->create()->assignRole(DefaultRole::GYM_OWNER->value);
        $user->gyms()->attach($gym);

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gym);

        foreach (self::PER_TYPE_SETTINGS as $key => $value) {
            GymSetting::query()->updateOrCreate(
                ['gym_id' => $gym->id, 'key' => $key],
                ['value' => $value, 'type' => 'boolean'],
            );
        }

        return $gym;
    }

    /**
     * The WhatsApp master gates only the WhatsApp channel. Flipping it must not
     * touch any stored per-type switch, in either direction.
     */
    #[Test]
    public function toggling_the_whatsapp_master_does_not_reset_per_type_toggles(): void
    {
        $this->gymWithPerTypeSettings();

        foreach ([false, true] as $masterState) {
            Livewire::test(GymSettings::class)
                ->fillForm(['whatsapp_notifications' => $masterState])
                ->assertFormSet(self::PER_TYPE_SETTINGS);
        }
    }

    #[Test]
    public function saving_with_the_whatsapp_master_off_does_not_overwrite_per_type_settings(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        Livewire::test(GymSettings::class)
            ->fillForm(['whatsapp_notifications' => false])
            ->call('save')
            ->assertFormSet([
                'whatsapp_notifications' => false,
                ...self::PER_TYPE_SETTINGS,
            ]);

        foreach (self::PER_TYPE_SETTINGS as $key => $expected) {
            $this->assertSame(
                $expected,
                GymSetting::query()->where('gym_id', $gym->id)->where('key', $key)->first()?->value,
                "The WhatsApp master must not rewrite {$key}.",
            );
        }
    }

    #[Test]
    public function email_notifications_master_toggle_is_present_in_settings(): void
    {
        $this->gymWithPerTypeSettings();

        Livewire::test(GymSettings::class)
            ->assertFormFieldExists('email_notifications')
            ->assertSeeText('Email Notifications');
    }

    #[Test]
    public function email_notifications_master_defaults_to_on_when_no_row_is_stored(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        GymSetting::query()->where('gym_id', $gym->id)->where('key', 'email_notifications')->delete();

        Livewire::test(GymSettings::class)
            ->assertFormSet(['email_notifications' => true]);
    }

    #[Test]
    public function email_notifications_master_reflects_the_stored_value(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        GymSetting::query()->updateOrCreate(
            ['gym_id' => $gym->id, 'key' => 'email_notifications'],
            ['value' => false, 'type' => 'boolean'],
        );

        Livewire::test(GymSettings::class)
            ->assertFormSet(['email_notifications' => false]);
    }

    #[Test]
    public function saving_the_email_master_persists_it_and_the_form_matches_after_reload(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        Livewire::test(GymSettings::class)
            ->fillForm(['email_notifications' => false])
            ->call('save')
            ->assertFormSet(['email_notifications' => false]);

        $stored = GymSetting::query()->where('gym_id', $gym->id)->where('key', 'email_notifications')->first();
        $this->assertNotNull($stored);
        $this->assertFalse($stored->value);

        Livewire::test(GymSettings::class)
            ->assertFormSet(['email_notifications' => false]);
    }

    #[Test]
    public function blank_email_notifications_value_defaults_to_on_in_the_form(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        GymSetting::query()->where('gym_id', $gym->id)->where('key', 'email_notifications')
            ->update(['value' => null]);

        Livewire::test(GymSettings::class)
            ->assertFormSet(['email_notifications' => true]);
    }

    #[Test]
    public function saving_blank_email_notifications_master_persists_the_default_on_value(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        GymSetting::query()->where('gym_id', $gym->id)->where('key', 'email_notifications')
            ->update(['value' => null]);

        Livewire::test(GymSettings::class)
            ->call('save')
            ->assertFormSet(['email_notifications' => true]);

        $stored = GymSetting::query()->where('gym_id', $gym->id)->where('key', 'email_notifications')->first();

        $this->assertNotNull($stored);
        $this->assertTrue($stored->value);
    }
}

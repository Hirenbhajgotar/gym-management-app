<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Pages\GymSettings;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Tabs;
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

            $this->createMatchingTemplate($gym, $key);
        }

        return $gym;
    }

    private function createMatchingTemplate(Gym $gym, string $name): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $gym->id,
            'name' => $name,
            'display_name' => $name,
            'body' => 'Template body',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ]);

        $template->meta_template_id = 'meta_' . fake()->unique()->numerify('##########');
        $template->save();

        return $template->refresh();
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

    #[Test]
    public function class_welcome_and_promotional_notification_toggles_are_present_in_settings(): void
    {
        $this->gymWithPerTypeSettings();

        Livewire::test(GymSettings::class)
            ->assertFormFieldExists('class_reminders')
            ->assertFormFieldExists('welcome_notifications')
            ->assertFormFieldExists('promotional_notifications')
            ->assertSeeText('Class Reminders')
            ->assertSeeText('Welcome Notifications')
            ->assertSeeText('Promotional Notifications');
    }

    #[Test]
    public function new_gym_notification_defaults_are_shown_in_settings_form(): void
    {
        $this->gymWithPerTypeSettings();

        Livewire::test(GymSettings::class)
            ->assertFormSet([
                'class_reminders' => false,
                'welcome_notifications' => false,
                'promotional_notifications' => false,
                'template_status_notifications' => true,
            ]);
    }

    #[Test]
    public function template_status_notification_toggle_is_present_in_settings(): void
    {
        $this->gymWithPerTypeSettings();

        Livewire::test(GymSettings::class)
            ->assertFormFieldExists('template_status_notifications')
            ->assertSeeText('Template Status Notifications');
    }

    #[Test]
    public function template_status_notification_toggle_defaults_to_on_when_no_row_is_stored(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        GymSetting::query()
            ->where('gym_id', $gym->id)
            ->where('key', 'template_status_notifications')
            ->delete();

        Livewire::test(GymSettings::class)
            ->assertFormSet(['template_status_notifications' => true]);
    }

    #[Test]
    public function template_status_notification_toggle_reflects_the_stored_value(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        GymSetting::query()->updateOrCreate(
            ['gym_id' => $gym->id, 'key' => 'template_status_notifications'],
            ['value' => false, 'type' => 'boolean'],
        );

        Livewire::test(GymSettings::class)
            ->assertFormSet(['template_status_notifications' => false]);
    }

    #[Test]
    public function saving_new_notification_toggles_persists_them(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        foreach (['class_reminders', 'welcome_notifications', 'promotional_notifications'] as $key) {
            $this->createMatchingTemplate($gym, $key);
        }

        Livewire::test(GymSettings::class)
            ->fillForm([
                'class_reminders' => true,
                'welcome_notifications' => true,
                'promotional_notifications' => true,
                'template_status_notifications' => false,
            ])
            ->call('save')
            ->assertFormSet([
                'class_reminders' => true,
                'welcome_notifications' => true,
                'promotional_notifications' => true,
                'template_status_notifications' => false,
            ]);

        foreach ([
            'class_reminders' => true,
            'welcome_notifications' => true,
            'promotional_notifications' => true,
            'template_status_notifications' => false,
        ] as $key => $expected) {
            $stored = GymSetting::query()->where('gym_id', $gym->id)->where('key', $key)->first();

            $this->assertNotNull($stored, "Expected {$key} to be saved.");
            $this->assertSame($expected, $stored->value, "Expected {$key} to persist as the saved value.");
        }
    }

    #[Test]
    public function low_balance_alert_toggle_is_present_in_notifications_and_defaults_to_on(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        GymSetting::query()
            ->where('gym_id', $gym->id)
            ->where('key', 'enable_low_balance_alerts')
            ->delete();

        Livewire::test(GymSettings::class)
            ->assertFormFieldExists('enable_low_balance_alerts')
            ->assertFormSet(['enable_low_balance_alerts' => true])
            ->assertSeeText('Low Balance Alerts');

        $this->assertSame('Notifications', $this->tabContainingField('enable_low_balance_alerts'));
    }

    #[Test]
    public function low_balance_alert_toggle_reflects_stored_value_and_persists(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        GymSetting::query()->updateOrCreate(
            ['gym_id' => $gym->id, 'key' => 'enable_low_balance_alerts'],
            ['value' => false, 'type' => 'boolean'],
        );

        Livewire::test(GymSettings::class)
            ->assertFormSet(['enable_low_balance_alerts' => false]);

        Livewire::test(GymSettings::class)
            ->fillForm(['enable_low_balance_alerts' => true])
            ->call('save')
            ->assertFormSet(['enable_low_balance_alerts' => true]);

        $stored = GymSetting::query()
            ->where('gym_id', $gym->id)
            ->where('key', 'enable_low_balance_alerts')
            ->first();

        $this->assertNotNull($stored);
        $this->assertTrue($stored->value);
    }

    #[Test]
    public function qr_checkin_otp_toggle_is_in_the_attendance_settings_tab(): void
    {
        $this->gymWithPerTypeSettings();

        Livewire::test(GymSettings::class)
            ->assertFormFieldExists('qr_checkin_otp_enabled');

        $this->assertSame('Attendance Settings', $this->tabContainingField('qr_checkin_otp_enabled'));
    }

    #[Test]
    public function saving_with_the_whatsapp_master_off_does_not_change_the_qr_checkin_otp_setting(): void
    {
        $gym = $this->gymWithPerTypeSettings();

        GymSetting::query()->updateOrCreate(
            ['gym_id' => $gym->id, 'key' => 'qr_checkin_otp_enabled'],
            ['value' => true, 'type' => 'boolean'],
        );

        Livewire::test(GymSettings::class)
            ->fillForm(['whatsapp_notifications' => false])
            ->call('save')
            ->assertFormSet([
                'whatsapp_notifications' => false,
                'qr_checkin_otp_enabled' => true,
            ]);

        $stored = GymSetting::query()
            ->where('gym_id', $gym->id)
            ->where('key', 'qr_checkin_otp_enabled')
            ->first();

        $this->assertNotNull($stored);
        $this->assertTrue($stored->value);
    }

    private function tabContainingField(string $fieldName): ?string
    {
        $form = Livewire::test(GymSettings::class)->instance()->getForm('form');
        $tabs = collect($form->getComponents())
            ->first(static fn (Component $component): bool => $component instanceof Tabs);

        $this->assertNotNull($tabs);

        foreach ($tabs->getChildComponents() as $tab) {
            if ($this->componentContainsField($tab, $fieldName)) {
                return (string) $tab->getLabel();
            }
        }

        return null;
    }

    private function componentContainsField(Component $component, string $fieldName): bool
    {
        if ($component instanceof Field && $component->getName() === $fieldName) {
            return true;
        }

        foreach ($component->getChildComponents() as $child) {
            if ($this->componentContainsField($child, $fieldName)) {
                return true;
            }
        }

        return false;
    }
}

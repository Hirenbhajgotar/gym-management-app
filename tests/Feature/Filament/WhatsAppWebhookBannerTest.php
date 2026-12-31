<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Filament\Admin\Pages\WhatsApp\Broadcast;
use App\Filament\Admin\Pages\WhatsApp\MessageActivityBroadcast;
use App\Filament\Admin\Pages\WhatsApp\WhatsappDashboard;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource\Pages\ListWhatsAppBroadcastActivities;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\Role;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\WhatsAppSetupTestCase;

final class WhatsAppWebhookBannerTest extends WhatsAppSetupTestCase
{
    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsGymOwner();

        /** @var Gym $gym */
        $gym = Filament::getTenant();
        $this->gym = $gym;

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        $permission = Permission::query()->firstOrCreate(['name' => 'view_any_message_activity', 'guard_name' => 'web']);
        /** @var Role $role */
        $role = Role::query()
            ->where('name', DefaultRole::GYM_OWNER->value)
            ->where('gym_id', $this->gym->id)
            ->firstOrFail();
        $role->givePermissionTo($permission);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeAccount(array $overrides = []): WhatsAppAccount
    {
        return WhatsAppAccount::query()->updateOrCreate(
            ['gym_id' => $this->gym->id],
            array_merge([
                'provider_type' => WhatsAppProviderTypeEnum::WABA,
                'waba_id' => '1090170190377580',
                'webhook_subscribed_at' => null,
            ], $overrides),
        );
    }

    public function test_dashboard_shows_banner_only_when_waba_unsubscribed_with_no_http_calls(): void
    {
        Http::fake();
        $account = $this->makeAccount();

        Livewire::test(WhatsappDashboard::class)
            ->assertSee("Delivery tracking isn't turned on yet", false)
            ->assertSee('Contact Support');

        $account->update(['webhook_subscribed_at' => now()]);

        Livewire::test(WhatsappDashboard::class)
            ->assertDontSee("Delivery tracking isn't turned on yet", false);

        $account->update([
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'webhook_subscribed_at' => null,
        ]);

        Livewire::test(WhatsappDashboard::class)
            ->assertDontSee("Delivery tracking isn't turned on yet", false);

        Http::assertNothingSent();
    }

    public function test_broadcast_page_shows_banner_only_when_waba_unsubscribed_with_no_http_calls(): void
    {
        Http::fake();
        $account = $this->makeAccount();

        Livewire::test(Broadcast::class)
            ->assertSee("Delivery tracking isn't turned on yet", false)
            ->assertSee('Contact Support');

        $account->update(['webhook_subscribed_at' => now()]);

        Livewire::test(Broadcast::class)
            ->assertDontSee("Delivery tracking isn't turned on yet", false);

        Http::assertNothingSent();
    }

    public function test_message_activity_list_shows_banner_only_when_waba_unsubscribed_with_no_http_calls(): void
    {
        Http::fake();
        $account = $this->makeAccount();

        $component = Livewire::test(ListWhatsAppBroadcastActivities::class);
        $component->assertOk()
            ->assertSee("Delivery tracking isn't turned on yet", false)
            ->assertSee('Contact Support');

        $account->update(['webhook_subscribed_at' => now()]);

        Livewire::test(ListWhatsAppBroadcastActivities::class)
            ->assertDontSee("Delivery tracking isn't turned on yet", false);

        Http::assertNothingSent();
    }

    public function test_message_activity_broadcast_shows_banner_only_when_waba_unsubscribed_with_no_http_calls(): void
    {
        Http::fake();
        $account = $this->makeAccount();
        $broadcast = WhatsAppBroadcast::factory()->create(['gym_id' => $this->gym->id]);

        Livewire::test(MessageActivityBroadcast::class, ['broadcast' => $broadcast->id])
            ->assertSee("Delivery tracking isn't turned on yet", false)
            ->assertSee('Contact Support');

        $account->update(['webhook_subscribed_at' => now()]);

        Livewire::test(MessageActivityBroadcast::class, ['broadcast' => $broadcast->id])
            ->assertDontSee("Delivery tracking isn't turned on yet", false);

        Http::assertNothingSent();
    }
}

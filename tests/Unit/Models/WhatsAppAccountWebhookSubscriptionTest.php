<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use Illuminate\Support\Carbon;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppAccountWebhookSubscriptionTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    public function test_webhook_subscribed_at_is_fillable_and_helper_reflects_state(): void
    {
        $gym = Gym::factory()->create();
        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => '1090170190377580',
            'webhook_subscribed_at' => null,
        ]);

        $this->assertContains('webhook_subscribed_at', $account->getFillable());
        $this->assertNull($account->webhook_subscribed_at);
        $this->assertFalse($account->isWebhookSubscribed());

        $now = now()->startOfSecond();
        $account->update(['webhook_subscribed_at' => $now]);
        $account->refresh();

        $this->assertInstanceOf(Carbon::class, $account->webhook_subscribed_at);
        $this->assertTrue($account->isWebhookSubscribed());
        $this->assertSame($now->toIso8601String(), $account->webhook_subscribed_at->toIso8601String());
    }
}

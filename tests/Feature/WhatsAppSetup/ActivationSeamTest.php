<?php

declare(strict_types=1);

namespace Tests\Feature\WhatsAppSetup;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Filament\Admin\Pages\WhatsAppSetup;
use App\Filament\Admin\WhatsAppSetup\Actions\ClaimWelcomeCreditsAction;
use App\Jobs\ImportDefaultWhatsAppTemplatesJob;
use App\Jobs\ImportWhatsAppTemplatesJob;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Twilio\TwilioContext;
use App\Services\Twilio\TwilioPhoneService;
use App\Services\WhatsAppBillingService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;
use Throwable;
use Twilio\Rest\Client;

class ActivationSeamTest extends WhatsAppSetupTestCase
{
    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsGymOwner();

        $tenant = Filament::getTenant();
        assert($tenant instanceof Gym);
        $this->gym = $tenant;
    }

    protected function tearDown(): void
    {
        try {
            Filament::setTenant(null);
        } catch (Throwable) {
        }

        Mockery::close();
        parent::tearDown();
    }

    #[Test]
    public function welcome_credits_activation_dispatches_the_default_template_import(): void
    {
        Queue::fake();

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACtest123',
            'twilio_auth_token' => 'test_token',
            'waba_id' => 'WABA123',
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ]);

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $this->gym->id,
            'total_credits' => 50,
            'used_credits' => 0,
            'remaining_credits' => 50,
            'welcome_credits_claimed' => true,
        ]);

        $billingMock = Mockery::mock(WhatsAppBillingService::class);
        $billingMock->shouldReceive('addWelcomeCredits')
            ->once()
            ->with($this->gym->id);
        $this->app->instance(WhatsAppBillingService::class, $billingMock);

        $component = Livewire::actingAs(auth()->user())->test(WhatsAppSetup::class);
        $page = $component->instance();
        $page->whatsappAccount = $account;

        (new ClaimWelcomeCreditsAction($page))();

        $account->refresh();
        $this->assertSame(WhatsAppAccountStatusEnum::ACTIVE, $account->status);
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $account->verification_status);
        Queue::assertPushed(ImportDefaultWhatsAppTemplatesJob::class, function (ImportDefaultWhatsAppTemplatesJob $job) use ($account): bool {
            return $job->gymId === $account->gym_id;
        });
        Queue::assertNotPushed(ImportWhatsAppTemplatesJob::class);
    }

    #[Test]
    public function twilio_number_purchase_activation_dispatches_the_default_template_import(): void
    {
        Queue::fake();

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACtest123',
            'twilio_auth_token' => 'test_token',
            'waba_id' => 'WABA123',
            'messaging_service_sid' => 'MS123',
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ]);

        $subClient = Mockery::mock(Client::class);
        $incomingPhoneNumbers = Mockery::mock();
        $subClient->incomingPhoneNumbers = $incomingPhoneNumbers;
        $incomingPhoneNumbers->shouldReceive('read')->andReturn([]);
        $incomingPhoneNumbers->shouldReceive('create')->andReturn((object) [
            'sid' => 'PN123',
            'phoneNumber' => '+14155551234',
            'isoCountry' => 'US',
            'friendlyName' => 'Test Number',
            'price' => '1.00',
        ]);

        $messaging = Mockery::mock();
        $subClient->messaging = $messaging;
        $v1 = Mockery::mock();
        $messaging->v1 = $v1;
        $service = Mockery::mock();
        $v1->shouldReceive('services')->with('MS123')->andReturn($service);
        $phoneNumbers = Mockery::mock();
        $service->phoneNumbers = $phoneNumbers;
        $phoneNumbers->shouldReceive('create')->with('PN123');

        $v2 = Mockery::mock();
        $messaging->v2 = $v2;
        $channelsSenders = Mockery::mock();
        $v2->channelsSenders = $channelsSenders;
        $channelsSenders->shouldReceive('create')->andReturn((object) ['sid' => 'CN123']);

        $context = Mockery::mock(TwilioContext::class);
        $context->shouldReceive('getAccountOrFail')->andReturn($account);
        $context->shouldReceive('getClientForAccount')->with($account)->andReturn($subClient);

        $result = (new TwilioPhoneService($context))->purchaseNumber($this->gym->id, '+14155551234');

        $this->assertTrue($result['success']);
        $account->refresh();
        $this->assertSame(WhatsAppAccountStatusEnum::ACTIVE, $account->status);
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $account->verification_status);
        Queue::assertPushed(ImportDefaultWhatsAppTemplatesJob::class, function (ImportDefaultWhatsAppTemplatesJob $job) use ($account): bool {
            return $job->gymId === $account->gym_id;
        });
        Queue::assertNotPushed(ImportWhatsAppTemplatesJob::class);
    }

    #[Test]
    public function twilio_number_verification_activation_dispatches_the_default_template_import(): void
    {
        Queue::fake();

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACtest123',
            'twilio_auth_token' => 'test_token',
            'waba_id' => 'WABA123',
            'messaging_service_sid' => 'MS123',
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'phone_number' => '+14155551234',
            'channel_sender_sid' => 'CN123',
            'country_code' => 'US',
            'status' => 'purchased',
        ]);

        $subClient = Mockery::mock(Client::class);
        $messaging = Mockery::mock();
        $subClient->messaging = $messaging;
        $v2 = Mockery::mock();
        $messaging->v2 = $v2;
        $sender = Mockery::mock();
        $v2->shouldReceive('channelsSenders')->with('CN123')->andReturn($sender);
        $sender->shouldReceive('update')->once();

        $context = Mockery::mock(TwilioContext::class);
        $context->shouldReceive('getAccountOrFail')->andReturn($account);
        $context->shouldReceive('getClientForAccount')->with($account)->andReturn($subClient);

        $result = (new TwilioPhoneService($context))->verifyOwnNumber($this->gym->id, 'CN123', '123456');

        $this->assertTrue($result['success']);
        $account->refresh();
        $this->assertSame(WhatsAppAccountStatusEnum::ACTIVE, $account->status);
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $account->verification_status);
        Queue::assertPushed(ImportDefaultWhatsAppTemplatesJob::class, function (ImportDefaultWhatsAppTemplatesJob $job) use ($account): bool {
            return $job->gymId === $account->gym_id;
        });
        Queue::assertNotPushed(ImportWhatsAppTemplatesJob::class);
    }
}

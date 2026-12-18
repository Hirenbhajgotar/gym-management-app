<?php

declare(strict_types=1);

namespace Tests\Feature\WhatsAppSetup;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppBillingModeEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Filament\Admin\Pages\WhatsApp\PurchaseCredits;
use App\Filament\Admin\Pages\WhatsAppSetup;
use App\Filament\Admin\WhatsAppSetup\Schemas\SetupWizardSchema;
use App\Models\Gym;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppPhoneNumber;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;
use Throwable;

/**
 * Setup readiness and billing-mode-aware welcome credits for WABA gyms.
 */
class SetupReadinessTest extends WhatsAppSetupTestCase
{
    protected User $user;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsGymOwner();
        $tenant = Filament::getTenant();
        assert($tenant instanceof Gym);
        $this->gym = $tenant;
    }

    protected function tearDown(): void
    {
        try {
            Filament::setTenant(null);
        } catch (Throwable) {
            // ignore
        }

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createActiveWabaAccount(array $overrides = []): WhatsAppAccount
    {
        $account = WhatsAppAccount::query()->create(array_merge([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => 'WABA123',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP,
        ], $overrides));

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'phone_number' => '+14155551234',
            'waba_phone_number_id' => '123456789012345',
            'country_code' => 'US',
        ]);

        return $account;
    }

    private function createGymTemplate(): void
    {
        WhatsAppTemplate::query()->create([
            'gym_id' => $this->gym->id,
            'name' => 'welcome_template',
            'display_name' => 'Welcome Template',
            'body' => 'Hello',
            'category' => 'utility',
            'status' => 'approved',
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    private function markWelcomeCreditsClaimed(): void
    {
        WhatsAppMessageCredit::query()->create([
            'gym_id' => $this->gym->id,
            'total_credits' => 50,
            'used_credits' => 0,
            'remaining_credits' => 50,
            'welcome_credits_claimed' => true,
        ]);
    }

    #[Test]
    public function an_active_waba_account_and_phone_do_not_finish_setup_while_templates_remain(): void
    {
        $this->createActiveWabaAccount();

        /** @var Testable $setupPage */
        $setupPage = Livewire::actingAs($this->user)->test(WhatsAppSetup::class);

        $setupPage->assertSet('viewState', 'setup');
        $setupPage->assertSee('Templates');
    }

    #[Test]
    public function a_pay_via_app_gym_claims_fifty_welcome_credits_to_finish_setup(): void
    {
        $this->createActiveWabaAccount(['billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP]);
        $this->createGymTemplate();

        /** @var Testable $setupPage */
        $setupPage = Livewire::actingAs($this->user)->test(WhatsAppSetup::class);

        $setupPage->assertSet('viewState', 'setup');
        $setupPage->assertSet('setupStep', SetupWizardSchema::WABA_WELCOME_CREDITS_STEP);
        $setupPage->assertSee('50 Free Welcome Credits');

        $setupPage->call('claimWelcomeCreditsAction');

        $setupPage->assertSet('welcomeCreditsClaimed', true);
        $setupPage->assertSet('viewState', 'active');

        $credit = WhatsAppMessageCredit::query()->where('gym_id', $this->gym->id)->first();

        $this->assertNotNull($credit);
        $this->assertSame(50, $credit->total_credits);
        $this->assertSame(50, $credit->remaining_credits);
        $this->assertTrue($credit->welcome_credits_claimed);
    }

    #[Test]
    public function a_self_managed_gym_does_not_see_the_welcome_credits_step(): void
    {
        $this->createActiveWabaAccount(['billing_mode' => WhatsAppBillingModeEnum::SELF_MANAGED]);

        /** @var Testable $setupPage */
        $setupPage = Livewire::actingAs($this->user)->test(WhatsAppSetup::class);

        $setupPage->assertSet('viewState', 'setup');
        $setupPage->assertSee('Templates');
        $setupPage->assertDontSee('Welcome Credits');
        $setupPage->assertDontSee('Claim Welcome Credits');
    }

    #[Test]
    public function a_self_managed_gym_finishes_setup_without_welcome_credits(): void
    {
        $this->createActiveWabaAccount(['billing_mode' => WhatsAppBillingModeEnum::SELF_MANAGED]);
        $this->createGymTemplate();

        /** @var Testable $setupPage */
        $setupPage = Livewire::actingAs($this->user)->test(WhatsAppSetup::class);

        $setupPage->assertSet('viewState', 'active');
        $this->assertDatabaseMissing('whatsapp_message_credits', [
            'gym_id' => $this->gym->id,
            'welcome_credits_claimed' => true,
        ]);
    }

    #[Test]
    public function a_self_managed_gym_cannot_claim_welcome_credits_when_the_action_is_invoked(): void
    {
        $account = $this->createActiveWabaAccount([
            'billing_mode' => WhatsAppBillingModeEnum::SELF_MANAGED,
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ]);
        $this->createGymTemplate();

        /** @var Testable $setupPage */
        $setupPage = Livewire::actingAs($this->user)->test(WhatsAppSetup::class);
        $setupPage->call('claimWelcomeCreditsAction');

        $this->assertDatabaseMissing('whatsapp_message_credits', [
            'gym_id' => $this->gym->id,
        ]);

        $account->refresh();
        $this->assertSame(WhatsAppAccountStatusEnum::PENDING, $account->status);
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::PENDING, $account->verification_status);

        $setupPage->assertSet('welcomeCreditsClaimed', false);
        $setupPage->assertSet('viewState', 'setup');
    }

    #[Test]
    public function a_self_managed_gym_cannot_claim_welcome_credits_after_setup(): void
    {
        $this->createActiveWabaAccount(['billing_mode' => WhatsAppBillingModeEnum::SELF_MANAGED]);
        $this->createGymTemplate();

        /** @var Testable $page */
        $page = Livewire::actingAs($this->user)->test(PurchaseCredits::class);

        $page->assertDontSee('Claim Free Credits');
        $page->call('claimWelcomeCredits');

        $this->assertDatabaseMissing('whatsapp_message_credits', [
            'gym_id' => $this->gym->id,
        ]);
    }
}

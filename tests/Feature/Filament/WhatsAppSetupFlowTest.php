<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppBillingModeEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Filament\Admin\Pages\WhatsAppSetup;
use App\Filament\Admin\WhatsAppSetup\Schemas\SetupWizardSchema;
use App\Models\Gym;
use App\Models\User;
use App\Models\WabaSetupSession;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;
use Throwable;

/**
 * Current setup wizard flow: every entry state, step landing, and the public
 * bridge methods that replace the removed legacy actions.
 */
class WhatsAppSetupFlowTest extends WhatsAppSetupTestCase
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
    private function createAccount(array $overrides = []): WhatsAppAccount
    {
        return WhatsAppAccount::query()->create(array_merge([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ], $overrides));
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

    private function createPhone(WhatsAppAccount $account): void
    {
        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'phone_number' => '+14155551234',
            'phone_number_sid' => 'PNtest123',
            'country_code' => 'US',
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function mountWithQuery(array $query = []): Testable
    {
        Livewire::actingAs($this->user);

        return Testable::create(WhatsAppSetup::class, [], $query);
    }

    #[Test]
    public function it_starts_on_onboarding_when_the_gym_has_no_whatsapp_account(): void
    {
        $page = $this->mountWithQuery();

        $page->assertSet('viewState', 'onboarding')
            ->assertSet('setupStep', 1)
            ->assertSee('Welcome to WhatsApp Business')
            ->assertSee('Start Setup');
    }

    #[Test]
    public function start_setup_action_opens_the_wizard_for_a_new_gym(): void
    {
        $page = $this->mountWithQuery();
        $page->call('startSetupAction');

        $page->assertSet('viewState', 'setup')->assertSet('setupStep', 1);
    }

    #[Test]
    public function start_setup_action_redirects_an_existing_gym_to_its_resumed_step(): void
    {
        $this->createAccount([
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'twilio_account_sid' => 'ACtest123',
        ]);

        $page = $this->mountWithQuery();
        $page->call('startSetupAction');

        $page->assertRedirect();
    }

    #[Test]
    public function a_pending_account_lands_on_the_setup_wizard(): void
    {
        $this->createAccount();

        $page = $this->mountWithQuery();

        $page->assertSet('viewState', 'setup');
    }

    #[Test]
    public function an_active_twilio_account_with_a_phone_is_ready(): void
    {
        $account = $this->createAccount([
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);
        $this->createPhone($account);

        $page = $this->mountWithQuery();

        $page->assertSet('viewState', 'active')
            ->assertSee('WhatsApp Business Status')
            ->assertSee('Active');
    }

    #[Test]
    public function an_active_account_without_a_phone_reports_an_error(): void
    {
        $this->createAccount([
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        $page = $this->mountWithQuery();

        $page->assertSet('viewState', 'error')->assertSee('Setup Incomplete');
    }

    #[Test]
    public function a_restricted_waba_reports_an_account_issue(): void
    {
        $this->createAccount([
            'provider_type' => WhatsAppProviderTypeEnum::WABA->value,
            'status' => WhatsAppAccountStatusEnum::RESTRICTED,
        ]);

        $page = $this->mountWithQuery();

        $page->assertSet('viewState', 'account_issue');
    }

    #[Test]
    public function a_waba_without_a_waba_id_starts_at_the_account_step(): void
    {
        $this->createAccount(['provider_type' => WhatsAppProviderTypeEnum::WABA->value]);

        $page = $this->mountWithQuery();

        $page->assertSet('viewState', 'setup');
        $this->assertSame(SetupWizardSchema::WABA_ACCOUNT_STEP, $page->get('setupStep'));
    }

    #[Test]
    public function a_twilio_account_missing_a_phone_starts_at_the_phone_step(): void
    {
        $this->createAccount([
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'twilio_account_sid' => 'ACtest123',
        ]);

        $page = $this->mountWithQuery();

        $this->assertSame(3, $page->get('setupStep'));
    }

    #[Test]
    public function a_waba_account_without_a_billing_mode_lands_on_the_billing_step(): void
    {
        $account = $this->createAccount([
            'provider_type' => WhatsAppProviderTypeEnum::WABA->value,
            'waba_id' => '123456789012345',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'billing_mode' => null,
        ]);
        $this->createPhone($account);

        $page = $this->mountWithQuery();

        $page->assertSet('viewState', 'setup')
            ->assertSet('setupStep', SetupWizardSchema::WABA_BILLING_MODE_STEP)
            ->assertFormFieldExists('billing_mode');
    }

    #[Test]
    public function an_active_waba_can_land_on_the_account_step_and_see_connection_fields(): void
    {
        $account = $this->createAccount([
            'provider_type' => WhatsAppProviderTypeEnum::WABA->value,
            'waba_id' => '123456789012345',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'billing_mode' => WhatsAppBillingModeEnum::SELF_MANAGED,
        ]);
        $this->createPhone($account);

        $page = $this->mountWithQuery(['setup_step' => 'whats-app-business']);

        $page->assertSet('viewState', 'setup')
            ->assertSet('setupStep', SetupWizardSchema::WABA_ACCOUNT_STEP)
            ->assertFormFieldExists('waba_connection_method');
    }

    #[Test]
    public function the_twilio_phone_step_exposes_the_phone_source_field(): void
    {
        $this->createAccount(['twilio_account_sid' => 'ACtest123']);

        $page = $this->mountWithQuery();

        $page->assertSet('setupStep', 3)->assertFormFieldExists('search_country');
    }

    #[Test]
    public function the_twilio_templates_step_appears_after_a_phone_is_linked(): void
    {
        $account = $this->createAccount(['twilio_account_sid' => 'ACtest123']);
        $this->createPhone($account);

        $page = $this->mountWithQuery();

        $page->assertSet('setupStep', SetupWizardSchema::TWILIO_TEMPLATES_STEP)->assertSee('Templates');
    }

    #[Test]
    public function the_twilio_welcome_credits_step_appears_after_templates_exist(): void
    {
        $account = $this->createAccount(['twilio_account_sid' => 'ACtest123']);
        $this->createPhone($account);
        $this->createGymTemplate();

        $page = $this->mountWithQuery();

        $page->assertSet('setupStep', SetupWizardSchema::TWILIO_WELCOME_CREDITS_STEP)
            ->assertSee('50 Free Welcome Credits');
    }

    #[Test]
    public function it_initializes_form_data_from_the_gym_and_owner(): void
    {
        $page = $this->mountWithQuery();

        $page->assertSet('data.business_name', 'FitZone Gym')
            ->assertSet('data.business_email', $this->user->email)
            ->assertSet('data.provider_type', WhatsAppProviderTypeEnum::WABA->value)
            ->assertSet('data.billing_mode', WhatsAppBillingModeEnum::PAY_VIA_APP->value);
    }

    #[Test]
    public function refresh_wizard_reads_the_selected_provider_from_form_data(): void
    {
        $page = $this->mountWithQuery();
        $page->set('data.provider_type', WhatsAppProviderTypeEnum::TWILIO->value);

        $page->call('refreshWizard');

        $page->assertSet('selectedProvider', WhatsAppProviderTypeEnum::TWILIO->value);
    }

    #[Test]
    public function an_explicit_setup_step_lands_a_twilio_account_on_that_step(): void
    {
        $this->createAccount([
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'twilio_account_sid' => 'ACtest123',
        ]);

        $page = $this->mountWithQuery(['setup_step' => 'phone-number']);

        $page->assertSet('viewState', 'setup')->assertSet('setupStep', 3);
    }

    #[Test]
    public function an_explicit_setup_step_without_an_account_lands_on_onboarding(): void
    {
        $page = $this->mountWithQuery(['setup_step' => '2']);

        $page->assertSet('viewState', 'onboarding')->assertSet('setupStep', 1);
    }

    #[Test]
    public function manual_waba_connect_validates_its_required_fields(): void
    {
        $page = $this->mountWithQuery();
        $page->set('data.waba_connection_method', 'manual_connect');
        $page->call('connectExistingWabaAction');

        $page->assertHasErrors('waba_id');
    }

    #[Test]
    public function it_rejects_an_expired_oauth_state(): void
    {
        $session = WabaSetupSession::createForGym($this->gym->id);
        $session->update(['expires_at' => now()->subHour()]);

        $response = $this->get(route('whatsapp.embedded-signup.callback', [
            'code' => 'test_code',
            'state' => $session->session_id,
        ]));

        $response->assertRedirect()->assertSessionHas('error', 'Invalid session data');
    }

    #[Test]
    public function it_rejects_an_oauth_state_from_another_tenant(): void
    {
        $otherGym = Gym::factory()->create();
        $session = WabaSetupSession::createForGym($otherGym->id);

        $this->session([
            'embedded_signup_tenant_id' => $this->gym->id,
            'embedded_signup_tenant_slug' => $this->gym->slug,
        ]);

        $response = $this->get(route('whatsapp.embedded-signup.callback', [
            'code' => 'test_code',
            'state' => $session->session_id,
        ]));

        $response->assertSessionHas('error', 'Invalid OAuth state');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Meta;

use App\Enums\TemplateCategoryEnum;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppPhoneNumberStatusEnum;
use App\Enums\WhatsAppPhoneNumberTypesEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Exceptions\BroadcastConnectionException;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppPhoneNumber;
use App\Models\WhatsAppTemplate;
use App\Services\Meta\MetaApiClient;
use App\Services\Meta\MetaContext;
use App\Services\Meta\MetaMessagingService;
use App\Services\WhatsApp\WhatsAppCreditService;
use Exception;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\Expectation;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class MetaMessagingServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;
    use ReusesMigratedTestDatabase;

    #[Test]
    public function it_sends_text_message_using_phone_number_id_endpoint_and_deducts_credits(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;
        $phoneNumberId = '1163624323508414';
        $wabaId = '1057724660050086';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => $wabaId,
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $gymId,
            'total_credits' => 100,
            'remaining_credits' => 100,
            'used_credits' => 0,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);

        /** @var Expectation $expectation */
        $expectation = $apiMock->shouldReceive('post');
        $expectation
            ->with("/{$phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => '+919876543210',
                'type' => 'text',
                'text' => [
                    'body' => 'Hello member!',
                ],
            ])
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'messages' => [
                        ['id' => 'wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTIz'],
                    ],
                ],
            ]);

        $credits = new WhatsAppCreditService($gymId);
        $service = new MetaMessagingService($context, $apiMock, $credits);

        $result = $service->sendMessage('+919876543210', 'Hello member!');

        $this->assertTrue($result['success']);
        $this->assertEquals('wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTIz', $result['message_id'] ?? null);

        $creditRecord = WhatsAppMessageCredit::query()->where('gym_id', $gymId)->first();
        $this->assertNotNull($creditRecord);
        $this->assertEquals(99, $creditRecord->remaining_credits);
    }

    #[Test]
    public function it_returns_error_when_whatsapp_account_is_not_configured(): void
    {
        $gym = Gym::factory()->create();
        $context = new MetaContext($gym->id);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $credits = new WhatsAppCreditService($gym->id);

        $service = new MetaMessagingService($context, $apiMock, $credits);
        $result = $service->sendMessage('+919876543210', 'Test message');

        $this->assertFalse($result['success']);
        $this->assertEquals('WhatsApp account not configured', $result['error'] ?? null);
    }

    #[Test]
    public function it_returns_error_when_phone_number_is_not_configured(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;

        WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $credits = new WhatsAppCreditService($gymId);

        $service = new MetaMessagingService($context, $apiMock, $credits);
        $result = $service->sendMessage('+919876543210', 'Test message');

        $this->assertFalse($result['success']);
        $this->assertEquals('Phone number not configured', $result['error'] ?? null);
    }

    #[Test]
    public function it_addresses_meta_by_the_provider_side_template_id_not_the_internal_name(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;
        $phoneNumberId = '1163624323508414';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'category' => TemplateCategoryEnum::UTILITY,
            'body' => 'Hello {{1}}, your payment of {{2}} is due.',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        // meta_template_id is deliberately not fillable, so a create() payload
        // carrying it is discarded silently. Assigning it directly is what makes
        // this fixture real — with it left null the send falls back to the
        // internal name and the assertion below would pass either way.
        $template->meta_template_id = '1234567890';
        $template->save();

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $gymId,
            'total_credits' => 50,
            'remaining_credits' => 50,
            'used_credits' => 0,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);

        /** @var Expectation $expectation */
        $expectation = $apiMock->shouldReceive('post');
        $expectation
            ->with("/{$phoneNumberId}/messages", Mockery::on(function (array $payload): bool {
                return data_get($payload, 'template.name') === '1234567890'
                    && data_get($payload, 'template.name') !== 'payment_reminder';
            }))
            ->once()
            ->andReturn([
                'success' => true,
                'data' => ['messages' => [['id' => 'wamid.TEMPLATE_MSG_ID']]],
            ]);

        $credits = new WhatsAppCreditService($gymId);
        $service = new MetaMessagingService($context, $apiMock, $credits);

        $result = $service->sendTemplateMessage('+919876543210', 'payment_reminder', ['John', '$50']);

        $this->assertTrue($result['success']);
    }

    #[Test]
    public function it_orders_body_parameters_by_placeholder_number_not_by_arrival(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;
        $phoneNumberId = '1163624323508414';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'category' => TemplateCategoryEnum::UTILITY,
            'body' => 'Hello {{1}}, your payment of {{2}} is due.',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $template->meta_template_id = '1234567890';
        $template->save();

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $gymId,
            'total_credits' => 50,
            'remaining_credits' => 50,
            'used_credits' => 0,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);

        /** @var Expectation $expectation */
        $expectation = $apiMock->shouldReceive('post');
        $expectation
            ->with("/{$phoneNumberId}/messages", Mockery::on(function (array $payload): bool {
                return array_column(
                    data_get($payload, 'template.components.0.parameters', []),
                    'text'
                ) === ['John', '$50'];
            }))
            ->once()
            ->andReturn([
                'success' => true,
                'data' => ['messages' => [['id' => 'wamid.TEMPLATE_MSG_ID']]],
            ]);

        $credits = new WhatsAppCreditService($gymId);
        $service = new MetaMessagingService($context, $apiMock, $credits);

        // Reversed, which is what a template whose placeholder JSON happened to be
        // written out of order produces. Meta substitutes these positionally, so
        // posting them reversed swaps the member's name and the amount and still
        // returns 200 — the gym is billed for a message that says the wrong thing.
        $result = $service->sendTemplateMessage('+919876543210', 'payment_reminder', [
            '2' => '$50',
            '1' => 'John',
        ]);

        $this->assertTrue($result['success']);
    }

    #[Test]
    public function it_refuses_a_template_with_no_meta_id_before_deducting_a_credit(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => '1163624323508414',
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        WhatsAppTemplate::query()->create([
            'gym_id' => $gymId,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'category' => TemplateCategoryEnum::UTILITY,
            'body' => 'Hello',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $credit = WhatsAppMessageCredit::query()->create([
            'gym_id' => $gymId,
            'total_credits' => 50,
            'remaining_credits' => 50,
            'used_credits' => 0,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldNotReceive('post');

        $service = new MetaMessagingService($context, $apiMock, new WhatsAppCreditService($gymId));
        $result = $service->sendTemplateMessage('+919876543210', 'payment_reminder');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('no Meta template id', (string) ($result['error'] ?? ''));
        $this->assertSame(50, $credit->refresh()->remaining_credits, 'No credit may be taken for a template that cannot be dispatched.');
    }

    /**
     * The regression test for the double refund. WhatsAppChannel::send() used to
     * refund on any exception while the provider had already refunded inside its
     * own failure path, so one rejected templated send credited the gym twice.
     * Driving the provider the way the channel does — and then again, since the
     * channel's own refund is what used to compound it — proves the balance now
     * moves exactly once per failed send.
     */
    #[Test]
    public function a_rejected_template_send_refunds_the_credit_exactly_once(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => '1163624323508414',
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'category' => TemplateCategoryEnum::UTILITY,
            'body' => 'Hello {{1}}',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $template->meta_template_id = '1234567890';
        $template->save();

        $credit = WhatsAppMessageCredit::query()->create([
            'gym_id' => $gymId,
            'total_credits' => 50,
            'remaining_credits' => 50,
            'used_credits' => 0,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('post')->once()->andReturn([
            'success' => false,
            'error' => 'Template does not exist',
        ]);

        $service = new MetaMessagingService($context, $apiMock, new WhatsAppCreditService($gymId));
        $result = $service->sendTemplateMessage('+919876543210', 'payment_reminder', ['John']);

        $this->assertFalse($result['success']);
        $this->assertSame(50, $credit->refresh()->remaining_credits, 'A failed send must cost nothing.');
    }

    /**
     * A connection failure used to deduct and then propagate with no refund, so
     * one outage cost three credits per member across the job's retry budget.
     */
    #[Test]
    public function a_connection_failure_refunds_the_credit(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => '1163624323508414',
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'category' => TemplateCategoryEnum::UTILITY,
            'body' => 'Hello {{1}}',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $template->meta_template_id = '1234567890';
        $template->save();

        $credit = WhatsAppMessageCredit::query()->create([
            'gym_id' => $gymId,
            'total_credits' => 50,
            'remaining_credits' => 50,
            'used_credits' => 0,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('post')->once()->andThrow(new BroadcastConnectionException('Connection timed out'));

        $service = new MetaMessagingService($context, $apiMock, new WhatsAppCreditService($gymId));

        try {
            $service->sendTemplateMessage('+919876543210', 'payment_reminder', ['John']);
            $this->fail('Expected the connection failure to propagate so the job can retry.');
        } catch (BroadcastConnectionException) {
            // Expected.
        }

        $this->assertSame(50, $credit->refresh()->remaining_credits);
    }

    /**
     * A gym whose balance cannot cover the send must not be credited back for a
     * deduction that never happened. WhatsAppChannel refunded on any exception, so
     * the "insufficient credits" throw used to hand the gym a credit.
     */
    #[Test]
    public function a_rejected_charge_is_not_refunded(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => '1163624323508414',
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $creditable = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'category' => TemplateCategoryEnum::UTILITY,
            'body' => 'Hello {{1}}',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $this->attachMetaTemplateId($creditable);

        $credit = WhatsAppMessageCredit::query()->create([
            'gym_id' => $gymId,
            'total_credits' => 50,
            'remaining_credits' => 0,
            'used_credits' => 50,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldNotReceive('post');

        $service = new MetaMessagingService($context, $apiMock, new WhatsAppCreditService($gymId));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Insufficient message credits');

        try {
            $service->sendTemplateMessage('+919876543210', 'payment_reminder', ['John']);
        } finally {
            $this->assertSame(0, $credit->refresh()->remaining_credits);
        }
    }

    #[Test]
    public function it_sends_template_message_successfully_using_phone_number_id_endpoint(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;
        $phoneNumberId = '1163624323508414';
        $wabaId = '1057724660050086';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => $wabaId,
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'category' => TemplateCategoryEnum::UTILITY,
            'body' => 'Hello {{1}}, your payment of {{2}} is due.',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $this->attachMetaTemplateId($template);

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $gymId,
            'total_credits' => 50,
            'remaining_credits' => 50,
            'used_credits' => 0,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);

        /** @var Expectation $expectation */
        $expectation = $apiMock->shouldReceive('post');
        $expectation
            ->with("/{$phoneNumberId}/messages", Mockery::on(function (array $payload) use ($template): bool {
                return $payload['messaging_product'] === 'whatsapp'
                    && $payload['to'] === '+919876543210'
                    && $payload['type'] === 'template'
                    && is_array($payload['template'] ?? null)
                    && ($payload['template']['name'] ?? null) === $template->meta_template_id;
            }))
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'messages' => [
                        ['id' => 'wamid.TEMPLATE_MSG_123'],
                    ],
                ],
            ]);

        $credits = new WhatsAppCreditService($gymId);
        $service = new MetaMessagingService($context, $apiMock, $credits);

        $result = $service->sendTemplateMessage('+919876543210', 'payment_reminder', ['John', '$50']);

        $this->assertTrue($result['success']);
        $this->assertEquals('wamid.TEMPLATE_MSG_123', $result['message_id'] ?? null);

        $template->refresh();
        $this->assertEquals(1, $template->usage_count);
    }

    #[Test]
    public function it_returns_error_when_template_is_not_approved_or_missing(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => '1163624323508414',
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $unapproved = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId,
            'name' => 'unapproved_template',
            'display_name' => 'Unapproved Template',
            'category' => TemplateCategoryEnum::UTILITY,
            'body' => 'Draft body',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
        ]);

        $this->attachMetaTemplateId($unapproved);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $credits = new WhatsAppCreditService($gymId);

        $service = new MetaMessagingService($context, $apiMock, $credits);
        $result = $service->sendTemplateMessage('+919876543210', 'unapproved_template');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('not found or not approved', ($result['error'] ?? ''));
    }

    #[Test]
    public function it_fetches_message_status_from_meta_message_history_successfully(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;
        $phoneNumberId = '1163624323508414';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $credits = new WhatsAppCreditService($gymId);

        $messageId = 'wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTIz';

        /** @var Expectation $expectation */
        $expectation = $apiMock->shouldReceive('get');
        $expectation
            ->with("/{$phoneNumberId}/message_history", [
                'message_id' => $messageId,
                'fields' => 'id,message_id,events{delivery_status,timestamp,error_description}',
                'limit' => 25,
            ])
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'message_id' => $messageId,
                            'events' => [
                                'data' => [
                                    [
                                        'delivery_status' => 'DELIVERED',
                                        'timestamp' => '1767225600',
                                        'error_description' => null,
                                    ],
                                    [
                                        'delivery_status' => 'SENT',
                                        'timestamp' => '1767225500',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        $service = new MetaMessagingService($context, $apiMock, $credits);
        $result = $service->getMessageStatus($messageId);

        $this->assertTrue($result['success']);
        $this->assertSame('delivered', $result['status'] ?? null);
        $this->assertSame('1767225600', $result['timestamp'] ?? null);
    }

    #[Test]
    public function it_returns_a_sanitized_failure_when_message_history_cannot_be_queried(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;
        $phoneNumberId = '1163624323508414';
        $messageId = 'wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTIz';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $credits = new WhatsAppCreditService($gymId);

        /** @var Expectation $expectation */
        $expectation = $apiMock->shouldReceive('get');
        $expectation
            ->with("/{$phoneNumberId}/message_history", Mockery::on(function (array $query) use ($messageId): bool {
                return ($query['message_id'] ?? null) === $messageId;
            }))
            ->once()
            ->andReturn([
                'success' => false,
                'status' => 400,
                'error' => "Unsupported request for {$messageId} from +919876543210",
            ]);

        $service = new MetaMessagingService($context, $apiMock, $credits);
        $result = $service->getMessageStatus($messageId);

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertIsString($result['error'] ?? null);
        $this->assertStringNotContainsString($messageId, (string) $result['error']);
        $this->assertStringNotContainsString('+919876543210', (string) $result['error']);
    }

    #[Test]
    public function it_normalizes_error_to_failed_and_masks_the_failed_event_description(): void
    {
        $phoneNumberId = '1163624323508414';
        $messageId = 'wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTIz';
        $recipientPhone = '+919876543210';

        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('get')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'message_id' => $messageId,
                            'events' => [
                                'data' => [
                                    [
                                        'delivery_status' => 'ERROR',
                                        'timestamp' => '1767225600',
                                        'error_description' => "Delivery failed for {$messageId} to {$recipientPhone}",
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        $service = $this->metaServiceWithMessageHistoryPhoneNumber($apiMock, $phoneNumberId);
        $result = $service->getMessageStatus($messageId);

        $this->assertTrue($result['success']);
        $this->assertSame('failed', $result['status'] ?? null);
        $this->assertSame('1767225600', $result['timestamp'] ?? null);
        $this->assertIsString($result['error_message'] ?? null);
        $this->assertStringNotContainsString($messageId, (string) $result['error_message']);
        $this->assertStringNotContainsString($recipientPhone, (string) $result['error_message']);
        $this->assertStringContainsString('[PII_MASKED]', (string) $result['error_message']);
        $this->assertStringContainsString('[PHONE_MASKED]', (string) $result['error_message']);
    }

    #[Test]
    public function it_breaks_equal_timestamp_ties_in_favour_of_the_later_event(): void
    {
        $messageId = 'wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTly';

        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('get')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'message_id' => $messageId,
                            'events' => [
                                'data' => [
                                    ['delivery_status' => 'SENT', 'timestamp' => '1767225600'],
                                    ['delivery_status' => 'DELIVERED', 'timestamp' => '1767225600'],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        $service = $this->metaServiceWithMessageHistoryPhoneNumber($apiMock);
        $result = $service->getMessageStatus($messageId);

        $this->assertTrue($result['success']);
        $this->assertSame('delivered', $result['status'] ?? null);
    }

    #[Test]
    public function it_accepts_iso_event_timestamps_when_selecting_the_latest_event(): void
    {
        $messageId = 'wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTIz';

        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('get')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'message_id' => $messageId,
                            'events' => [
                                'data' => [
                                    ['delivery_status' => 'DELIVERED', 'timestamp' => '2026-12-20T10:15:30+00:00'],
                                    ['delivery_status' => 'SENT', 'timestamp' => '2026-12-20T10:14:30+00:00'],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        $service = $this->metaServiceWithMessageHistoryPhoneNumber($apiMock);
        $result = $service->getMessageStatus($messageId);

        $this->assertTrue($result['success']);
        $this->assertSame('delivered', $result['status'] ?? null);
        $this->assertSame('2026-12-20T10:15:30+00:00', $result['timestamp'] ?? null);
    }

    #[Test]
    public function it_skips_message_history_entries_for_other_message_ids(): void
    {
        $messageId = 'wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTIz';

        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('get')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'message_id' => $messageId,
                            'events' => [
                                'data' => [
                                    ['delivery_status' => 'SENT', 'timestamp' => '1767225500'],
                                ],
                            ],
                        ],
                        [
                            'message_id' => 'wamid.some-other-message',
                            'events' => [
                                'data' => [
                                    ['delivery_status' => 'DELIVERED', 'timestamp' => '1767225600'],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        $service = $this->metaServiceWithMessageHistoryPhoneNumber($apiMock);
        $result = $service->getMessageStatus($messageId);

        $this->assertTrue($result['success']);
        $this->assertSame('sent', $result['status'] ?? null);
        $this->assertSame('1767225500', $result['timestamp'] ?? null);
    }

    #[Test]
    public function it_returns_not_found_when_no_message_history_entry_matches(): void
    {
        $messageId = 'wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTIz';

        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('get')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'message_id' => 'wamid.some-other-message',
                            'events' => [
                                'data' => [
                                    ['delivery_status' => 'DELIVERED', 'timestamp' => '1767225600'],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        $service = $this->metaServiceWithMessageHistoryPhoneNumber($apiMock);
        $result = $service->getMessageStatus($messageId);

        $this->assertFalse($result['success']);
        $this->assertSame(404, $result['status'] ?? null);
        $this->assertSame('Message not found in Meta message history', $result['error'] ?? null);
    }

    #[Test]
    public function it_returns_a_blank_status_when_a_matching_entry_has_no_usable_delivery_status(): void
    {
        $messageId = 'wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTIz';

        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('get')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'message_id' => $messageId,
                            'events' => [
                                'data' => [
                                    ['delivery_status' => '   ', 'timestamp' => '1767225600'],
                                    ['timestamp' => '1767225600'],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        $service = $this->metaServiceWithMessageHistoryPhoneNumber($apiMock);
        $result = $service->getMessageStatus($messageId);

        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('status', $result);
        $this->assertSame('', $result['status']);
        $this->assertArrayNotHasKey('error', $result);
    }

    #[Test]
    public function it_treats_non_positive_numeric_event_timestamps_as_missing(): void
    {
        $messageId = 'wamid.HBgLOTE5ODc2NTQzMjEwFQIAERgSQTIz';

        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('get')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'message_id' => $messageId,
                            'events' => [
                                'data' => [
                                    ['delivery_status' => 'DELIVERED', 'timestamp' => '-100'],
                                    ['delivery_status' => 'SENT'],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);

        $service = $this->metaServiceWithMessageHistoryPhoneNumber($apiMock);
        $result = $service->getMessageStatus($messageId);

        $this->assertTrue($result['success']);
        $this->assertSame('sent', $result['status'] ?? null);
    }

    #[Test]
    public function it_preserves_bare_en_language_code_on_send_template_message(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;
        $phoneNumberId = '1163624323508414';
        $wabaId = '1057724660050086';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => $wabaId,
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $twilioSynced = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId,
            'name' => 'twilio_synced_template',
            'display_name' => 'Twilio Synced Template',
            'category' => TemplateCategoryEnum::UTILITY,
            'body' => 'Hello member!',
            'language' => 'en', // Bare Twilio language code
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $this->attachMetaTemplateId($twilioSynced);

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $gymId,
            'total_credits' => 10,
            'remaining_credits' => 10,
            'used_credits' => 0,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);

        /** @var Expectation $expectation */
        $expectation = $apiMock->shouldReceive('post');
        $expectation
            ->with("/{$phoneNumberId}/messages", Mockery::on(function (array $payload) {
                // Meta treats 'en' and 'en_US' as distinct approved template
                // languages; preserving the stored code avoids 132001 failures.
                return data_get($payload, 'template.language.code') === 'en';
            }))
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'messages' => [['id' => 'wamid.MSG_NORM_1']],
                ],
            ]);

        $credits = new WhatsAppCreditService($gymId);
        $service = new MetaMessagingService($context, $apiMock, $credits);

        $result = $service->sendTemplateMessage('+919876543210', 'twilio_synced_template');

        $this->assertTrue($result['success']);
    }

    #[Test]
    public function it_preserves_explicit_meta_full_locale_on_send_template_message(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;
        $phoneNumberId = '1163624323508414';
        $wabaId = '1057724660050086';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => $wabaId,
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $spanish = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId,
            'name' => 'spanish_template',
            'display_name' => 'Spanish Template',
            'category' => TemplateCategoryEnum::UTILITY,
            'body' => 'Hola miembro!',
            'language' => 'es_ES',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $this->attachMetaTemplateId($spanish);

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $gymId,
            'total_credits' => 10,
            'remaining_credits' => 10,
            'used_credits' => 0,
        ]);

        $context = new MetaContext($gymId);
        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);

        /** @var Expectation $expectation */
        $expectation = $apiMock->shouldReceive('post');
        $expectation
            ->with("/{$phoneNumberId}/messages", Mockery::on(function (array $payload) {
                return data_get($payload, 'template.language.code') === 'es_ES';
            }))
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'messages' => [['id' => 'wamid.MSG_NORM_2']],
                ],
            ]);

        $credits = new WhatsAppCreditService($gymId);
        $service = new MetaMessagingService($context, $apiMock, $credits);

        $result = $service->sendTemplateMessage('+919876543210', 'spanish_template');

        $this->assertTrue($result['success']);
    }

    private function metaServiceWithMessageHistoryPhoneNumber(
        MetaApiClient $apiMock,
        string $phoneNumberId = '1163624323508414',
    ): MetaMessagingService {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => '1057724660050086',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        $context = new MetaContext($gymId);
        $credits = new WhatsAppCreditService($gymId);

        return new MetaMessagingService($context, $apiMock, $credits);
    }

    /**
     * meta_template_id is not fillable, so passing it to create() is silently
     * discarded and every fixture that did so resolved with a null identifier.
     * The send then fell back to the internal name column, which is why those
     * tests passed while asserting the wrong payload.
     */
    private function attachMetaTemplateId(WhatsAppTemplate $template): WhatsAppTemplate
    {
        $template->meta_template_id = '1234567890';
        $template->save();

        return $template->refresh();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\WhatsAppAccount;
use App\Services\OtpService;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class OtpServiceTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function otp_requirement_is_off_when_the_setting_is_missing(): void
    {
        $gym = Gym::factory()->create();

        $this->assertFalse((new OtpService())->isOtpEnabled($gym));
    }

    #[Test]
    public function otp_requirement_follows_its_own_setting(): void
    {
        $gym = Gym::factory()->create();

        $this->setSetting($gym, 'qr_checkin_otp_enabled', true);
        $this->assertTrue((new OtpService())->isOtpEnabled($gym));

        $this->setSetting($gym, 'qr_checkin_otp_enabled', false);
        $this->assertFalse((new OtpService())->isOtpEnabled($gym));
    }

    #[Test]
    public function whatsapp_notifications_master_off_does_not_disable_otp_requirement(): void
    {
        $gym = Gym::factory()->create();
        $this->createActiveVerifiedAccount($gym);
        $this->setSetting($gym, 'qr_checkin_otp_enabled', true);
        $this->setSetting($gym, 'whatsapp_notifications', false);
        $this->setSetting($gym, 'email_notifications', false);

        $otpService = new OtpService();

        $this->assertTrue($otpService->isOtpEnabled($gym));
        $this->assertTrue($otpService->canSendOtp($gym));
    }

    #[Test]
    public function otp_requirement_off_keeps_otp_unavailable_even_with_whatsapp_master_on(): void
    {
        $gym = Gym::factory()->create();
        $this->createActiveVerifiedAccount($gym);
        $this->setSetting($gym, 'qr_checkin_otp_enabled', false);
        $this->setSetting($gym, 'whatsapp_notifications', true);

        $this->assertFalse((new OtpService())->canSendOtp($gym));
    }

    #[Test]
    public function can_send_otp_still_requires_an_active_verified_whatsapp_account(): void
    {
        $gym = Gym::factory()->create();
        $this->setSetting($gym, 'qr_checkin_otp_enabled', true);

        WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'twilio_account_sid' => 'AC' . fake()->unique()->numerify('######################'),
            'twilio_auth_token' => 'token',
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED,
        ]);

        $this->assertFalse((new OtpService())->canSendOtp($gym));
    }

    private function createActiveVerifiedAccount(Gym $gym): WhatsAppAccount
    {
        return WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'twilio_account_sid' => 'AC' . fake()->unique()->numerify('######################'),
            'twilio_auth_token' => 'token',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);
    }

    private function setSetting(Gym $gym, string $key, bool $value): void
    {
        GymSetting::query()->updateOrCreate(
            ['gym_id' => $gym->id, 'key' => $key],
            ['value' => $value, 'type' => 'boolean'],
        );
    }
}

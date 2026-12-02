<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Biometrics\Services\StaffBiometricEnrollmentService;
use App\Biometrics\Support\StaffCredentialPolicy;
use App\Mail\BiometricConsentMail;
use App\Models\Gym;
use App\Models\User;
use App\Providers\WhatsAppProviderFactory;
use App\Services\Biometric\BiometricConsentTemplateResolver;
use App\Services\Biometric\BiometricConsentUrlFactory;
use App\Services\NotificationChannelResolver;
use App\Services\WhatsAppVariableResolver;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Delivers a signed consent link to a staff member (manager, receptionist or
 * trainer). The subject must still click the link and give consent themselves.
 */
class SendStaffBiometricConsentNotificationJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly User $staff,
        public readonly Gym $gym,
        public readonly bool $sendEmail = true,
        public readonly bool $sendWhatsApp = false,
    ) {
        $this->onQueue(config()->string('queue.notifications_queue', 'notifications'));
    }

    public function uniqueId(): string
    {
        return 'staff_biometric_consent_request_' . $this->staff->id . '_' . today()->toDateString();
    }

    public function uniqueFor(): int
    {
        return 3600;
    }

    public function handle(WhatsAppVariableResolver $variableResolver): void
    {
        /** @var StaffBiometricEnrollmentService $service */
        $service = app(StaffBiometricEnrollmentService::class);

        if (! StaffCredentialPolicy::isStaffAt($this->staff, $this->gym->id)
            || $service->hasActiveConsent($this->staff, $this->gym->id)) {
            return;
        }

        $consentUrl = BiometricConsentUrlFactory::makeForStaff($this->staff, $this->gym);

        if ($this->sendEmail && filled($this->staff->email)) {
            Mail::to($this->staff->email)->send(new BiometricConsentMail(
                gymMember: $this->staff, // the mail view only needs name + gym
                consentUrl: $consentUrl,
            ));
        }

        if ($this->sendWhatsApp && $this->canSendWhatsApp()) {
            $this->deliverWhatsApp($consentUrl, $variableResolver);
        }
    }

    private function canSendWhatsApp(): bool
    {
        if ((bool) config('services.twilio.use_sandbox', false)) {
            return true;
        }

        return filled($this->staff->phone)
            && NotificationChannelResolver::canSendBiometricConsentViaWhatsApp($this->gym);
    }

    private function deliverWhatsApp(string $consentUrl, WhatsAppVariableResolver $variableResolver): void
    {
        $isSandbox = (bool) config('services.twilio.use_sandbox', false);
        $recipient = $isSandbox
            ? config()->string('services.twilio.sandbox_number', '+15557626186')
            : $this->staff->phone;

        if (blank($recipient)) {
            return;
        }

        $template = BiometricConsentTemplateResolver::resolve($this->gym->id);
        $provider = WhatsAppProviderFactory::create($this->gym->id);

        if ($template && ! $isSandbox) {
            $variables = $variableResolver->resolve($template, [
                'member' => $this->staff,
                'consent_url' => $consentUrl,
            ]);
            $provider->sendTemplateMessage($recipient, $template->name, $variables);
        } else {
            $provider->sendMessage(
                $recipient,
                "Please give your biometric consent for {$this->gym->name}: {$consentUrl}"
            );
        }

        Log::info('Staff biometric consent WhatsApp dispatched', [
            'staff_id' => $this->staff->id,
            'gym_id' => $this->gym->id,
        ]);
    }
}

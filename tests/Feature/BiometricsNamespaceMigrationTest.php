<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BiometricsNamespaceMigrationTest extends TestCase
{
    /**
     * @return array<int, array{int, string}>
     */
    public static function migratedClassProvider(): array
    {
        $classes = [
            'App\Support\Biometrics\BiometricProviderRegistry',
            'App\Contracts\Biometrics\BiometricProvider',
            'App\Contracts\Biometrics\HostResolverInterface',
            'App\DTOs\Biometrics\AdmsEventResult',
            'App\DTOs\Biometrics\AttendanceCheckInData',
            'App\DTOs\Biometrics\AttendanceCheckInResult',
            'App\DTOs\Biometrics\BiometricReceiptExecutionResult',
            'App\DTOs\Biometrics\BiometricSample',
            'App\DTOs\Biometrics\CheckInResult',
            'App\DTOs\Biometrics\DoorControlResult',
            'App\DTOs\Biometrics\GuardResult',
            'App\DTOs\Biometrics\TemplateRef',
            'App\DTOs\Biometrics\VerificationResult',
            'App\Exceptions\Biometrics\BiometricConsentRequiredException',
            'App\Exceptions\Biometrics\MemberArchivedException',
            'App\Providers\Biometrics\AzureFaceProvider',
            'App\Providers\Biometrics\BioIDProvider',
            'App\Providers\Biometrics\CustomApiProvider',
            'App\Providers\Biometrics\LocalModelProvider',
            'App\Providers\Biometrics\RekognitionProvider',
            'App\Services\Biometrics\AdmsDeviceAuthenticator',
            'App\Services\Biometrics\AdmsEventService',
            'App\Services\Biometrics\AntiSpoofGuard',
            'App\Services\Biometrics\AttendanceCheckInCreator',
            'App\Services\Biometrics\BiometricDataDeletionService',
            'App\Services\Biometrics\BiometricDeProvisioner',
            'App\Services\Biometrics\BiometricLogRedactor',
            'App\Services\Biometrics\BiometricReceiptService',
            'App\Services\Biometrics\BiometricTemplatePropagator',
            'App\Services\Biometrics\BiometricTemplateSuperseder',
            'App\Services\Biometrics\BiometricTimestampParser',
            'App\Services\Biometrics\CheckInService',
            'App\Services\Biometrics\CommKeyReveal',
            'App\Services\Biometrics\DeviceTokenReveal',
            'App\Services\Biometrics\DnsHostResolver',
            'App\Services\Biometrics\DoorControlService',
            'App\Services\Biometrics\FraudDetector',
            'App\Services\Biometrics\FusionEngine',
            'App\Services\Biometrics\ManualAttendancePunchService',
            'App\Services\Biometrics\MembershipGuard',
            'App\Services\Biometrics\OfflineQueueManager',
            'App\Services\Biometrics\OfflineSyncService',
            'App\Services\Biometrics\OneTimeSecretStore',
            'App\Services\Biometrics\RedisBiometricCacheService',
            'App\Services\Biometrics\StaffBiometricEnrollmentService',
            'App\Services\Biometrics\StaffSessionCreator',
            'App\Services\Biometrics\WebhookSecretReveal',
            'App\Services\Biometrics\WebhookSecretRotationService',
            'App\Support\Biometrics\StaffCredentialPolicy',
            'App\ValueObjects\Biometrics\AcknowledgementOutcome',
            'App\ValueObjects\Biometrics\AdmsAuthenticationFailureReason',
            'App\ValueObjects\Biometrics\AdmsAuthenticationResult',
            'App\ValueObjects\Biometrics\AdmsCommandKey',
            'App\ValueObjects\Biometrics\BiometricPropagationResult',
            'App\ValueObjects\Biometrics\CommKeyAliasStripping',
            'App\ValueObjects\Biometrics\DeletionTerminalisation',
            'App\ValueObjects\Biometrics\DeliveryLease',
            'App\ValueObjects\Biometrics\ReclaimSummary',
        ];

        $cases = [];

        foreach ($classes as $index => $class) {
            $cases[] = [$index, $class];
        }

        return $cases;
    }

    #[DataProvider('migratedClassProvider')]
    public function test_migrated_biometrics_class_is_autoloadable(int $index, string $class): void
    {
        $loaded = class_exists($class) || interface_exists($class) || enum_exists($class);

        $this->assertTrue($loaded, "Biometrics class [{$class}] is not autoloadable at its new namespace.");
    }

    public function test_old_biometrics_namespace_is_gone(): void
    {
        $this->assertFalse(class_exists('App\Biometrics\BiometricProviderRegistry'));
    }
}

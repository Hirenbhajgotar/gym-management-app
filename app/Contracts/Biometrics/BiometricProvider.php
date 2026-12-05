<?php

declare(strict_types=1);

namespace App\Contracts\Biometrics;

use App\DTOs\Biometrics\BiometricSample;
use App\DTOs\Biometrics\TemplateRef;
use App\DTOs\Biometrics\VerificationResult;
use App\Models\GymMember;

interface BiometricProvider
{
    public function enroll(GymMember $gymMember, BiometricSample $sample): TemplateRef;

    public function verify(BiometricSample $sample, TemplateRef $ref): VerificationResult;

    public function getLivenessScore(BiometricSample $sample): float;

    public function deleteTemplate(TemplateRef $ref): bool;

    /** @return array<int, string> */
    public function getSupportedTypes(): array;

    public function isAvailable(): bool;
}

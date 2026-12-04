<?php

declare(strict_types=1);

namespace App\DTOs\Biometrics;

readonly class BiometricSample
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $type,
        public string $data,
        public array $metadata = []
    ) {}
}

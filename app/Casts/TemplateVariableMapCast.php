<?php

declare(strict_types=1);

namespace App\Casts;

use App\Support\TemplateVariableMap;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Reads legacy numeric-key variable maps as the body map and writes the
 * canonical header/body split on save.
 *
 * @implements CastsAttributes<array{header: array<array-key, mixed>, body: array<array-key, mixed>}|null, mixed>
 */
class TemplateVariableMapCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array{header: array<array-key, mixed>, body: array<array-key, mixed>}|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_array($value)) {
            return TemplateVariableMap::normalize($value);
        }

        if (! is_string($value)) {
            return null;
        }

        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        return is_array($decoded) ? TemplateVariableMap::normalize($decoded) : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        $normalized = TemplateVariableMap::normalize($value);

        if ($normalized === null) {
            return null;
        }

        return json_encode($normalized, JSON_THROW_ON_ERROR);
    }
}

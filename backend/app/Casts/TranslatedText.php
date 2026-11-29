<?php

namespace App\Casts;

use App\Support\MenuLanguages;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * {"km": "...", "en": "...", "zh": "..."}: empty languages are dropped on save, Khmer and
 * Chinese are stored as real characters (not \u escapes) so the database stays readable.
 *
 * @implements CastsAttributes<array<string, string>, array<string, string|null>|null>
 */
class TranslatedText implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $decoded = is_array($value) ? $value : json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        $clean = MenuLanguages::normalize($value);

        return $clean === [] ? null : json_encode($clean, JSON_UNESCAPED_UNICODE);
    }
}

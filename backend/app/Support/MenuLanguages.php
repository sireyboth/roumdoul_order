<?php

namespace App\Support;

use App\Models\Company;

/**
 * Languages a menu can be written in. Menu names are stored as JSON per language
 * ({"km": "...", "en": "...", "zh": "..."}); each restaurant picks which of these it uses
 * (`companies.languages`, the first one is its main language and is required).
 *
 * The customer screen also needs its buttons in each language (frontend `lib/i18n.ts`),
 * so a new language is added here and there together.
 */
final class MenuLanguages
{
    /** Code => name in that language. Order = order of the inputs and the guest's picker. */
    public const SUPPORTED = [
        'km' => 'ខ្មែរ',
        'en' => 'English',
        'zh' => '中文',
    ];

    /** Name in English, for back-office labels. */
    public const LABELS = [
        'km' => 'Khmer',
        'en' => 'English',
        'zh' => 'Chinese',
    ];

    public const DEFAULT = ['km', 'en'];

    /** When a name is missing in the wanted language, try these next. */
    private const FALLBACK = ['en', 'km'];

    /**
     * A company's languages, cleaned: only supported codes, no repeats, never empty.
     *
     * @return list<string>
     */
    public static function of(?Company $company): array
    {
        return self::clean($company?->languages);
    }

    /**
     * @param  mixed  $codes
     * @return list<string>
     */
    public static function clean($codes): array
    {
        $codes = array_values(array_unique(array_filter(
            is_array($codes) ? $codes : [],
            fn ($code) => is_string($code) && isset(self::SUPPORTED[$code]),
        )));

        return $codes ?: self::DEFAULT;
    }

    /**
     * The best name for a language: that language, then English, then Khmer, then any.
     *
     * @param  array<string, string|null>|null  $names
     */
    public static function pick(?array $names, string $lang): string
    {
        $names = array_filter($names ?? [], fn ($v) => is_string($v) && trim($v) !== '');

        foreach ([$lang, ...self::FALLBACK] as $code) {
            if (isset($names[$code])) {
                return $names[$code];
            }
        }

        return (string) (reset($names) ?: '');
    }

    /**
     * Trimmed, empty languages removed, unknown keys dropped.
     *
     * @param  mixed  $names
     * @return array<string, string>
     */
    public static function normalize($names): array
    {
        if (! is_array($names)) {
            return [];
        }

        $clean = [];
        foreach (self::SUPPORTED as $code => $_) {
            $value = $names[$code] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $clean[$code] = trim($value);
            }
        }

        return $clean;
    }

    /**
     * Every supported language, null when missing: what the menu API sends.
     *
     * @param  array<string, string|null>|null  $names
     * @return array<string, string|null>
     */
    public static function all(?array $names): array
    {
        $out = [];
        foreach (self::SUPPORTED as $code => $_) {
            $value = $names[$code] ?? null;
            $out[$code] = is_string($value) && trim($value) !== '' ? $value : null;
        }

        return $out;
    }
}

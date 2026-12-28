<?php

namespace App\Support;

/**
 * Character limits for every free-text field, shared by validation and the forms.
 *
 * resources/js/limits.js holds the same numbers for the browser; a test keeps the
 * two files in step. docs/long-text.md explains why each limit was chosen.
 *
 * Limits count characters (mb_strlen), so Arabic text gets the same room as English.
 * A record saved before a limit was lowered keeps working: on edit, the limit is the
 * larger of the field's limit and the length already stored, so the owner can still
 * save the form without first shortening old text.
 */
final class TextLimits
{
    public const LIMITS = [
        'full_name' => 100,
        'email' => 254,
        'company_name' => 120,
        'industry' => 100,
        'location' => 150,
        'website' => 255,
        'company_description' => 2000,
        'university' => 150,
        'major' => 100,
        'tag' => 50,
        'opportunity_title' => 150,
        'opportunity_field' => 100,
        'opportunity_description' => 5000,
        'opportunity_requirements' => 3000,
        'opportunity_responsibilities' => 3000,
        'search' => 100,
    ];

    /** Skills and interests a student can list, each. */
    public const MAX_TAGS = 30;

    public static function of(string $key): int
    {
        return self::LIMITS[$key];
    }

    /** The max rule for a field, widened to fit a value already stored. */
    public static function max(string $key, ?string $stored = null): string
    {
        return 'max:'.self::allowed($key, $stored);
    }

    public static function allowed(string $key, ?string $stored = null): int
    {
        return max(self::of($key), $stored === null ? 0 : mb_strlen($stored));
    }
}

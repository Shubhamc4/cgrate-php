<?php

declare(strict_types=1);

namespace CGrate\Php\Support;

/**
 * Reads values of an API answer without failing on an unexpected type.
 *
 * @internal
 */
final class ResponseValue
{
    public static function string(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    public static function float(mixed $value): ?float
    {
        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    /**
     * Check if a text has nothing visible in it, also not counting Unicode spaces.
     */
    public static function isBlank(?string $value): bool
    {
        return $value === null || preg_match('/[^\s\p{Z}\p{C}]/u', $value) !== 1;
    }
}

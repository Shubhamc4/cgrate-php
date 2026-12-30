<?php

declare(strict_types=1);

namespace CGrate\Php\Validation;

use CGrate\Php\Support\ResponseValue;

/**
 * Shared validation utilities for CGrate request data.
 *
 * Provides common validation methods that can be used by consumers
 * to pre-validate data before constructing DTOs.
 */
final class CommonValidator
{
    public const INVALID_MOBILE_NUMBER_MESSAGE = 'Invalid mobile number. Please ensure it starts with 260 and is a valid Zamtel, MTN, or Airtel number.';

    public const INVALID_REFERENCE_MESSAGE = 'Reference contains invalid characters or exceeds 50 characters. Only alphanumeric characters and hyphens are allowed.';

    public const INVALID_AMOUNT_MESSAGE = 'The transaction amount must be greater than zero, with at most 2 decimal places';

    /** The issuer name of a number that belongs to no known network */
    public const UNKNOWN_ISSUER = 'Unknown Issuer';

    /** The mobile networks and their number prefixes, after the country code */
    private const ISSUERS = [
        'Airtel' => ['97', '77', '57'],
        'MTN' => ['76', '96'],
        'Zamtel' => ['95', '75'],
    ];

    /**
     * Check if an amount can be paid: a positive number with at most 2 decimal places.
     *
     * The rounding noise of a calculation, such as 0.1 + 0.2, is allowed. The service sends the
     * amount rounded to 2 decimal places, so without the noise.
     */
    public static function isValidAmount(float $amount): bool
    {
        return is_finite($amount) && round($amount, 2) > 0 && abs(round($amount, 2) - $amount) < 1e-8;
    }

    /**
     * Check if an issuer name is filled in, and not the placeholder for an unknown one.
     */
    public static function isKnownIssuer(string $issuer): bool
    {
        $space = '[\s\p{Z}\p{C}]*';

        return ! ResponseValue::isBlank($issuer)
            && preg_match('/^'.$space.str_replace(' ', $space, self::UNKNOWN_ISSUER).$space.'$/iu', $issuer) !== 1;
    }

    /**
     * Get the mobile network of a number prefix, such as 97.
     */
    public static function issuerOfPrefix(string $prefix): ?string
    {
        foreach (self::ISSUERS as $issuer => $prefixes) {
            if (in_array($prefix, $prefixes, true)) {
                return $issuer;
            }
        }

        return null;
    }

    /**
     * Check if a mobile number is valid for Zambia.
     * Accepts international format only (260XXXXXXXXX).
     *
     * @param  string  $mobileNumber  The mobile number to validate
     * @return bool True if mobile number is valid
     */
    public static function isValidMobileNumber(string $mobileNumber): bool
    {
        return preg_match('/^260(\d{2})\d{7}$/D', $mobileNumber, $match) === 1
            && self::issuerOfPrefix($match[1]) !== null;
    }

    /**
     * Check if a transaction or deposit reference is valid.
     * Only alphanumeric characters and hyphens are allowed, max 50 characters.
     *
     * @param  string  $reference  The reference to validate
     * @return bool True if reference is valid
     */
    public static function isValidReference(string $reference): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9\-]+$/D', $reference)
            && strlen($reference) <= 50;
    }
}

<?php

declare(strict_types=1);

namespace CGrate\Php\Support;

use CGrate\Php\Enums\PaymentOutcome;
use CGrate\Php\Enums\ResponseCode;

/**
 * What an error code says about the money. Only codes the specification describes can prove that
 * no money was moved, every other code is UNCLEAR.
 *
 * @internal
 */
final class ErrorOutcome
{
    /**
     * For the answer to a new payment or cash deposit.
     */
    public static function ofCharge(ResponseCode $code): PaymentOutcome
    {
        return match ($code) {
            ResponseCode::INSUFFICIENT_BALANCE,
            ResponseCode::INVALID_MSISDN => PaymentOutcome::REFUSED,
            default => self::ofQuery($code),
        };
    }

    /**
     * For the answer to a query. An error can be about the query itself, so it never proves that
     * the earlier payment was refused.
     */
    public static function ofQuery(ResponseCode $code): PaymentOutcome
    {
        return match ($code) {
            ResponseCode::TRANSACTION_NOT_FOUND,
            ResponseCode::INVALID_TRANSACTION_REFERENCE => PaymentOutcome::NOT_FOUND,
            default => PaymentOutcome::UNCLEAR,
        };
    }
}

<?php

declare(strict_types=1);

namespace CGrate\Php\Exceptions;

use CGrate\Php\Enums\PaymentOutcome;
use SoapFault;
use Throwable;

final class ConnectionException extends CGrateException
{
    /**
     * Create a new connection exception from a SoapFault.
     *
     * @param  SoapFault  $fault  The SoapFault instance
     * @param  string  $context  Additional context about the operation being performed
     * @return self New connection exception instance
     */
    public static function fromSoapFault(SoapFault $fault, string $context): self
    {
        return self::fromThrowable($fault, $context);
    }

    /**
     * Create a new connection exception from any failure while talking to the API.
     *
     * @param  Throwable  $cause  The failure
     * @param  string  $context  Additional context about the operation being performed
     * @param  PaymentOutcome  $outcome  What the failure says about the money
     * @return self New connection exception instance
     */
    public static function fromThrowable(
        Throwable $cause,
        string $context,
        PaymentOutcome $outcome = PaymentOutcome::UNCLEAR
    ): self {
        $exception = new self(message: $context, code: 500, previous: $cause);
        $exception->outcome = $outcome;

        return $exception;
    }
}

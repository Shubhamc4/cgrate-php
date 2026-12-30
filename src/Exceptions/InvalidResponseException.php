<?php

declare(strict_types=1);

namespace CGrate\Php\Exceptions;

use CGrate\Php\Enums\PaymentOutcome;
use CGrate\Php\Enums\ResponseCode;

final class InvalidResponseException extends CGrateException
{
    private ?string $responseMessage = null;

    /**
     * Create a new invalid response exception from a response code.
     *
     * @param  ResponseCode  $responseCode  The response code from the API
     * @param  string|null  $responseMessage  The message that came with the code
     * @param  mixed  $receivedCode  The code as received, shown when the package does not know it
     * @param  PaymentOutcome  $outcome  What the operation concludes about the money
     * @return self New invalid response exception instance
     */
    public static function fromResponseCode(
        ResponseCode $responseCode,
        ?string $responseMessage = null,
        mixed $receivedCode = null,
        PaymentOutcome $outcome = PaymentOutcome::UNCLEAR
    ): self {
        $message = 'CGrate API returned an error: '.$responseCode->getDescription();

        if ($responseCode === ResponseCode::UNKNOWN && is_scalar($receivedCode)) {
            $message .= ' ('.substr((string) $receivedCode, 0, 20).')';
        }

        $exception = new self(message: $message, responseCode: $responseCode->value);
        $exception->responseMessage = $responseMessage;
        $exception->outcome = $outcome;

        return $exception;
    }

    /**
     * Create a new invalid response exception for an unexpected response format.
     *
     * @param  string  $context  Additional context about the operation being performed
     * @return self New invalid response exception instance
     */
    public static function unexpectedFormat(string $context = ''): self
    {
        $message = $context ? "{$context}: " : '';
        $message .= 'Unexpected API response format';

        return new self(message: $message, code: 500);
    }

    /**
     * The message CGrate sent with the error code, if any.
     */
    public function getResponseMessage(): ?string
    {
        return $this->responseMessage;
    }
}

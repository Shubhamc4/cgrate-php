<?php

declare(strict_types=1);

namespace CGrate\Php\Exceptions;

use CGrate\Php\Enums\PaymentOutcome;

/**
 * The package refused the data itself, so nothing was sent.
 */
final class ValidationException extends CGrateException
{
    /** @var array<string, string|string[]> */
    protected array $errors = [];

    /**
     * Create a new validation exception with the given errors.
     *
     * @param  array<string, string|string[]>  $errors  The validation errors
     * @param  PaymentOutcome  $outcome  What is known about the money
     * @return self New validation exception instance
     */
    public static function withErrors(
        array $errors,
        PaymentOutcome $outcome = PaymentOutcome::NOT_SENT
    ): self {
        $exception = new self(message: 'The given data was invalid.', code: 422);
        $exception->errors = $errors;
        $exception->outcome = $outcome;

        return $exception;
    }

    /**
     * Get the validation errors.
     *
     * @return array<string, string|string[]> The validation errors
     */
    public function errors(): array
    {
        return $this->errors;
    }
}

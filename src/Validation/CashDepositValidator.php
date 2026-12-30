<?php

declare(strict_types=1);

namespace CGrate\Php\Validation;

use CGrate\Php\DTOs\CashDepositRequestDTO;
use CGrate\Php\Exceptions\ValidationException;

final class CashDepositValidator
{
    /**
     * Validate a cash deposit request DTO.
     *
     * @param  CashDepositRequestDTO  $cashDeposit  The cash deposit request to validate
     * @return bool True if validation passes
     *
     * @throws ValidationException If validation fails
     */
    public static function validate(CashDepositRequestDTO $cashDeposit): bool
    {
        $errors = [];

        if (! CommonValidator::isValidAmount($cashDeposit->transactionAmount)) {
            $errors['transactionAmount'][] = CommonValidator::INVALID_AMOUNT_MESSAGE;
        }

        if (! CommonValidator::isValidMobileNumber($cashDeposit->customerAccount)) {
            $errors['customerAccount'][] = CommonValidator::INVALID_MOBILE_NUMBER_MESSAGE;
        }

        if (! CommonValidator::isKnownIssuer($cashDeposit->issuerName)) {
            $errors['issuerName'][] = 'The issuer name is required, see getAvailableCashDepositIssuers()';
        }

        if (! CommonValidator::isValidReference($cashDeposit->depositorReference)) {
            $errors['depositorReference'][] = CommonValidator::INVALID_REFERENCE_MESSAGE;
        }

        if (! empty($errors)) {
            throw ValidationException::withErrors($errors);
        }

        return true;
    }
}

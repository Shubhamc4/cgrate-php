<?php

declare(strict_types=1);

namespace CGrate\Php\Contracts;

use CGrate\Php\DTOs\BalanceResponseDTO;
use CGrate\Php\DTOs\CashDepositRequestDTO;
use CGrate\Php\DTOs\CashDepositResponseDTO;
use CGrate\Php\DTOs\PaymentRequestDTO;
use CGrate\Php\DTOs\PaymentResponseDTO;

/**
 * The CGrate operations. Type hint this in an application, so its tests can use a fake.
 *
 * Every method throws a \CGrate\Php\Exceptions\CGrateException when it fails.
 */
interface CGrateServiceInterface
{
    public function getAccountBalance(): BalanceResponseDTO;

    /**
     * @return string[]
     */
    public function getAvailableCashDepositIssuers(): array;

    public function processCustomerPayment(PaymentRequestDTO $payment): PaymentResponseDTO;

    public function queryCustomerPayment(string $transactionReference): PaymentResponseDTO;

    public function processCashDeposit(CashDepositRequestDTO $cashDeposit): CashDepositResponseDTO;
}

<?php

declare(strict_types=1);

namespace CGrate\Php\Services;

use CGrate\Php\Contracts\CGrateServiceInterface;
use CGrate\Php\DTOs\BalanceResponseDTO;
use CGrate\Php\DTOs\CashDepositRequestDTO;
use CGrate\Php\DTOs\CashDepositResponseDTO;
use CGrate\Php\DTOs\PaymentRequestDTO;
use CGrate\Php\DTOs\PaymentResponseDTO;
use CGrate\Php\Enums\PaymentOutcome;
use CGrate\Php\Exceptions\ConnectionException;
use CGrate\Php\Exceptions\InvalidResponseException;
use CGrate\Php\Exceptions\ValidationException;
use CGrate\Php\Support\ErrorOutcome;
use CGrate\Php\Transport\SoapTransport;
use CGrate\Php\Validation\CashDepositValidator;
use CGrate\Php\Validation\CommonValidator;
use CGrate\Php\Validation\ConfigValidator;
use CGrate\Php\Validation\PaymentValidator;
use SensitiveParameter;

/**
 * Service for interacting with the CGrate API.
 *
 * This service provides methods to perform operations with CGrate payment gateway
 * including getting account balance, processing customer payments, querying
 * their status and making cash deposits. A request is sent once and never repeated.
 */
final class CGrateService implements CGrateServiceInterface
{
    private readonly SoapTransport $transport;

    /**
     * Create a new CGrate service instance. The connection is made at the first request.
     *
     * @param  array{username:string,password:string,endpoint:string,testEndpoint:string,
     * testMode?:bool,timeout?:int|null,options?:array<string,mixed>}  $config  The configuration array
     *
     * @throws ValidationException If configuration is invalid
     */
    public function __construct(#[SensitiveParameter] array $config)
    {
        $this->transport = new SoapTransport(ConfigValidator::validate($config));
    }

    /**
     * Get the account balance from CGrate.
     *
     * @return BalanceResponseDTO The account balance response
     *
     * @throws ConnectionException If connection to the API fails
     * @throws InvalidResponseException If the API returns an error response
     */
    public function getAccountBalance(): BalanceResponseDTO
    {
        $data = $this->transport->ask(
            'getAccountBalance',
            'Failed to get account balance'
        );

        $dto = BalanceResponseDTO::fromResponse($data);

        if (! $dto->isSuccessful()) {
            throw InvalidResponseException::fromResponseCode(
                $dto->responseCode,
                $dto->responseMessage,
                $data['responseCode'] ?? null
            );
        }

        if ($dto->balance === null) {
            throw InvalidResponseException::unexpectedFormat('Failed to get account balance');
        }

        return $dto;
    }

    /**
     * Get available cash deposit issuers from CGrate.
     *
     * @return string[] The list of available cash deposit issuer names
     *
     * @throws ConnectionException If connection to the API fails
     * @throws InvalidResponseException If the API returns an unexpected response
     */
    public function getAvailableCashDepositIssuers(): array
    {
        $issuers = $this->transport->ask(
            'getAvailableCashDepositIssuers',
            'Failed to get available cash deposit issuers'
        );

        if (empty($issuers)) {
            throw InvalidResponseException::unexpectedFormat('getAvailableCashDepositIssuers');
        }

        foreach ($issuers as $issuer) {
            if (! is_string($issuer) || trim($issuer) === '') {
                throw InvalidResponseException::unexpectedFormat('getAvailableCashDepositIssuers');
            }
        }

        return $issuers;
    }

    /**
     * Process a customer payment.
     *
     * @param  PaymentRequestDTO  $payment  The payment request data
     * @return PaymentResponseDTO The payment response
     *
     * @throws ConnectionException If connection to the API fails
     * @throws InvalidResponseException If the API returns an error response
     * @throws ValidationException If the payment request is invalid
     */
    public function processCustomerPayment(PaymentRequestDTO $payment): PaymentResponseDTO
    {
        PaymentValidator::validate($payment);
        $amount = round($payment->transactionAmount, 2);

        $data = $this->transport->charge(
            'processCustomerPayment',
            'Failed to process customer payment',
            ['transactionAmount' => $amount] + $payment->toArray()
        );

        $dto = PaymentResponseDTO::fromResponse($data + [
            'customerMobile' => $payment->customerMobile,
            'transactionReference' => $payment->paymentReference,
            'transactionAmount' => $amount,
        ]);

        if (! $dto->isSuccessful()) {
            throw InvalidResponseException::fromResponseCode(
                $dto->responseCode,
                $dto->responseMessage,
                $data['responseCode'] ?? null,
                ErrorOutcome::ofCharge($dto->responseCode)
            );
        }

        return $dto;
    }

    /**
     * Query the status of a customer transaction.
     *
     * @param  string  $transactionReference  The reference of the transaction to query
     * @return PaymentResponseDTO The transaction status response
     *
     * @throws ConnectionException If connection to the API fails
     * @throws InvalidResponseException If the API returns an error response
     * @throws ValidationException If the reference is empty
     */
    public function queryCustomerPayment(string $transactionReference): PaymentResponseDTO
    {
        if (trim($transactionReference) === '') {
            throw ValidationException::withErrors(
                ['transactionReference' => ['The transaction reference is required']],
                PaymentOutcome::UNCLEAR
            );
        }

        $data = $this->transport->ask(
            'queryCustomerPayment',
            'Failed to query transaction status',
            ['paymentReference' => $transactionReference]
        );

        $dto = PaymentResponseDTO::fromResponse($data + ['transactionReference' => $transactionReference]);

        if (! $dto->isSuccessful()) {
            throw InvalidResponseException::fromResponseCode(
                $dto->responseCode,
                $dto->responseMessage,
                $data['responseCode'] ?? null,
                ErrorOutcome::ofQuery($dto->responseCode)
            );
        }

        return $dto;
    }

    /**
     * Cash deposit to a customer account.
     *
     * @param  CashDepositRequestDTO  $cashDeposit  The cash deposit request data
     * @return CashDepositResponseDTO The cash deposit response
     *
     * @throws ConnectionException If connection to the API fails
     * @throws InvalidResponseException If the API returns an error response
     * @throws ValidationException If the cash deposit request is invalid
     */
    public function processCashDeposit(CashDepositRequestDTO $cashDeposit): CashDepositResponseDTO
    {
        CashDepositValidator::validate($cashDeposit);

        $data = $this->transport->charge(
            'processCashDeposit',
            'Failed to process cash deposit',
            ['transactionAmount' => round($cashDeposit->transactionAmount, 2)] + $cashDeposit->toArray()
        );

        $dto = CashDepositResponseDTO::fromResponse($data, $cashDeposit->depositorReference);

        if (! $dto->isSuccessful()) {
            throw InvalidResponseException::fromResponseCode(
                $dto->responseCode,
                $dto->responseMessage,
                $data['responseCode'] ?? null,
                ErrorOutcome::ofCharge($dto->responseCode)
            );
        }

        return $dto;
    }

    /**
     * Generate a unique transaction reference.
     *
     * @param  string  $prefix  The prefix, letters, numbers and hyphens, about 24 at most
     * @return string The unique generated transaction reference
     *
     * @throws ValidationException If the prefix makes a reference that can not be used
     */
    public static function generateTransactionReference(string $prefix = 'CG'): string
    {
        $reference = sprintf(
            '%s-%d-%s',
            rtrim($prefix, '-'),
            round(microtime(true) * 100),
            bin2hex(random_bytes(6))
        );

        if (! CommonValidator::isValidReference($reference)) {
            throw ValidationException::withErrors(['prefix' => [CommonValidator::INVALID_REFERENCE_MESSAGE]]);
        }

        return $reference;
    }

    /**
     * Determines the issuer name for a 543 payment service based on the customer's contact number.
     *
     * @param  string  $customerAccount  The customer's mobile number (e.g., "260XXXXXXXXX")
     * @return string The identified issuer name from the provided list, or "Unknown Issuer"
     */
    public static function getCustomerIssuerName(string $customerAccount): string
    {
        if (! preg_match('/^(?:260|0)?(\d{2})\d*$/', trim($customerAccount), $prefix)) {
            return CommonValidator::UNKNOWN_ISSUER;
        }

        return CommonValidator::issuerOfPrefix($prefix[1]) ?? CommonValidator::UNKNOWN_ISSUER;
    }
}

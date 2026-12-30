<?php

declare(strict_types=1);

namespace CGrate\Php\DTOs;

use CGrate\Php\Enums\ResponseCode;
use CGrate\Php\Support\ResponseValue;

/**
 * Data Transfer Object for balance inquiry response from CGrate API.
 */
final readonly class BalanceResponseDTO
{
    /**
     * Create a new balance response DTO.
     *
     * @param  ResponseCode  $responseCode  The response code from the API
     * @param  string  $responseMessage  The response message from the API
     * @param  float|null  $balance  The account balance, if successful (max 2 decimal places)
     */
    public function __construct(
        public ResponseCode $responseCode,
        public string $responseMessage,
        public ?float $balance,
    ) {}

    /**
     * Create a new balance response DTO from an API response.
     *
     * @param  array<string, mixed>  $response  The raw response from the API
     * @return self New balance response DTO instance
     */
    public static function fromResponse(array $response): self
    {
        return new self(
            responseCode: ResponseCode::fromValue($response['responseCode'] ?? null),
            responseMessage: ResponseValue::string($response['responseMessage'] ?? null) ?? '',
            balance: ResponseValue::float($response['balance'] ?? null)
        );
    }

    /**
     * Check if the response indicates a successful operation.
     *
     * @return bool True if the operation was successful
     */
    public function isSuccessful(): bool
    {
        return $this->responseCode->is(ResponseCode::SUCCESS);
    }

    /**
     * Show the balance with currency code, or "Unavailable" when it is not known
     *
     * @param  bool  $withCode  Display balance with currency code
     * @return string Formatted balance
     */
    public function displayBalance(bool $withCode = true): string
    {
        if ($this->balance === null) {
            return 'Unavailable';
        }

        return ($withCode ? 'ZMW ' : '').number_format($this->balance, 2);
    }

    /**
     * Format the balance
     *
     * @return float|null Formatted balance, null when it is not known
     */
    public function formatBalance(): ?float
    {
        return $this->balance === null ? null : round($this->balance, 2);
    }

    /**
     * Convert the DTO to an array.
     *
     * @return array{responseCode:int,responseMessage:string,balance:?float,displayBalance:string}
     */
    public function toArray(): array
    {
        return [
            'responseCode' => $this->responseCode->value,
            'responseMessage' => $this->responseMessage,
            'balance' => $this->formatBalance(),
            'displayBalance' => $this->displayBalance(),
        ];
    }
}

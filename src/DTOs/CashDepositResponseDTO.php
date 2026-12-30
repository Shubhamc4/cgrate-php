<?php

declare(strict_types=1);

namespace CGrate\Php\DTOs;

use CGrate\Php\Enums\PaymentOutcome;
use CGrate\Php\Enums\ResponseCode;
use CGrate\Php\Support\ResponseValue;

/**
 * Data Transfer Object for cash payment response from CGrate API.
 */
final readonly class CashDepositResponseDTO
{
    /**
     * Create a new cash payment response DTO.
     *
     * @param  ResponseCode  $responseCode  The response code from the API
     * @param  string  $responseMessage  The response message from the API
     * @param  string  $depositorReference  The reference in the answer, or the one sent if it has none
     * @param  string|null  $sentReference  The reference that was sent, if known
     */
    public function __construct(
        public ResponseCode $responseCode,
        public string $responseMessage,
        public string $depositorReference,
        public ?string $sentReference = null,
    ) {}

    /**
     * Create a new cash payment response DTO from an API response.
     *
     * @param  array<array-key, mixed>  $response  The raw response from the API, or the result of toArray()
     * @param  string|null  $sentReference  The reference that was sent, if known
     * @return self New cash payment response DTO instance
     */
    public static function fromResponse(array $response, ?string $sentReference = null): self
    {
        $reference = ResponseValue::string($response['depositorReference'] ?? null);
        $sentReference ??= ResponseValue::string($response['sentReference'] ?? null);

        return new self(
            responseCode: ResponseCode::fromValue($response['responseCode'] ?? null),
            responseMessage: ResponseValue::string($response['responseMessage'] ?? null) ?? '',
            depositorReference: ResponseValue::isBlank($reference) ? $sentReference ?? '' : (string) $reference,
            sentReference: $sentReference,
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
     * What this answer says about the money.
     *
     * An answer with another reference than the one sent may belong to another deposit, so it is UNCLEAR.
     */
    public function getOutcome(): PaymentOutcome
    {
        $sameReference = $this->sentReference === null || $this->sentReference === $this->depositorReference;

        return $this->isSuccessful() && $sameReference ? PaymentOutcome::PAID : PaymentOutcome::UNCLEAR;
    }

    /**
     * Convert the DTO to an array.
     *
     * @return array{responseCode:int,responseMessage:string,depositorReference:string,sentReference:?string}
     */
    public function toArray(): array
    {
        return [
            'responseCode' => $this->responseCode->value,
            'responseMessage' => $this->responseMessage,
            'depositorReference' => $this->depositorReference,
            'sentReference' => $this->sentReference,
        ];
    }
}

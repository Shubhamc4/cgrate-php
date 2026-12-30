# CGrate PHP Package

[![Latest Version on Packagist](https://img.shields.io/packagist/v/shubhamc4/cgrate-php.svg)](https://packagist.org/packages/shubhamc4/cgrate-php)
[![Total Downloads](https://img.shields.io/packagist/dt/shubhamc4/cgrate-php.svg)](https://packagist.org/packages/shubhamc4/cgrate-php)
[![License](https://img.shields.io/packagist/l/shubhamc4/cgrate-php.svg)](https://github.com/shubhamc4/cgrate-php/blob/main/LICENSE)

A Core PHP package for integrating with the CGrate payment service to process mobile money transactions in Zambia.

## Table of Contents

- [Introduction](#introduction)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Usage](#usage)
  - [Check Account Balance](#check-account-balance)
  - [Get Available Cash Deposit Issuers](#get-available-cash-deposit-issuers)
  - [Process Customer Payment](#process-customer-payment)
  - [Query Customer Payment](#query-customer-payment)
  - [Process Cash Deposit](#process-cash-deposit)
  - [Generate Transaction Reference](#generate-transaction-reference)
  - [Get Customer Account Issuer Name](#get-customer-account-issuer-name)
- [Errors and Payment Outcomes](#errors-and-payment-outcomes)
- [Data Transfer Objects](#data-transfer-objects)
- [Response Codes](#response-codes)
- [Testing](#testing)
- [Changelog](#changelog)
- [Credits](#credits)
- [License](#license)

## Introduction

[CGrate](https://cgrate.co.zm) ([543 Konse Konse](https://www.543.co.zm)) is a payment service provider based in Zambia that facilitates mobile money transactions. This Core PHP package allows businesses to:

- Process payments from mobile money accounts
- Check account balances in real-time
- Query the status of a payment
- Make cash deposits to mobile money accounts

Reversing a payment is not supported by this package.

The service operates via a SOAP API that requires WS-Security authentication. CGrate is widely used for integrating with local payment systems in Zambia, making it easier for businesses to accept mobile payments from customers.

For more information about CGrate payment service, visit their [official website](https://cgrate.co.zm) or contact their support team at support@cgrate.co.zm.

### Official Documentation

For detailed information on the CGrate SOAP API, including setup instructions, request formats, and response codes, please refer to the official [EVDSpec 2024.pdf](./docs/EVDSpec_2024.pdf) document. It does not describe `getAvailableCashDepositIssuers` and `processCashDeposit`, nor every response code this package knows.

## Requirements

- PHP 8.2 or higher
- PHP SOAP extension

## Installation

```bash
composer require shubhamc4/cgrate-php
```

## Configuration

```php
$config = [
    'username' => 'your-username',  // Required
    'password' => 'your-password',  // Required
    'endpoint' => 'https://543.cgrate.co.zm/Konik/KonikWs?wsdl',  // Production endpoint
    'testEndpoint' => 'http://test.543.cgrate.co.zm:55555/Konik/KonikWs?wsdl',  // Test endpoint
    'testMode' => false,  // Set to true for test environment
    'timeout' => 60,  // Seconds to wait for an answer, null for PHP's default_socket_timeout
    'options' => [  // SOAP client options
        'soap_version' => SOAP_1_1,
        'connection_timeout' => 30,  // Seconds to wait for the connection only
        'keep_alive' => false,
        'cache_wsdl' => WSDL_CACHE_DISK,  // WSDL_CACHE_NONE in test mode
    ],
];

$client = new \CGrate\Php\Services\CGrateService($config);
```

Alternatively, you can use the config helper:

```php
use CGrate\Php\Config\CGrateConfig;
use CGrate\Php\Services\CGrateService;

// Create config with username, password and test mode (optional)
$config = CGrateConfig::create(
    username: 'your-username',
    password: 'your-password',
    testMode: true,
    timeout: 60
);
$client = new CGrateService($config);
```

The endpoints must be on `543.cgrate.co.zm` or `test.543.cgrate.co.zm`. An invalid configuration throws a `ValidationException`. Creating the service does not connect: the WSDL is downloaded at the first request, and a failure there is a `ConnectionException`.

A payment waits while the customer enters a PIN on the phone, so do not make the timeout too short. PHP's own default is usually 60 seconds. The timeout applies to each wait for data, so to the download of the WSDL and to the answer separately, and is not a limit for the whole call. It changes PHP's `default_socket_timeout` during the call and puts it back. If PHP does not allow that, nothing is sent and you get a `ConnectionException`.

## Available Soap Methods

| Method                                               | Description                            |
| ---------------------------------------------------- | -------------------------------------- |
| `getAccountBalance()`                                | Get the account balance                |
| `getAvailableCashDepositIssuers()`                   | Get Available Cash Deposit Issuers     |
| `processCustomerPayment(PaymentRequestDTO $payment)` | Process a new customer payment         |
| `queryCustomerPayment(string $transactionReference)` | Check the status of a customer payment |
| `processCashDeposit(CashDepositRequestDTO $cashDeposit)` | Make a cash deposit                |

## Available Static Helper Methods

| Method                                                | Description                             |
| ----------------------------------------------------- | --------------------------------------- |
| `generateTransactionReference(string $prefix = 'CG')` | Generate a unique transaction reference |
| `getCustomerIssuerName(string $customerAccount)`      | Get Customer Account Issuer Name        |

## Usage

### Check Account Balance

```php
try {
    $response = $client->getAccountBalance();
    echo "Balance: " . $response->displayBalance();
} catch (\CGrate\Php\Exceptions\CGrateException $e) {
    echo "Exception: " . $e->getMessage();
}
```

### Get Available Cash Deposit Issuers

```php
try {
    $response = $client->getAvailableCashDepositIssuers();
    print_r($response);
} catch (\CGrate\Php\Exceptions\CGrateException $e) {
    echo "Exception: " . $e->getMessage();
}
```

### Process Customer Payment

Save the reference before you send the payment, so you can query it if the answer never arrives.

```php
use CGrate\Php\DTOs\PaymentRequestDTO;
use CGrate\Php\Enums\PaymentOutcome;
use CGrate\Php\Exceptions\CGrateException;
use CGrate\Php\Services\CGrateService;

$payment = new PaymentRequestDTO(
    10.50,  // Amount, at most 2 decimals
    '260970000000',  // Customer mobile number
    CGrateService::generateTransactionReference('ORDER')  // Unique payment reference
);

try {
    $response = $client->processCustomerPayment($payment);
    $outcome = $response->getOutcome();
} catch (CGrateException $e) {
    $outcome = $e->getOutcome();
}

if ($outcome === PaymentOutcome::PAID) {
    echo "Payment ID: " . $response->paymentID;
} elseif ($outcome->isNoMoneyMoved()) {
    echo "Not paid, the customer can try again with a new reference";
} else {
    echo "Not clear yet, query the reference later";  // Never send the payment again
}
```

### Query Customer Payment

```php
try {
    $outcome = $client->queryCustomerPayment('YOUR-TRANSACTION-REFERENCE')->getOutcome();
} catch (\CGrate\Php\Exceptions\CGrateException $e) {
    $outcome = $e->getOutcome();
}
```

### Process Cash Deposit

```php
try {
    $customerAccount = '260970000000';  // Customer mobile number
    $cashDeposit = new \CGrate\Php\DTOs\CashDepositRequestDTO(
        10.50,  // Amount, at most 2 decimals
        $customerAccount,
        \CGrate\Php\Services\CGrateService::getCustomerIssuerName($customerAccount),
        \CGrate\Php\Services\CGrateService::generateTransactionReference('CD')  // Unique reference
    );

    $response = $client->processCashDeposit($cashDeposit);
    echo "Depositor reference: " . $response->depositorReference;
} catch (\CGrate\Php\Exceptions\CGrateException $e) {
    echo "Exception: " . $e->getMessage() . ", outcome: " . $e->getOutcome()->value;
}
```

### Generate Transaction Reference

```php
// Generate a reference with the default prefix 'CG'
$reference = \CGrate\Php\Services\CGrateService::generateTransactionReference();
// Result: CG-171450456212-a1b2c3d4e5f6

// Generate a reference with a custom prefix
$reference = \CGrate\Php\Services\CGrateService::generateTransactionReference('ORDER');
// Result: ORDER-171450456212-a1b2c3d4e5f6

// Letters, numbers and hyphens only, 24 characters at most, or it throws a ValidationException
```

### Get Customer Account Issuer Name

```php
// Get issuer name using the the customer account

$issuerName = \CGrate\Php\Services\CGrateService::getCustomerIssuerName('26097XXXXXXX');
// Result: Airtel

$issuerName = \CGrate\Php\Services\CGrateService::getCustomerIssuerName('26076XXXXXXX');
// Result: MTN

$issuerName = \CGrate\Php\Services\CGrateService::getCustomerIssuerName('26095XXXXXXX');
// Result: Zamtel

$issuerName = \CGrate\Php\Services\CGrateService::getCustomerIssuerName('26065XXXXXXX');
// Result: Unknown Issuer
```

## Errors and Payment Outcomes

A method returns only when the response code is success. Everything else is a `CGrateException`:

| Exception                  | When                                                                                     |
| -------------------------- | ---------------------------------------------------------------------------------------- |
| `ValidationException`      | The package refused the data or configuration, nothing was sent. See `errors()`          |
| `ConnectionException`      | The request failed. `getPrevious()` has the cause                                        |
| `InvalidResponseException` | CGrate answered with an error code, see `getResponseCode()` and `getResponseMessage()`, or with something that is not a valid answer |

`getOutcome()`, on these exceptions, `PaymentResponseDTO` and `CashDepositResponseDTO`, says what is known about the money:

| `PaymentOutcome` | Meaning                                                                                       |
| ---------------- | --------------------------------------------------------------------------------------------- |
| `PAID`           | Success, with a payment ID, or for a cash deposit with the same reference                     |
| `NOT_SENT`       | The payment never left your server, no money was moved                                        |
| `REFUSED`        | CGrate clearly refused it, no money was moved                                                 |
| `NOT_FOUND`      | CGrate does not know the reference. Shortly after a payment, wait and query again             |
| `UNCLEAR`        | The money may have been moved, for example after a timeout. Query the reference later         |

- The package sends a request once. It never repeats one, and does not follow a redirect with it.
- `isSuccessful()` looks only at the response code. The specification returns a payment ID with every payment, so `getOutcome()` is `UNCLEAR` for a success without one. Use `getOutcome()` to decide about money.
- For a new payment only codes 1 (insufficient balance) and 7 (invalid MSISDN) are `REFUSED`, because only those are in the specification and clearly say so.
- For a query no code is `REFUSED`, because an error can be about the query itself. Codes 105 and 106 are `NOT_FOUND`.
- Codes such as 2, 3, 5, 11 and 12 sound like a refusal but are not in the specification, so they are `UNCLEAR`. If CGrate confirms to you what they mean, decide on `getResponseCode()` in your application.

### Unclear cash deposits

This package can not query a cash deposit, and `queryCustomerPayment()` is not known to work for one. When the outcome of a deposit is `UNCLEAR`, do not send it again. Keep the reference and check with CGrate whether it was made, for example in your account statement or through their support.

## Data Transfer Objects

The package uses read-only DTOs to handle API requests and responses:

### Request DTOs

- `PaymentRequestDTO`: Contains payment request data (transactionAmount, customerMobile, paymentReference)
- `CashDepositRequestDTO`: Contains cash deposit request data (transactionAmount, customerAccount, issuerName, depositorReference)

### Response DTOs

- `BalanceResponseDTO`: Contains account balance information
- `PaymentResponseDTO`: Contains payment response information
- `CashDepositResponseDTO`: Contains cash deposit response information

## Response Codes

The package includes a comprehensive `ResponseCode` enum that holds the known response codes with their descriptions. A missing, empty or unknown code is `ResponseCode::UNKNOWN`, never a success:

```php
use CGrate\Php\Enums\ResponseCode;

// Check if a response matches a specific code
if ($response->responseCode->is(ResponseCode::SUCCESS)) {
    // Handle successful response
}

// Get the description for any response code
$description = ResponseCode::descriptionFromValue(0); // "Success"
```

## Testing

In your application, type hint `CGrate\Php\Contracts\CGrateServiceInterface` and use a fake of it in your tests.

To test the SOAP requests themselves, use test mode and point the `proxy_host` and `proxy_port` options at a local server that plays the service. The tests of this package do that, see [tests/Fake](https://github.com/shubhamc4/cgrate-php/tree/main/tests/Fake).

To work on this package:

```bash
composer install
composer check   # code style, static analysis and tests
composer format  # fix the code style
```

The tests never contact CGrate.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Credits

- [Shubham Chaudhary](https://github.com/shubhamc4)

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.

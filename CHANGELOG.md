# Changelog

All notable changes to `cgrate-php` will be documented in this file.

## 2.1.0 - 2026-12-30

### Upgrade notes

No method was removed. These changes can be noticed:

- The service connects at the first request instead of in the constructor. An unreachable service is a `ConnectionException` from the call, no longer a `SoapFault` from the constructor
- An answer without a valid response code is an error, no longer a success
- Amounts with more than 2 decimal places are refused. The rounding noise of a calculation, such as `0.1 + 0.2`, is allowed and not sent
- A cash deposit needs an issuer name, and `Unknown Issuer` is refused
- `generateTransactionReference()` throws a `ValidationException` for a prefix that makes an unusable reference
- A configuration with `testMode` set to `null`, or `options` that are not an array, is refused. Leaving them out still works
- `BalanceResponseDTO::formatBalance()` returns `null` and `displayBalance()` returns `Unavailable` when the balance is not known. The service itself never returns such a balance
- The SOAP option `exceptions` is always on

### Fixed

- An answer with a missing, empty or non-numeric response code was read as success
- An empty HTTP answer caused a `TypeError`. It is now an `InvalidResponseException`
- A redirect made PHP send the whole request again, credentials included, up to 20 times and to any host. A request is no longer redirected
- A failure to load the WSDL was an unwrapped `SoapFault`. It is now a `ConnectionException`
- A success without a valid balance was shown as a balance of zero. It is now an `InvalidResponseException`
- A message or payment ID of an unexpected type caused a `TypeError` after the payment was made. A payment ID that is not text is `null`
- Mobile numbers and references ending in a line break, and amounts that are `NAN` or `INF`, are refused
- PHP's `precision` setting could change how an amount was sent, for example `0.29999999999999999` for `0.3`. The amount is now written exactly, whatever the setting is
- `queryCustomerPayment()` refuses an empty reference
- A configuration value of the wrong type is a `ValidationException` instead of a `TypeError`

### Added

- `PaymentOutcome` and `getOutcome()`, on the package exceptions, `PaymentResponseDTO` and `CashDepositResponseDTO`, to tell a payment that was not made from one that may have been
- `timeout` configuration value: how many seconds to wait for an answer
- `CGrateServiceInterface`, so applications can use a fake in their tests
- `InvalidResponseException::getResponseMessage()`, and the received code in the message when it is unknown
- `CashDepositResponseDTO::$sentReference`, also in `toArray()`. Store it with the rest, so a stored deposit keeps its outcome
- `CommonValidator::isValidAmount()`
- Automated tests, static analysis and code style checks

### Changed

- The password is hidden from stack traces of the package
- The specification is no longer part of the Composer download

## 2.0.3 - 2026-04-10

### Fixed

- `BalanceResponseDTO::toArray()` was returning the enum description instead of the raw API response message
- Wrong error message in `processCashDeposit()` catch block (was "reverse customer payment")
- Undefined offset warning in `getCustomerIssuerName()` when input does not match the regex
- `ValidationException` was incorrectly placed inside the `SoapFault` try/catch in `processCustomerPayment()` and `processCashDeposit()`; it now propagates directly to the caller
- `ConfigValidator` URL checks were accessing `$config['endpoint']` before confirming the key exists, causing PHP 8 warnings on missing keys
- Whitespace-only strings (e.g. `"   "`) were passing `ConfigValidator` required field checks
- `CGrateException::getResponseCode()` declared `?int` but never returned null; corrected to `int`
- `validateResponse()` only checked for property existence, not that `->return` is non-null
- `getAvailableCashDepositIssuers()` had an unreachable `?? []` fallback after a validated response

### Security

- XML injection: credentials are now XML-escaped (`htmlspecialchars` with `ENT_XML1 | ENT_QUOTES`) in `ConfigValidator::prepareForValidation()` before being used in the SOAP security header
- Production endpoint now enforced to use HTTPS; HTTP is only permitted in test mode
- SSRF mitigation: endpoint and testEndpoint URLs are validated against a domain allowlist (`543.cgrate.co.zm`, `test.543.cgrate.co.zm`)
- `SoapFault` messages are no longer forwarded directly into `ConnectionException` to prevent leaking internal infrastructure details
- WSDL caching changed from `WSDL_CACHE_NONE` to `WSDL_CACHE_DISK` in production mode to reduce WSDL re-fetch exposure

### Changed

- Mobile number validation (`260XXXXXXXXX` format) and reference validation are now centralised in a new `CommonValidator` class; both validators delegate to it
- Transaction and deposit references now have a maximum length of 50 characters enforced in validation
- `ConfigValidator` is now `final`, consistent with other validators
- `ConfigValidator` trims all string config values as part of `prepareForValidation()`, and returns the cleaned config
- `CGrateService` now uses a private `callSoap()` helper to eliminate repeated try/catch + response validation boilerplate across all SOAP methods
- `getAvailableCashDepositIssuers()` now validates that the returned array is non-empty and contains only non-empty strings; return type narrowed to `string[]`
- All response DTOs (`BalanceResponseDTO`, `PaymentResponseDTO`, `CashDepositResponseDTO`) now use null-safe fallbacks (`?? 0`, `?? ''`) in `fromResponse()` for `responseCode` and `responseMessage`

## 2.0.2 - 2025-07-16

- Added getAvailableCashDepositIssuers method to the list of all the valid cash deposit issuer
- Added processCashDeposit method to process cash deposit
- Added queryCustomerPayment method to query the customer payment status
- Removed invalid queryTransactionStatus and reverseCustomerPayment method

## 2.0.1 - 2025-05-12

- Fixed namespace inconsistency in ResponseCode enum (Cgrate → CGrate)
- Corrected getEndpoint() method to check testMode flag instead of testEndpoint
- Enhanced validation in ConfigValidator to properly handle testMode
- Added proper null checks for balance value in displayBalance()
- Fixed parameter validation to better handle missing values
- Improved exception classes with better typing and detailed descriptions

## 2.0.0 - 2025-05-12

- Upgrade package to support php 8.2 and above

### Changed

- Converted ResponseCode class to a proper PHP 8.2 Enum (BackedEnum)
- Upgraded all DTOs to use PHP 8.2 readonly classes with public properties
- Renamed namespace from `Cgrate\Php` to `CGrate\Php` for consistency
- Made class inheritance more explicit with final classes where appropriate
- Added proper property promotion in class constructors
- Updated parameter naming for consistency across the codebase
- Enhanced error messages for better debugging
- Improved method signatures with more specific types

### Fixed

- Fixed incorrect endpoint resolution in getEndpoint() method
- Fixed PHP 8.2 compatibility issues throughout the codebase
- Standardized exception handling with more specific error messages

## 1.0.0 - 2025-05-09

### Added

- Initial release
- Support for CGrate payment service integration for core php
- Core functionality:
  - Get account balance
  - Process customer payments
  - Query transaction status
  - Reverse payments
- Comprehensive exception handling
- Data Transfer Objects for convenient API interaction
- Validation for payment requests
- WS-Security authentication for SOAP API
- Detailed documentation and usage examples

<?php

declare(strict_types=1);

namespace CGrate\Php\Tests;

use CGrate\Php\Config\CGrateConfig;
use CGrate\Php\DTOs\BalanceResponseDTO;
use CGrate\Php\DTOs\CashDepositRequestDTO;
use CGrate\Php\DTOs\CashDepositResponseDTO;
use CGrate\Php\DTOs\PaymentRequestDTO;
use CGrate\Php\DTOs\PaymentResponseDTO;
use CGrate\Php\Enums\PaymentOutcome;
use CGrate\Php\Enums\ResponseCode;
use CGrate\Php\Exceptions\ValidationException;
use CGrate\Php\Services\CGrateService;
use CGrate\Php\Support\ErrorOutcome;
use CGrate\Php\Validation\CashDepositValidator;
use CGrate\Php\Validation\CommonValidator;
use CGrate\Php\Validation\ConfigValidator;
use CGrate\Php\Validation\PaymentValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValuesTest extends TestCase
{
    public function test_only_a_whole_number_is_a_known_code(): void
    {
        $this->assertSame(ResponseCode::SUCCESS, ResponseCode::fromValue(0));
        $this->assertSame(ResponseCode::SUCCESS, ResponseCode::fromValue('0'));
        $this->assertSame(ResponseCode::INVALID_MSISDN, ResponseCode::fromValue('7'));

        foreach ([null, '', ' ', 'abc', '0abc', '0.5', 0.0, false, [], 999] as $value) {
            $this->assertSame(ResponseCode::UNKNOWN, ResponseCode::fromValue($value), var_export($value, true));
        }

        $this->assertTrue(ResponseCode::SUCCESS->is('0'));
        $this->assertFalse(ResponseCode::SUCCESS->is(''));
    }

    public function test_an_answer_without_a_code_is_not_a_success(): void
    {
        $this->assertFalse(PaymentResponseDTO::fromResponse([])->isSuccessful());
        $this->assertFalse(BalanceResponseDTO::fromResponse(['balance' => '5'])->isSuccessful());
        $this->assertFalse(CashDepositResponseDTO::fromResponse(['responseCode' => ''])->isSuccessful());
    }

    public function test_unexpected_types_do_not_stop_a_paid_answer(): void
    {
        $dto = PaymentResponseDTO::fromResponse(['responseCode' => 0, 'responseMessage' => null, 'paymentID' => 'PAY-1']);

        $this->assertSame('', $dto->responseMessage);
        $this->assertSame(PaymentOutcome::PAID, $dto->getOutcome());
    }

    public function test_only_text_is_a_payment_id(): void
    {
        foreach ([true, false, 12345, 1.5, [], ' ', "\u{00a0}", "\u{200b}", null] as $id) {
            $dto = PaymentResponseDTO::fromResponse(['responseCode' => 0, 'paymentID' => $id]);

            $this->assertSame(PaymentOutcome::UNCLEAR, $dto->getOutcome(), var_export($id, true));
        }
    }

    public function test_the_outcome_survives_being_stored_as_an_array(): void
    {
        foreach (['OTHER' => PaymentOutcome::UNCLEAR, 'CD-1' => PaymentOutcome::PAID, '' => PaymentOutcome::PAID] as $received => $outcome) {
            $deposit = CashDepositResponseDTO::fromResponse(['responseCode' => 0, 'depositorReference' => $received], 'CD-1');

            $this->assertSame($outcome, $deposit->getOutcome());
            $this->assertEquals($deposit, CashDepositResponseDTO::fromResponse($deposit->toArray()));
        }

        foreach ([['paymentID' => 'PAY-1'], ['paymentID' => true], []] as $answer) {
            $payment = PaymentResponseDTO::fromResponse(['responseCode' => 0] + $answer);

            $this->assertEquals($payment, PaymentResponseDTO::fromResponse($payment->toArray()));
        }
    }

    public function test_a_success_without_a_payment_id_is_unclear(): void
    {
        $dto = PaymentResponseDTO::fromResponse(['responseCode' => 0]);

        $this->assertTrue($dto->isSuccessful());
        $this->assertSame(PaymentOutcome::UNCLEAR, $dto->getOutcome());
    }

    public function test_only_documented_codes_prove_that_no_money_was_moved(): void
    {
        foreach (ResponseCode::cases() as $code) {
            $refused = in_array($code, [ResponseCode::INSUFFICIENT_BALANCE, ResponseCode::INVALID_MSISDN], true);

            $this->assertSame($refused, ErrorOutcome::ofCharge($code)->isNoMoneyMoved(), $code->name);
            $this->assertFalse(ErrorOutcome::ofQuery($code)->isNoMoneyMoved(), $code->name);
            $this->assertNotSame(PaymentOutcome::PAID, ErrorOutcome::ofCharge($code), $code->name);
        }

        $this->assertSame(PaymentOutcome::NOT_FOUND, ErrorOutcome::ofQuery(ResponseCode::TRANSACTION_NOT_FOUND));
        $this->assertFalse(PaymentOutcome::NOT_FOUND->isNoMoneyMoved());
    }

    public function test_an_unknown_balance_is_not_zero(): void
    {
        $known = BalanceResponseDTO::fromResponse(['responseCode' => 0, 'balance' => '0']);
        $this->assertSame(0.0, $known->formatBalance());
        $this->assertSame('ZMW 0.00', $known->displayBalance());

        $unknown = BalanceResponseDTO::fromResponse(['responseCode' => 0, 'balance' => '1e999']);
        $this->assertNull($unknown->formatBalance());
        $this->assertNull($unknown->toArray()['balance']);
        $this->assertSame('Unavailable', $unknown->displayBalance());
    }

    public function test_amounts(): void
    {
        foreach ([0.01, 10.5, 10.55, 0.1 + 0.2, 1.1 * 3, 19.99 * 100, 9999999.99] as $amount) {
            $this->assertTrue(CommonValidator::isValidAmount($amount), (string) $amount);
        }

        foreach ([1e-9, 0.001, 0.009, 10.555, 10.0001, 0.0, -1.0, NAN, INF] as $amount) {
            $this->assertFalse(CommonValidator::isValidAmount($amount), var_export($amount, true));
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function issuers(): array
    {
        return [
            'known' => ['Airtel', true],
            'empty' => ['', false],
            'the unknown issuer with spaces' => [" unknown Issuer\u{00a0}", false],
            'the unknown issuer with spaces inside' => ["Unknown \u{00a0} Issuer", false],
            'spaces' => ["  \u{00a0}", false],
            'the unknown issuer of the helper' => [CGrateService::getCustomerIssuerName('260650000000'), false],
        ];
    }

    #[DataProvider('issuers')]
    public function test_a_cash_deposit_needs_an_issuer(string $issuer, bool $valid): void
    {
        $errors = [];

        try {
            CashDepositValidator::validate(CashDepositRequestDTO::create(10.5, '260970000000', $issuer, 'CD-1'));
        } catch (ValidationException $e) {
            $errors = array_keys($e->errors());
        }

        $this->assertSame($valid ? [] : ['issuerName'], $errors);
    }

    public function test_every_code_of_the_specification_is_known(): void
    {
        foreach ([0, 1, ...range(6, 10), ...range(31, 37), ...range(51, 56), 101, 102, ...range(151, 154)] as $code) {
            $this->assertNotSame(ResponseCode::UNKNOWN, ResponseCode::fromValue($code), (string) $code);
        }
    }

    public function test_numbers_and_references(): void
    {
        $this->assertTrue(CommonValidator::isValidMobileNumber('260970000000'));
        $this->assertFalse(CommonValidator::isValidMobileNumber("260970000000\n"));
        $this->assertFalse(CommonValidator::isValidMobileNumber('0970000000'));
        $this->assertTrue(CommonValidator::isValidReference(str_repeat('a', 50)));
        $this->assertFalse(CommonValidator::isValidReference(str_repeat('a', 51)));
        $this->assertFalse(CommonValidator::isValidReference("ORDER-1\n"));
        $this->assertFalse(CommonValidator::isValidReference(''));

        foreach ([NAN, INF, -1.0, 0.0] as $amount) {
            try {
                PaymentValidator::validate(new PaymentRequestDTO($amount, '260970000000', 'ORDER-1'));
                $this->fail("{$amount} was accepted");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('transactionAmount', $e->errors());
            }
        }
    }

    public function test_generated_references(): void
    {
        $reference = CGrateService::generateTransactionReference('ORDER-');

        $this->assertMatchesRegularExpression('/^ORDER-\d+-[0-9a-f]{12}$/', $reference);
        $this->assertTrue(CommonValidator::isValidReference($reference));
        $this->assertTrue(CommonValidator::isValidReference(CGrateService::generateTransactionReference(str_repeat('a', 24))));

        foreach (['50%d', 'ORDER_1', str_repeat('a', 25)] as $prefix) {
            try {
                CGrateService::generateTransactionReference($prefix);
                $this->fail("{$prefix} was accepted");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('prefix', $e->errors());
            }
        }
    }

    public function test_issuer_names(): void
    {
        $this->assertSame('Airtel', CGrateService::getCustomerIssuerName('260970000000'));
        $this->assertSame('MTN', CGrateService::getCustomerIssuerName('0760000000'));
        $this->assertSame('Zamtel', CGrateService::getCustomerIssuerName('260950000000'));
        $this->assertSame('Unknown Issuer', CGrateService::getCustomerIssuerName('260650000000'));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidConfigs(): array
    {
        return [
            'no username' => [['username' => ' '], 'username'],
            'username that is not a string' => [['username' => 123], 'username'],
            'live over http' => [['endpoint' => 'http://543.cgrate.co.zm/'], 'endpoint'],
            'other host' => [['endpoint' => 'https://example.com/'], 'endpoint'],
            'other test host' => [['testEndpoint' => 'http://127.0.0.1/'], 'testEndpoint'],
            'test mode that is not a boolean' => [['testMode' => 'false'], 'testMode'],
            'test mode that is null' => [['testMode' => null], 'testMode'],
            'options that are not an array' => [['options' => 'bad'], 'options'],
            'timeout that is text' => [['timeout' => '12'], 'timeout'],
            'no time to answer' => [['timeout' => 0], 'timeout'],
        ];
    }

    /** @param  array<string, mixed>  $change */
    #[DataProvider('invalidConfigs')]
    public function test_an_invalid_config_is_refused(array $change, string $key): void
    {
        try {
            new CGrateService($change + CGrateConfig::create('user', 'secret'));
            $this->fail('The config was accepted');
        } catch (ValidationException $e) {
            $this->assertSame([$key], array_keys($e->errors()));
        }
    }

    public function test_a_config_of_an_older_version_still_works(): void
    {
        $config = CGrateConfig::create('user', 'secret', false, ['connection_timeout' => 5, 'exceptions' => false]);
        unset($config['timeout'], $config['testMode']);

        $valid = ConfigValidator::validate($config);

        $this->assertNull($valid['timeout']);
        $this->assertFalse($valid['testMode']);
        $this->assertSame(5, $valid['options']['connection_timeout']);
        $this->assertTrue($valid['options']['exceptions']);
    }
}

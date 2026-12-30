<?php

declare(strict_types=1);

namespace CGrate\Php\Tests;

use CGrate\Php\Config\CGrateConfig;
use CGrate\Php\Contracts\CGrateServiceInterface;
use CGrate\Php\DTOs\CashDepositRequestDTO;
use CGrate\Php\DTOs\PaymentRequestDTO;
use CGrate\Php\Enums\PaymentOutcome;
use CGrate\Php\Enums\ResponseCode;
use CGrate\Php\Exceptions\CGrateException;
use CGrate\Php\Exceptions\ConnectionException;
use CGrate\Php\Exceptions\InvalidResponseException;
use CGrate\Php\Exceptions\ValidationException;
use CGrate\Php\Services\CGrateService;
use CGrate\Php\Tests\Fake\FakeGateway;
use ErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CGrateServiceTest extends TestCase
{
    private FakeGateway $gateway;

    protected function setUp(): void
    {
        $this->gateway = new FakeGateway;
    }

    protected function tearDown(): void
    {
        $this->gateway->stop();
    }

    public function test_it_sends_a_payment_as_the_specification_describes(): void
    {
        $this->gateway->answerSoap('processCustomerPayment', '<return><responseCode>0</responseCode><responseMessage>Successful</responseMessage><paymentID>E23YMI4T5</paymentID></return>');

        $response = $this->service()->processCustomerPayment($this->payment());

        $this->assertTrue($response->isSuccessful());
        $this->assertSame(PaymentOutcome::PAID, $response->getOutcome());
        $this->assertSame('E23YMI4T5', $response->paymentID);
        $this->assertSame('Successful', $response->responseMessage);
        $this->assertSame('ORDER-1', $response->transactionReference);
        $this->assertSame(10.5, $response->transactionAmount);

        $this->assertCount(1, $this->gateway->requests());
        $body = $this->gateway->requests()[0]['body'];
        $this->assertStringContainsString('xmlns:ns1="http://konik.cgrate.com"', $body);
        $this->assertStringContainsString('<ns1:processCustomerPayment><transactionAmount>10.5</transactionAmount><customerMobile>260970000000</customerMobile><paymentReference>ORDER-1</paymentReference></ns1:processCustomerPayment>', $body);
        $this->assertStringContainsString('<wsse:Username>user</wsse:Username>', $body);
        $this->assertStringContainsString('#PasswordText">p&amp;ss&lt;</wsse:Password>', $body);
        $this->assertStringContainsString('soapenv:mustUnderstand="1"', $body);
    }

    public function test_rounding_noise_of_an_amount_is_not_sent(): void
    {
        $this->gateway->answerSoap('processCashDeposit', '<return><responseCode>0</responseCode></return>');
        $service = $this->service();

        $service->processCashDeposit(CashDepositRequestDTO::create(10.000000001, '260970000000', 'Airtel', 'CD-1'));
        $this->gateway->answerSoap('processCustomerPayment', '<return><responseCode>0</responseCode><paymentID>PAY-1</paymentID></return>');
        $response = $service->processCustomerPayment(PaymentRequestDTO::create(10.100000001, '260970000000', 'ORDER-1'));

        $this->assertSame(10.1, $response->transactionAmount);
        $this->assertStringContainsString('<transactionAmount>10</transactionAmount>', $this->gateway->requests()[0]['body']);
        $this->assertStringContainsString('<transactionAmount>10.1</transactionAmount>', $this->gateway->requests()[1]['body']);
    }

    public function test_the_precision_setting_of_php_does_not_change_the_amount(): void
    {
        $this->gateway->answerSoap('processCustomerPayment', '<return><responseCode>0</responseCode><paymentID>PAY-1</paymentID></return>');
        $before = (string) ini_get('precision');

        try {
            foreach (['17', '5'] as $precision) {
                ini_set('precision', $precision);
                $this->service()->processCustomerPayment(PaymentRequestDTO::create(1234567.89, '260970000000', 'ORDER-1'));
                $this->service()->processCustomerPayment(PaymentRequestDTO::create(0.3, '260970000000', 'ORDER-2'));
                $this->assertSame($precision, ini_get('precision'));
            }
        } finally {
            ini_set('precision', $before);
        }

        foreach ($this->gateway->requests() as $i => $request) {
            $amount = $i % 2 === 0 ? '1234567.89' : '0.3';
            $this->assertStringContainsString("<transactionAmount>{$amount}</transactionAmount>", $request['body']);
        }

        $this->assertCount(4, $this->gateway->requests());
    }

    /** @return array<string, array{string, string}> */
    public static function precisionsThatCanNotBeChanged(): array
    {
        return [
            'too low for the amount' => ['5', '1234567.89'],
            'low' => ['5', '0.3'],
            'the default of PHP' => ['14', '1234567.89'],
            'high' => ['17', '0.3'],
            'high, with a large amount' => ['17', '1234567.89'],
            'high, with a whole amount' => ['17', '100'],
        ];
    }

    #[DataProvider('precisionsThatCanNotBeChanged')]
    public function test_the_amount_is_exact_when_ini_set_is_disabled(string $precision, string $amount): void
    {
        $this->gateway->answerSoap('processCustomerPayment', '<return><responseCode>0</responseCode><paymentID>PAY-1</paymentID></return>');

        $output = shell_exec(implode(' ', array_map(escapeshellarg(...), [
            PHP_BINARY, '-d', 'disable_functions=ini_set', '-d', 'precision='.$precision,
            __DIR__.'/Fake/pay-without-ini-set.php', (string) $this->gateway->port, $amount,
        ])));

        $this->assertSame('paid', $output);
        $this->assertSame([$amount], array_map(
            fn (array $request): string => preg_match('~<transactionAmount>(.*?)<~', $request['body'], $match) === 1 ? $match[1] : '',
            $this->gateway->requests()
        ));
    }

    /** @return array<string, array{string}> */
    public static function answersWithoutAUsableCode(): array
    {
        return [
            'no code' => ['<return><responseMessage>Hello</responseMessage></return>'],
            'empty code' => ['<return><responseCode></responseCode></return>'],
            'code that is not a number' => ['<return><responseCode>abc</responseCode></return>'],
            'unknown code' => ['<return><responseCode>207</responseCode></return>'],
            'empty return' => ['<return></return>'],
            'no return' => [''],
        ];
    }

    #[DataProvider('answersWithoutAUsableCode')]
    public function test_an_answer_without_a_usable_code_is_never_a_success(string $xml): void
    {
        $calls = [
            'processCustomerPayment' => fn (CGrateService $s): mixed => $s->processCustomerPayment($this->payment()),
            'queryCustomerPayment' => fn (CGrateService $s): mixed => $s->queryCustomerPayment('ORDER-1'),
            'processCashDeposit' => fn (CGrateService $s): mixed => $s->processCashDeposit($this->deposit()),
            'getAccountBalance' => fn (CGrateService $s): mixed => $s->getAccountBalance(),
        ];

        foreach ($calls as $method => $call) {
            $this->gateway->answerSoap($method, $xml);
            $e = $this->failure(fn (): mixed => $call($this->service()));

            $this->assertSame(PaymentOutcome::UNCLEAR, $e->getOutcome(), $method);
            $this->assertSame(ResponseCode::UNKNOWN->value, $e->getResponseCode(), $method);
        }
    }

    public function test_an_empty_answer_is_an_invalid_response(): void
    {
        $this->gateway->answerWith('');

        $e = $this->failure(fn () => $this->service()->processCustomerPayment($this->payment()));

        $this->assertInstanceOf(InvalidResponseException::class, $e);
        $this->assertSame(PaymentOutcome::UNCLEAR, $e->getOutcome());
    }

    public function test_an_error_keeps_the_code_and_message(): void
    {
        $this->gateway->answerSoap('processCustomerPayment', '<return><responseCode>1</responseCode><responseMessage>No money left</responseMessage></return>');

        $e = $this->failure(fn () => $this->service()->processCustomerPayment($this->payment()));

        $this->assertInstanceOf(InvalidResponseException::class, $e);
        $this->assertSame(1, $e->getResponseCode());
        $this->assertSame('No money left', $e->getResponseMessage());
        $this->assertSame('CGrate API returned an error: Insufficient balance', $e->getMessage());
        $this->assertSame(PaymentOutcome::REFUSED, $e->getOutcome());
    }

    public function test_an_unknown_code_is_shown_in_the_message(): void
    {
        $this->gateway->answerSoap('queryCustomerPayment', '<return><responseCode>207</responseCode></return>');

        $e = $this->failure(fn () => $this->service()->queryCustomerPayment('ORDER-1'));

        $this->assertStringEndsWith('Unknown response code (207)', $e->getMessage());
    }

    public function test_a_reference_that_is_not_found(): void
    {
        $this->gateway->answerSoap('queryCustomerPayment', '<return><responseCode>105</responseCode></return>');

        $e = $this->failure(fn () => $this->service()->queryCustomerPayment('ORDER-1'));

        $this->assertSame(PaymentOutcome::NOT_FOUND, $e->getOutcome());
    }

    /** @return array<string, array{int, PaymentOutcome}> */
    public static function queryErrors(): array
    {
        return [
            'insufficient balance' => [1, PaymentOutcome::UNCLEAR],
            'general error' => [6, PaymentOutcome::UNCLEAR],
            'invalid number' => [7, PaymentOutcome::UNCLEAR],
            'invalid amount' => [11, PaymentOutcome::UNCLEAR],
            'daily limit' => [12, PaymentOutcome::UNCLEAR],
            'transaction failed' => [2, PaymentOutcome::UNCLEAR],
            'transaction rejected' => [3, PaymentOutcome::UNCLEAR],
            'transaction cancelled' => [5, PaymentOutcome::UNCLEAR],
            'not found' => [105, PaymentOutcome::NOT_FOUND],
        ];
    }

    #[DataProvider('queryErrors')]
    public function test_a_query_error_is_only_about_the_payment_when_the_code_says_so(int $code, PaymentOutcome $outcome): void
    {
        $this->gateway->answerSoap('queryCustomerPayment', "<return><responseCode>{$code}</responseCode></return>");

        $e = $this->failure(fn () => $this->service()->queryCustomerPayment('ORDER-1'));

        $this->assertSame($code, $e->getResponseCode());
        $this->assertSame($outcome, $e->getOutcome());
    }

    public function test_the_stream_context_of_the_caller_is_used_but_not_changed(): void
    {
        $context = stream_context_create(['http' => ['max_redirects' => 7, 'header' => 'X-Mine: 1']]);
        $before = stream_context_get_params($context);
        $this->gateway->answerWith('', 307, ['Location: http://other.example.test/']);

        $this->failure(fn () => $this->service(['stream_context' => $context])->processCustomerPayment($this->payment()));

        $this->assertSame($before, stream_context_get_params($context));
        $this->assertCount(1, $this->gateway->requests());
        $this->assertSame('1', $this->gateway->requests()[0]['mine']);
    }

    public function test_the_constructor_does_not_connect(): void
    {
        $service = $this->service(['proxy_port' => FakeGateway::freePort()]);

        $this->assertInstanceOf(CGrateServiceInterface::class, $service);
        $this->assertSame([], $this->gateway->requests());
    }

    public function test_a_payment_is_not_sent_when_the_service_is_down(): void
    {
        $service = $this->service(['proxy_port' => FakeGateway::freePort()]);

        $e = $this->failure(fn () => $service->processCustomerPayment($this->payment()));

        $this->assertInstanceOf(ConnectionException::class, $e);
        $this->assertSame(PaymentOutcome::NOT_SENT, $e->getOutcome());
    }

    public function test_a_payment_is_not_sent_when_the_service_goes_down_later(): void
    {
        $this->gateway->answerSoap('getAccountBalance', '<return><responseCode>0</responseCode><balance>96469.06</balance></return>');
        $service = $this->service();
        $this->assertSame(96469.06, $service->getAccountBalance()->balance);

        $this->gateway->stop();
        $e = $this->failure(fn () => $service->processCustomerPayment($this->payment()));

        $this->assertInstanceOf(ConnectionException::class, $e);
        $this->assertSame(PaymentOutcome::NOT_SENT, $e->getOutcome());
    }

    public function test_a_query_that_is_not_sent_says_nothing_about_the_payment(): void
    {
        $service = $this->service(['proxy_port' => FakeGateway::freePort()]);

        $this->assertSame(PaymentOutcome::UNCLEAR, $this->failure(fn () => $service->queryCustomerPayment('ORDER-1'))->getOutcome());
        $this->assertSame(PaymentOutcome::UNCLEAR, $this->failure(fn () => $service->queryCustomerPayment(' '))->getOutcome());
    }

    public function test_warnings_turned_into_exceptions_are_wrapped(): void
    {
        set_error_handler(fn (int $level, string $message) => throw new ErrorException($message));

        try {
            $service = $this->service(['proxy_port' => FakeGateway::freePort()]);
            $e = $this->failure(fn () => $service->processCustomerPayment($this->payment()));
        } finally {
            restore_error_handler();
        }

        $this->assertSame(PaymentOutcome::NOT_SENT, $e->getOutcome());
    }

    public function test_a_server_error_is_unclear_and_not_repeated(): void
    {
        $this->gateway->answerWith('Oops', 500);

        $e = $this->failure(fn () => $this->service()->processCustomerPayment($this->payment()));

        $this->assertInstanceOf(ConnectionException::class, $e);
        $this->assertSame(PaymentOutcome::UNCLEAR, $e->getOutcome());
        $this->assertCount(1, $this->gateway->requests());
    }

    /** @return array<string, array{string, string[]}> */
    public static function answersThatLookLikeAConnectFailure(): array
    {
        $fault = fn (string $code): string => '<env:Envelope xmlns:env="http://schemas.xmlsoap.org/soap/envelope/"><env:Body><env:Fault><faultcode>'.$code.'</faultcode><faultstring>Could not connect to host</faultstring></env:Fault></env:Body></env:Envelope>';

        return [
            'fault' => [$fault('env:Server'), ['Content-Type: text/xml']],
            'fault with the code of PHP' => [$fault('HTTP'), ['Content-Type: text/xml']],
            'HTTP status text' => ['Oops', ['HTTP/1.1 500 Could not connect to host']],
        ];
    }

    /** @param  string[]  $headers */
    #[DataProvider('answersThatLookLikeAConnectFailure')]
    public function test_an_answer_can_not_look_like_a_payment_that_was_not_sent(string $body, array $headers): void
    {
        $this->gateway->answerWith($body, 500, $headers);

        $e = $this->failure(fn () => $this->service()->processCustomerPayment($this->payment()));

        $this->assertInstanceOf(ConnectionException::class, $e);
        $this->assertSame('Could not connect to host', $e->getPrevious()?->getMessage());
        $this->assertSame(PaymentOutcome::UNCLEAR, $e->getOutcome());
        $this->assertCount(1, $this->gateway->requests());
    }

    public function test_a_failed_connection_after_the_wsdl_is_known_is_not_sent(): void
    {
        $this->gateway->answerSoap('getAccountBalance', '<return><responseCode>0</responseCode><balance>5</balance></return>');
        $service = $this->service(['cache_wsdl' => WSDL_CACHE_MEMORY]);
        $service->getAccountBalance();

        $this->gateway->stop();
        $e = $this->failure(fn () => $service->processCustomerPayment($this->payment()));

        $this->assertSame('Could not connect to host', $e->getPrevious()?->getMessage());
        $this->assertSame(PaymentOutcome::NOT_SENT, $e->getOutcome());
    }

    public function test_the_service_can_be_used_again_after_a_failure(): void
    {
        $service = $this->service();
        $this->gateway->answerWith('Oops', 500);
        $this->failure(fn () => $service->processCustomerPayment($this->payment()));

        $this->gateway->answerSoap('queryCustomerPayment', '<return><responseCode>0</responseCode><paymentID>PAY-1</paymentID></return>');
        $this->assertSame(PaymentOutcome::PAID, $service->queryCustomerPayment('ORDER-1')->getOutcome());

        $this->gateway->answerSoap('queryCustomerPayment', '<return><responseCode>0</responseCode></return>');
        $this->assertSame(PaymentOutcome::UNCLEAR, $service->queryCustomerPayment('ORDER-1')->getOutcome());

        $this->gateway->answerSoap('processCustomerPayment', '<return><responseCode>0</responseCode><paymentID>PAY-2</paymentID></return>');
        $this->assertSame('PAY-2', $service->processCustomerPayment($this->payment())->paymentID);
        $this->assertCount(4, $this->gateway->requests());
    }

    public function test_a_success_without_a_real_balance_is_an_invalid_response(): void
    {
        foreach (['', '<balance>oops</balance>', '<balance>1e999</balance>'] as $balance) {
            $this->gateway->answerSoap('getAccountBalance', "<return><responseCode>0</responseCode>{$balance}</return>");

            $this->assertInstanceOf(InvalidResponseException::class, $this->failure(fn () => $this->service()->getAccountBalance()), $balance);
        }
    }

    public function test_a_redirect_does_not_send_the_payment_again(): void
    {
        $this->gateway->answerWith('', 307, ['Location: http://other.example.test/']);

        $e = $this->failure(fn () => $this->service()->processCustomerPayment($this->payment()));

        $this->assertSame(PaymentOutcome::UNCLEAR, $e->getOutcome());
        $this->assertCount(1, $this->gateway->requests());
    }

    public function test_the_timeout_limits_the_wait_and_is_put_back(): void
    {
        $this->gateway->answerWith('', delay: 3);
        $before = ini_get('default_socket_timeout');
        $start = microtime(true);

        $e = $this->failure(fn () => $this->service(timeout: 1)->processCustomerPayment($this->payment()));

        $this->assertLessThan(2.5, microtime(true) - $start);
        $this->assertInstanceOf(ConnectionException::class, $e);
        $this->assertSame(PaymentOutcome::UNCLEAR, $e->getOutcome());
        $this->assertSame($before, ini_get('default_socket_timeout'));
        $this->assertCount(1, $this->gateway->requests());
    }

    public function test_an_invalid_payment_is_not_sent(): void
    {
        $e = $this->failure(fn () => $this->service()->processCustomerPayment(new PaymentRequestDTO(0, '260970000000', 'ORDER-1')));

        $this->assertInstanceOf(ValidationException::class, $e);
        $this->assertArrayHasKey('transactionAmount', $e->errors());
        $this->assertSame(PaymentOutcome::NOT_SENT, $e->getOutcome());
        $this->assertSame([], $this->gateway->requests());
    }

    public function test_cash_deposit(): void
    {
        $this->gateway->answerSoap('processCashDeposit', '<return><responseCode>0</responseCode><responseMessage>Successful</responseMessage></return>');

        $response = $this->service()->processCashDeposit($this->deposit());

        $this->assertTrue($response->isSuccessful());
        $this->assertSame('CD-1', $response->depositorReference);
        $this->assertSame(PaymentOutcome::PAID, $response->getOutcome());
        $this->assertStringContainsString('<issuerName>Airtel</issuerName>', $this->gateway->requests()[0]['body']);
    }

    public function test_a_cash_deposit_with_another_reference_is_unclear(): void
    {
        $this->gateway->answerSoap('processCashDeposit', '<return><responseCode>0</responseCode><depositorReference>OTHER</depositorReference></return>');

        $response = $this->service()->processCashDeposit($this->deposit());

        $this->assertSame('OTHER', $response->depositorReference);
        $this->assertSame('CD-1', $response->sentReference);
        $this->assertSame(PaymentOutcome::UNCLEAR, $response->getOutcome());
    }

    public function test_the_timeout_is_put_back_after_a_success(): void
    {
        $before = ini_get('default_socket_timeout');
        $this->gateway->answerSoap('getAccountBalance', '<return><responseCode>0</responseCode><balance>5</balance></return>');

        $this->service(timeout: 7)->getAccountBalance();

        $this->assertSame($before, ini_get('default_socket_timeout'));
    }

    public function test_cash_deposit_issuers(): void
    {
        $this->gateway->answerSoap('getAvailableCashDepositIssuers', '<return>Airtel</return><return>MTN</return>');
        $this->assertSame(['Airtel', 'MTN'], $this->service()->getAvailableCashDepositIssuers());

        $this->gateway->answerSoap('getAvailableCashDepositIssuers', '<return>Airtel</return>');
        $this->assertSame(['Airtel'], $this->service()->getAvailableCashDepositIssuers());

        $this->gateway->answerSoap('getAvailableCashDepositIssuers', '');
        $this->assertInstanceOf(InvalidResponseException::class, $this->failure(fn () => $this->service()->getAvailableCashDepositIssuers()));
    }

    /** @param  array<string, mixed>  $options */
    private function service(array $options = [], ?int $timeout = null): CGrateService
    {
        return new CGrateService(CGrateConfig::create(
            'user',
            'p&ss<',
            true,
            $options + ['proxy_host' => '127.0.0.1', 'proxy_port' => $this->gateway->port],
            $timeout
        ));
    }

    private function payment(): PaymentRequestDTO
    {
        return PaymentRequestDTO::create(10.5, '260970000000', 'ORDER-1');
    }

    private function deposit(): CashDepositRequestDTO
    {
        return CashDepositRequestDTO::create(10.5, '260970000000', 'Airtel', 'CD-1');
    }

    /** @param  callable(): mixed  $call */
    private function failure(callable $call): CGrateException
    {
        try {
            @$call(); // PHP also warns about a refused connection
        } catch (CGrateException $e) {
            return $e;
        }

        $this->fail('No package exception was thrown');
    }
}

<?php

declare(strict_types=1);

/**
 * Sends one payment to the fake gateway and prints the outcome. Run by a test in a PHP of its own,
 * because ini_set() can only be disabled when PHP starts.
 */

use CGrate\Php\Config\CGrateConfig;
use CGrate\Php\DTOs\PaymentRequestDTO;
use CGrate\Php\Exceptions\CGrateException;
use CGrate\Php\Services\CGrateService;

require dirname(__DIR__, 2).'/vendor/autoload.php';

[, $port, $amount] = $_SERVER['argv'];

$service = new CGrateService(CGrateConfig::create('user', 'secret', true, [
    'proxy_host' => '127.0.0.1',
    'proxy_port' => (int) $port,
]));

try {
    $outcome = $service->processCustomerPayment(PaymentRequestDTO::create((float) $amount, '260970000000', 'ORDER-1'))->getOutcome();
} catch (CGrateException $e) {
    $outcome = $e->getOutcome();
}

echo function_exists('ini_set') ? 'ini_set is not disabled' : $outcome->value;

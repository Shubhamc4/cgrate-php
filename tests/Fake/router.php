<?php

declare(strict_types=1);

/**
 * Stands in for the 543 service. The SOAP client uses it as its proxy, so no test reaches the
 * real one. Run by FakeGateway, which says in answer.json what to answer.
 */
$folder = (string) getenv('FAKE_GATEWAY_FOLDER');

if (PHP_SAPI !== 'cli-server' || ! is_dir($folder)) {
    exit(1);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: text/xml');
    readfile(__DIR__.'/konik.wsdl');
    exit;
}

file_put_contents($folder.'/requests.log', json_encode([
    'uri' => $_SERVER['REQUEST_URI'],
    'body' => file_get_contents('php://input'),
    'mine' => $_SERVER['HTTP_X_MINE'] ?? null,
])."\n", FILE_APPEND);

$answer = json_decode((string) file_get_contents($folder.'/answer.json'), true);

usleep((int) ($answer['delay'] * 1_000_000));
http_response_code($answer['status']);

foreach ($answer['headers'] as $header) {
    header($header, true, $answer['status']);
}

echo $answer['body'];

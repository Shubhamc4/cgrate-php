<?php

declare(strict_types=1);

namespace CGrate\Php\Tests\Fake;

use RuntimeException;

/**
 * A local stand-in for the 543 service.
 */
final class FakeGateway
{
    public readonly int $port;

    private string $folder;

    /** @var resource|null */
    private $process = null;

    public function __construct()
    {
        $this->folder = sys_get_temp_dir().'/cgrate-php-'.bin2hex(random_bytes(6));
        mkdir($this->folder);

        $this->port = self::freePort();
        $this->answerWith('');

        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:'.$this->port, __DIR__.'/router.php'],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['FAKE_GATEWAY_FOLDER' => $this->folder] + getenv()
        );

        if ($process === false) {
            throw new RuntimeException('The fake gateway did not start');
        }

        $this->process = $process;
        $this->waitUntilReady();
    }

    /** A port nothing listens on. */
    public static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0') ?: throw new RuntimeException('No free port');
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    /**
     * Answer the next requests with this body.
     *
     * @param  string[]  $headers
     */
    public function answerWith(string $body, int $status = 200, array $headers = [], float $delay = 0): void
    {
        file_put_contents($this->folder.'/answer.json', json_encode([
            'body' => $body,
            'status' => $status,
            'headers' => $headers,
            'delay' => $delay,
        ]));
    }

    /** Answer the next requests with a SOAP answer of the method, holding this XML. */
    public function answerSoap(string $method, string $xml): void
    {
        $this->answerWith(
            '<env:Envelope xmlns:env="http://schemas.xmlsoap.org/soap/envelope/"><env:Body>'
            ."<ns2:{$method}Response xmlns:ns2=\"http://konik.cgrate.com\">{$xml}</ns2:{$method}Response>"
            .'</env:Body></env:Envelope>',
            headers: ['Content-Type: text/xml']
        );
    }

    /**
     * The SOAP requests received, without the downloads of the WSDL.
     *
     * @return list<array{uri: string, body: string, mine: string|null}>
     */
    public function requests(): array
    {
        $requests = [];

        foreach (is_file($this->folder.'/requests.log') ? file($this->folder.'/requests.log') ?: [] : [] as $line) {
            $request = json_decode($line, true);
            $requests[] = ['uri' => $request['uri'], 'body' => $request['body'], 'mine' => $request['mine']];
        }

        return $requests;
    }

    public function stop(): void
    {
        if ($this->process !== null) {
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }

        array_map(unlink(...), glob($this->folder.'/*') ?: []);
        is_dir($this->folder) && rmdir($this->folder);
    }

    private function waitUntilReady(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', $this->port);

            if ($socket !== false) {
                fclose($socket);

                return;
            }

            usleep(50_000);
        }

        $this->stop();

        throw new RuntimeException('The fake gateway did not start');
    }
}

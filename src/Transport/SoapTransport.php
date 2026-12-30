<?php

declare(strict_types=1);

namespace CGrate\Php\Transport;

use CGrate\Php\Enums\PaymentOutcome;
use CGrate\Php\Exceptions\ConnectionException;
use CGrate\Php\Exceptions\InvalidResponseException;
use RuntimeException;
use SensitiveParameter;
use SoapClient;
use SoapFault;
use SoapHeader;
use SoapVar;
use Throwable;

/**
 * Sends requests to the CGrate SOAP service. A request is sent once and never repeated.
 *
 * @internal
 */
final class SoapTransport
{
    private ?SoapClient $client = null;

    /**
     * @param  array{username:string,password:string,endpoint:string,testEndpoint:string,testMode:bool,
     * timeout:int|null,options:array<string,mixed>}  $config  The validated configuration
     */
    public function __construct(
        #[SensitiveParameter]
        private readonly array $config
    ) {}

    /**
     * Call a method that does not move money.
     *
     * @param  array<string, mixed>  $params
     * @return array<array-key, mixed> The content of the answer
     *
     * @throws ConnectionException If the request fails
     * @throws InvalidResponseException If the answer has no content
     */
    public function ask(string $method, string $errorContext, array $params = []): array
    {
        return $this->send($method, $errorContext, $params, PaymentOutcome::UNCLEAR);
    }

    /**
     * Call a method that moves money. A failure tells if the request was sent.
     *
     * @param  array<string, mixed>  $params
     * @return array<array-key, mixed> The content of the answer
     *
     * @throws ConnectionException If the request fails
     * @throws InvalidResponseException If the answer has no content
     */
    public function charge(string $method, string $errorContext, array $params): array
    {
        // A used client still holds the headers of its last request, see wasNeverSent()
        $this->client = null;

        return $this->send($method, $errorContext, $params, PaymentOutcome::NOT_SENT);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  PaymentOutcome  $ifNotSent  What it means for the money when the request was never sent
     * @return array<array-key, mixed>
     */
    private function send(string $method, string $errorContext, array $params, PaymentOutcome $ifNotSent): array
    {
        $params = array_map(fn (mixed $value): mixed => is_float($value) ? $this->amount($value) : $value, $params);
        $timeout = null;
        $client = null;

        // An application may turn PHP warnings into exceptions, so not only a SoapFault can come out
        try {
            $timeout = $this->applyTimeout();
            $client = $this->client ??= $this->createClient();
            $response = $client->__soapCall($method, $params !== [] ? [$params] : []);
        } catch (Throwable $e) {
            throw ConnectionException::fromThrowable(
                $e,
                $errorContext,
                $client === null || $this->wasNeverSent($client, $e) ? $ifNotSent : PaymentOutcome::UNCLEAR
            );
        } finally {
            if ($timeout !== null) {
                ini_set('default_socket_timeout', $timeout);
            }
        }

        // An empty HTTP answer comes out of the SOAP client as null
        if (! is_object($response) || ! isset($response->return)) {
            throw InvalidResponseException::unexpectedFormat($errorContext);
        }

        return (array) $response->return;
    }

    /**
     * Check if a failed request provably never left.
     *
     * The text of the fault alone is no proof, because the service or a proxy can answer with the
     * same text. The client notes the headers of a request when it is connected and starts to send.
     */
    private function wasNeverSent(SoapClient $client, Throwable $e): bool
    {
        return $e instanceof SoapFault
            && $e->faultcode === 'HTTP'
            && $e->getMessage() === 'Could not connect to host'
            && $client->__getLastRequestHeaders() === null;
    }

    /**
     * The SOAP client has no option for how long it waits for an answer, it only follows the
     * default_socket_timeout setting of PHP.
     *
     * @return string|null The setting to put back, null when it was not changed
     *
     * @throws RuntimeException If the setting can not be changed
     */
    private function applyTimeout(): ?string
    {
        if ($this->config['timeout'] === null) {
            return null;
        }

        $before = function_exists('ini_set')
            ? ini_set('default_socket_timeout', (string) $this->config['timeout'])
            : false;

        if ($before === false) {
            throw new RuntimeException('The timeout can not be set, PHP does not allow to change default_socket_timeout');
        }

        return $before;
    }

    /**
     * Write an amount as text, with at most 2 decimal places. The SOAP client itself writes a float
     * with the precision setting of PHP, which can send 0.29999999999999999 for 0.3 or another amount.
     */
    private function amount(float $amount): SoapVar
    {
        return new SoapVar(rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.'), XSD_DECIMAL);
    }

    /**
     * Make the SOAP client, which downloads the WSDL.
     *
     * @throws SoapFault If the WSDL can not be loaded
     */
    private function createClient(): SoapClient
    {
        $wsseNs = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd';
        $securityXml = new SoapVar(
            '<wsse:Security xmlns:wsse="'.$wsseNs.'" xmlns:wsu="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-utility-1.0.xsd" soapenv:mustUnderstand="1" xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/">
                        <wsse:UsernameToken wsu:Id="UsernameToken-1">
                            <wsse:Username>'.$this->config['username'].'</wsse:Username>
                            <wsse:Password Type="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-username-token-profile-1.0#PasswordText">'.$this->config['password'].'</wsse:Password>
                        </wsse:UsernameToken>
                    </wsse:Security>',
            XSD_ANYXML
        );

        $endpoint = $this->config['testMode'] ? $this->config['testEndpoint'] : $this->config['endpoint'];

        // An own copy, because the redirect limit below must not reach other requests of the caller
        $given = $this->config['options']['stream_context'] ?? null;
        $params = $given !== null ? stream_context_get_params($given) : [];
        $context = stream_context_create($params['options'] ?? [], array_diff_key($params, ['options' => true]));

        $client = new SoapClient(
            $endpoint,
            // Without trace the client does not note the headers, see wasNeverSent()
            ['stream_context' => $context, 'trace' => true] + $this->config['options'] + ['location' => $endpoint]
        );

        // On a redirect PHP sends the whole request again, credentials included, to any host.
        // Set after the WSDL is loaded, which may be redirected.
        stream_context_set_option($context, 'http', 'max_redirects', 1);

        $client->__setSoapHeaders(
            [new SoapHeader($wsseNs, 'Security', $securityXml, true)]
        );

        return $client;
    }
}

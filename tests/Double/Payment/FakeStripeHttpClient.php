<?php

namespace App\Tests\Double\Payment;

use Stripe\HttpClient\ClientInterface;

/**
 * HTTP layer of the Stripe SDK answering canned responses: records every
 * request the SDK sends (method, URL, headers, parameters).
 */
final class FakeStripeHttpClient implements ClientInterface
{
    /** @var list<array{method: string, url: string, headers: list<string>, params: array<mixed>}> */
    public array $requests = [];

    /**
     * @param list<array{int, array<string, mixed>}> $responses status and JSON body of each response, in order
     */
    public function __construct(
        private array $responses = [],
    ) {
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $this->requests[] = ['method' => strtoupper((string) $method), 'url' => (string) $absUrl, 'headers' => array_values($headers), 'params' => $params];
        [$status, $body] = array_shift($this->responses) ?? [500, ['error' => ['message' => 'No canned response.']]];

        return [json_encode($body, JSON_THROW_ON_ERROR), $status, []];
    }

    /**
     * The value of a header of the request $index, or null.
     */
    public function header(string $name, int $index = 0): ?string
    {
        foreach ($this->requests[$index]['headers'] as $header) {
            [$key, $value] = array_map('trim', explode(':', $header, 2)) + [1 => ''];
            if (strcasecmp($key, $name) === 0) {
                return $value;
            }
        }

        return null;
    }
}

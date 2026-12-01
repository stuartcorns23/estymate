<?php

namespace Tests\Fakes;

use Stripe\HttpClient\ClientInterface;

/**
 * Answers the Stripe SDK's HTTP requests from canned responses, keyed by "METHOD /path".
 */
class FakeStripeHttp implements ClientInterface
{
    /** @var list<array{method: string, path: string, params: array<string, mixed>}> */
    public array $requests = [];

    /**
     * @param  array<string, array<string, mixed>>  $responses
     */
    public function __construct(private array $responses = []) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = (string) parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = ['method' => strtoupper($method), 'path' => $path, 'params' => $params];

        $response = $this->responses[strtoupper($method).' '.$path] ?? null;

        if ($response === null) {
            return [json_encode(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => "No such object: {$path}"]]), 404, []];
        }

        return [json_encode($response), 200, []];
    }
}

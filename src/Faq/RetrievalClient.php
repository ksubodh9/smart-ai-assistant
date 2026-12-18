<?php

namespace Subodh\SmartAiAssistant\Faq;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use RuntimeException;

/**
 * HTTP calls to the retrieval service (smart-ai-retrieval). Failures are
 * RuntimeExceptions whose message never holds the user's text.
 */
class RetrievalClient
{
    public function __construct(
        private readonly Factory $http,
        private readonly string $url,
        private readonly ?string $token,
        private readonly float $timeout = 1.5,
        private readonly float $connectTimeout = 0.5,
        private readonly float $indexTimeout = 120,
    ) {
    }

    /**
     * @return array The decoded response
     *
     * @throws RuntimeException
     */
    public function search(string $text, string $domain, int $limit, ?string $locale): array
    {
        return $this->call('post', '/v1/search', array_filter([
            'text'   => $text,
            'kinds'  => ['faq'],
            'domain' => $domain,
            'limit'  => $limit,
            'locale' => $locale,
        ], fn ($value) => $value !== null), $this->timeout);
    }

    /**
     * Replace the whole FAQ index.
     *
     * @param  list<array<string, mixed>>  $entries  id, domain, question, variants
     *
     * @throws RuntimeException
     */
    public function replaceFaq(array $entries): array
    {
        return $this->call('put', '/v1/index/faq', ['entries' => $entries, 'mode' => 'replace'], $this->indexTimeout);
    }

    /**
     * Versions, switches and thresholds of the running service.
     *
     * @throws RuntimeException
     */
    public function info(): array
    {
        return $this->call('get', '/v1/info', [], $this->timeout);
    }

    private function call(string $method, string $path, array $payload, float $timeout): array
    {
        try {
            $response = $this->http->baseUrl(rtrim($this->url, '/'))
                ->withToken((string) $this->token)
                ->acceptJson()
                ->withOptions(['timeout' => $timeout, 'connect_timeout' => $this->connectTimeout])
                ->{$method}($path, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException("Retrieval service: no answer from {$this->url}{$path} in time.");
        }

        if (!$response->successful() || !is_array($response->json())) {
            $code = $response->json('error.code');

            throw new RuntimeException("Retrieval service: HTTP {$response->status()} from {$path}" . (is_string($code) ? " ({$code})" : '') . '.');
        }

        return $response->json();
    }
}

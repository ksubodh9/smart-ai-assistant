<?php

namespace Subodh\SmartAiAssistant\Faq;

use Illuminate\Contracts\Cache\Repository;
use RuntimeException;
use Subodh\SmartAiAssistant\Core\Contracts\FaqSearch;
use Subodh\SmartAiAssistant\Core\Data\FaqMatches;

/**
 * FAQ search through the retrieval service.
 *
 * Fails open: when the service is slow, down or not ready, the search says
 * "not available" and is not tried again for a short while, so users do not
 * wait for the timeout on every message. Each such pause is reported once.
 */
class HttpFaqSearch implements FaqSearch
{
    private const PAUSED = 'smart-ai-assistant:retrieval-paused';

    public function __construct(
        private readonly RetrievalClient $client,
        private readonly Repository $cache,
        private readonly string $domain,
        private readonly int $limit = 3,
        private readonly int $retryAfter = 30,
    ) {
    }

    public function search(string $text, ?string $locale = null): ?FaqMatches
    {
        if ($this->cache->get(self::PAUSED)) {
            return null;
        }

        try {
            $response = $this->client->search($text, $this->domain, $this->limit, $locale);
            $decision = $response['decision'] ?? null;

            if (!in_array($decision, [FaqMatches::ANSWER, FaqMatches::AMBIGUOUS, FaqMatches::NONE], true)) {
                throw new RuntimeException('Retrieval service: unknown decision in the response.');
            }
        } catch (RuntimeException $e) {
            if ($this->retryAfter > 0) {
                $this->cache->put(self::PAUSED, true, $this->retryAfter);
            }

            report($e);

            return null;
        }

        $ids = array_filter(array_column((array) ($response['results'] ?? []), 'id'), 'is_int');

        return new FaqMatches($decision, array_values(array_unique($ids)));
    }
}

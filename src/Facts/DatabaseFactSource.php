<?php

namespace Subodh\SmartAiAssistant\Facts;

use Subodh\SmartAiAssistant\Core\Contracts\FactSource;

/**
 * Current values from smart_ai_facts.
 */
class DatabaseFactSource implements FactSource
{
    public function __construct(private readonly FactManager $facts)
    {
    }

    public function current(array $keys): array
    {
        return $this->facts->current($keys)
            ->map(fn ($fact) => (array) $fact->texts)
            ->all();
    }
}

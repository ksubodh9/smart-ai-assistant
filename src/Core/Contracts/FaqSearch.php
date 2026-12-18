<?php

namespace Subodh\SmartAiAssistant\Core\Contracts;

use Subodh\SmartAiAssistant\Core\Data\FaqMatches;

/**
 * Finds the FAQ entries that match a message by meaning. It only returns ids
 * of entries this package stores, never text.
 */
interface FaqSearch
{
    /**
     * @param  string  $text  Already redacted
     * @param  string|null  $locale  The reply language, as a hint
     * @return FaqMatches|null Null when the search is not available; must not throw for that
     */
    public function search(string $text, ?string $locale = null): ?FaqMatches;
}

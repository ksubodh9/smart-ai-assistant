<?php

namespace Subodh\SmartAiAssistant\Core\Data;

/**
 * What an FAQ search found for a message.
 */
final class FaqMatches
{
    /** One entry answers the message */
    public const ANSWER = 'answer';
    /** Several entries may; ask the user */
    public const AMBIGUOUS = 'ambiguous';
    public const NONE = 'none';

    /**
     * @param  string  $decision  One of the constants
     * @param  list<int>  $ids  Knowledge base entry ids, best first
     */
    public function __construct(
        public readonly string $decision,
        public readonly array $ids = [],
    ) {
    }
}

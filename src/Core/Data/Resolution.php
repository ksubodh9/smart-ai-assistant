<?php

namespace Subodh\SmartAiAssistant\Core\Data;

/**
 * What a resolution strategy decided, before guards and serialization.
 */
final class Resolution
{
    public const ANSWERED = 'answered';
    public const UNRESOLVED = 'unresolved';
    public const CLARIFY = 'clarify';
    public const REFUSE = 'refuse';
    public const ESCALATE = 'escalate';
    public const EXIT = 'exit';
    // A known issue with the service was shown; the conversation status is left unchanged
    public const NOTICE = 'notice';
    // Checked, and still waiting for something outside the user's control
    public const PENDING = 'pending';
    // The user was asked which record they mean; the conversation status is left unchanged
    public const CHOOSE = 'choose';

    /**
     * @param  string  $source  Wire-format source, e.g. 'kb', 'unknown', 'greeting'
     * @param  array<string, string|null>  $answers  Text per language code, e.g. ['en' => '...', 'hi' => '...'];
     *         the reply shows one of them (see Support\Locales::pick)
     * @param  bool  $persist  Whether the exchange is stored as a conversation
     * @param  array<string, mixed>  $provenance  e.g. ['strategy' => 'knowledge_lookup', 'knowledge_id' => 7]
     * @param  list<array<string, mixed>>  $blocks  Wire-format blocks (e.g. key_value); when set they
     *         replace the text blocks built from $answers, which remain the plain-text version
     * @param  list<array<string, mixed>>  $actions  Buttons: 'id' plus its values; texts ('label', ...) per
     *         language code. An 'escalate' entry replaces the default "raise a ticket" action
     */
    public function __construct(
        public readonly string $outcome,
        public readonly string $source,
        public readonly array $answers,
        public readonly bool $persist = false,
        public readonly array $provenance = [],
        public readonly array $blocks = [],
        public readonly array $actions = [],
    ) {
    }
}

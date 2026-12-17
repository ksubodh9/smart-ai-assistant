<?php

namespace Subodh\SmartAiAssistant\Strategies;

use Subodh\SmartAiAssistant\Core\Contracts\KnowledgeSource;
use Subodh\SmartAiAssistant\Core\Contracts\ResolutionStrategy;
use Subodh\SmartAiAssistant\Core\Data\ConversationContext;
use Subodh\SmartAiAssistant\Core\Data\Resolution;
use Subodh\SmartAiAssistant\Core\Data\StructuredProblem;
use Subodh\SmartAiAssistant\Facts\FactRenderer;

/**
 * Answer a reported error from the knowledge base, as written (every
 * translation the entry has), with {{key}} filled in from the current facts.
 */
class KnowledgeLookupStrategy implements ResolutionStrategy
{
    public function __construct(
        private readonly KnowledgeSource $knowledge,
        private readonly FactRenderer $facts,
    ) {
    }

    public function resolve(StructuredProblem $problem, ConversationContext $context): ?Resolution
    {
        if ($problem->intent !== StructuredProblem::INTENT_REPORT_ERROR) {
            return null;
        }

        $entry = $this->knowledge->find($context->message, $problem)[0] ?? null;

        if ($entry === null) {
            return null;
        }

        $written = array_filter($entry->content, fn ($text) => $text !== null && $text !== '');
        $answers = $this->facts->render($written);

        if ($written !== [] && $answers === []) {
            return null; // every line needs a fact that has no value now
        }

        return new Resolution(
            outcome: Resolution::ANSWERED,
            source: 'kb',
            answers: $answers,
            persist: true,
            provenance: ['strategy' => 'knowledge_lookup', 'knowledge_id' => $entry->id],
        );
    }

    public function capabilities(): array
    {
        return ['knowledge'];
    }
}

<?php

namespace Subodh\SmartAiAssistant\Strategies;

use Subodh\SmartAiAssistant\Core\Contracts\FaqSearch;
use Subodh\SmartAiAssistant\Core\Contracts\Redactor;
use Subodh\SmartAiAssistant\Core\Contracts\ResolutionStrategy;
use Subodh\SmartAiAssistant\Core\Data\ConversationContext;
use Subodh\SmartAiAssistant\Core\Data\FaqMatches;
use Subodh\SmartAiAssistant\Core\Data\IncomingMessage;
use Subodh\SmartAiAssistant\Core\Data\Resolution;
use Subodh\SmartAiAssistant\Core\Data\StructuredProblem;
use Subodh\SmartAiAssistant\Faq\FaqRepository;
use Subodh\SmartAiAssistant\Faq\FaqResponder;

/**
 * Answer from the FAQ entry that matches by meaning, or ask "did you mean
 * ...?" when several may. No confident match, or no search: the next strategy.
 *
 * A message that contains an entry's question or phrasing word for word, such as
 * an error shown on the page, is answered without the search, so also while the
 * service is down.
 *
 * Runs before the input guard and the escalation reply, because their patterns
 * also catch questions the FAQ answers ("ticket cancelled, where is my
 * refund?"). A message taken for a request for a person only gets a confident
 * answer, and keeps the ticket button. A vague message ("error is coming") never
 * gets an answer, however high its score: it fits many entries, so the user picks.
 */
class FaqSearchStrategy implements ResolutionStrategy
{
    private const INTENTS = [
        StructuredProblem::INTENT_REPORT_ERROR,
        StructuredProblem::INTENT_VAGUE,
        StructuredProblem::INTENT_REQUEST_HUMAN,
    ];

    /** Words a phrasing needs to count as contained in the message: typed text uses short ones loosely */
    private const MIN_WORDS_ON_PAGE = 2;
    private const MIN_WORDS_TYPED = 3;

    /** The retrieval service refuses longer texts */
    private const MAX_LENGTH = 1000;

    public function __construct(
        private readonly FaqSearch $search,
        private readonly FaqRepository $faq,
        private readonly FaqResponder $responder,
        private readonly Redactor $redactor,
        private readonly string $service,
    ) {
    }

    public function resolve(StructuredProblem $problem, ConversationContext $context): ?Resolution
    {
        // A reference in the message is for a data tool
        if (!in_array($problem->intent, self::INTENTS, true) || $problem->entities !== []) {
            return null;
        }

        $isVague = $problem->intent === StructuredProblem::INTENT_VAGUE;
        $wantsPerson = $problem->intent === StructuredProblem::INTENT_REQUEST_HUMAN;

        if (!$isVague) {
            $onPage = $context->message->source === IncomingMessage::SOURCE_PAGE_ERROR;
            $entry = $this->faq->contained($this->service, $context->message->text, $onPage ? self::MIN_WORDS_ON_PAGE : self::MIN_WORDS_TYPED);
            $resolution = $entry ? $this->responder->answer($entry, matched: true, offerTicket: $wantsPerson) : null;

            if ($resolution !== null) {
                return $resolution;
            }
        }

        $text = trim(mb_substr($this->redactor->redact($context->message->text), 0, self::MAX_LENGTH));
        $matches = $text === '' ? null : $this->search->search($text, $context->locale);

        if ($matches === null || $matches->decision === FaqMatches::NONE) {
            return null;
        }

        $entries = $this->faq->find($this->service, $matches->ids);

        // The index can be older than the knowledge base: never answer with the second best
        if ($matches->decision === FaqMatches::ANSWER && !$isVague) {
            return isset($entries[0]) && $entries[0]->id === $matches->ids[0]
                ? $this->responder->answer($entries[0], matched: true, offerTicket: $wantsPerson)
                : null;
        }

        return $entries === [] || $wantsPerson ? null : $this->responder->choose($entries);
    }

    public function capabilities(): array
    {
        return ['faq_search'];
    }
}

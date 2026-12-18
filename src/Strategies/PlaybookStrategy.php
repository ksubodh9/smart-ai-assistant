<?php

namespace Subodh\SmartAiAssistant\Strategies;

use Subodh\SmartAiAssistant\Core\Contracts\ResolutionStrategy;
use Subodh\SmartAiAssistant\Core\Data\ConversationContext;
use Subodh\SmartAiAssistant\Core\Data\Resolution;
use Subodh\SmartAiAssistant\Core\Data\StructuredProblem;
use Subodh\SmartAiAssistant\Playbooks\PlaybookRegistry;
use Subodh\SmartAiAssistant\Playbooks\PlaybookResponder;
use Throwable;

/**
 * Answer "where is my ...?" from the user's own records, without asking for a
 * reference: one record gets its status, several become buttons, none leaves
 * the message to the next strategy. Runs before the input guard, so that
 * "<service> issue" (vague) shows the user's open records too.
 *
 * A failing source never breaks the reply; the next strategies answer.
 */
class PlaybookStrategy implements ResolutionStrategy
{
    private const MAX_CHOICES = 3;

    public function __construct(
        private readonly PlaybookRegistry $playbooks,
        private readonly PlaybookResponder $responder,
    ) {
    }

    public function resolve(StructuredProblem $problem, ConversationContext $context): ?Resolution
    {
        $vague = $problem->intent === StructuredProblem::INTENT_VAGUE;

        // A reference in the message is for a data tool: the user named the record
        if (!$context->user->isAuthenticated() || $problem->entities !== []
            || (!$vague && $problem->intent !== StructuredProblem::INTENT_REPORT_ERROR)) {
            return null;
        }

        try {
            foreach ($this->playbooks->all() as $playbook) {
                if (!$playbook->covers($problem->domains) || (!$vague && !$playbook->matches($context->message->text))) {
                    continue;
                }

                $records = $this->responder->records($playbook, $context->user, self::MAX_CHOICES, openOnly: $vague);

                if ($records !== []) {
                    return count($records) === 1
                        ? $this->responder->reply($playbook, $records[0])
                        : $this->responder->choose($playbook, $records);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return null;
    }

    public function capabilities(): array
    {
        return ['playbooks'];
    }
}

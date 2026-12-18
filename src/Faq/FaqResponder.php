<?php

namespace Subodh\SmartAiAssistant\Faq;

use Subodh\SmartAiAssistant\Core\Data\Resolution;
use Subodh\SmartAiAssistant\Facts\FactRenderer;
use Subodh\SmartAiAssistant\Models\ErrorDefinition;
use Subodh\SmartAiAssistant\Support\Locales;
use Subodh\SmartAiAssistant\Support\ResponseCatalog;

/**
 * Replies from FAQ entries: the answer as written with the current facts, or
 * "did you mean ...?" buttons.
 */
class FaqResponder
{
    public function __construct(
        private readonly FactRenderer $facts,
        private readonly ResponseCatalog $responses,
        private readonly Locales $locales,
    ) {
    }

    /**
     * @param  bool  $matched  The entry was found for the user, not picked by them: offer a way out
     * @param  bool  $offerTicket  Keep the "raise a ticket" button (the user asked for a person)
     * @return Resolution|null Null when nothing of the answer can be shown now
     */
    public function answer(ErrorDefinition $entry, bool $matched, bool $offerTicket = false): ?Resolution
    {
        $answers = $this->facts->render(array_filter(
            ['en' => $entry->answer_en, 'hi' => $entry->answer_hi],
            fn ($text) => $text !== null && trim($text) !== '',
        ));

        if ($answers === []) {
            return null;
        }

        $actions = [];

        if ($offerTicket) {
            $actions[] = ['id' => 'escalate', 'label' => $this->responses->answers('escalate_action')];
        }

        if ($matched) {
            $actions[] = [
                'id'    => 'other',
                'label' => $this->responses->answers('faq_not_meant'),
                'reply' => $this->responses->answers('faq_not_meant_reply'),
            ];
        }

        return new Resolution(
            outcome: Resolution::ANSWERED,
            source: 'kb',
            answers: $answers,
            persist: true,
            provenance: ['strategy' => 'faq_search', 'knowledge_id' => $entry->id],
            actions: $actions,
        );
    }

    /**
     * @param  list<ErrorDefinition>  $entries  Best first
     */
    public function choose(array $entries): Resolution
    {
        $actions = array_map(fn (ErrorDefinition $entry) => [
            'id'    => 'faq',
            'label' => $this->label($entry),
            'entry' => $entry->id,
        ], $entries);

        $actions[] = [
            'id'    => 'other',
            'label' => $this->responses->answers('something_else'),
            'reply' => $this->responses->answers('something_else_reply'),
        ];

        return new Resolution(
            outcome: Resolution::CHOOSE,
            source: 'kb',
            answers: $this->responses->answers('faq_choose'),
            persist: true,
            provenance: ['strategy' => 'faq_search', 'candidates' => array_map(fn ($entry) => $entry->id, $entries)],
            actions: $actions,
        );
    }

    /**
     * @return array<string, string> Button text per language code; the question when there is no label
     */
    public function label(ErrorDefinition $entry): array
    {
        return array_filter((array) ($entry->meta['label'] ?? []), fn ($text) => is_string($text) && $text !== '')
            ?: [$this->locales->default() => $entry->key_text];
    }
}

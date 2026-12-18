<?php

namespace Subodh\SmartAiAssistant\Playbooks;

use Subodh\SmartAiAssistant\Core\Data\Record;
use Subodh\SmartAiAssistant\Core\Data\Resolution;
use Subodh\SmartAiAssistant\Core\Data\UserContext;
use Subodh\SmartAiAssistant\Facts\FactRenderer;
use Subodh\SmartAiAssistant\Support\Locales;
use Subodh\SmartAiAssistant\Support\ResponseCatalog;

/**
 * Turns a record into a reply: its status picks the text and the outcome, and
 * only values from the record and the current facts are filled in. A line with
 * a value that is not known is left out, so nothing is ever guessed.
 */
class PlaybookResponder
{
    private const DETAIL = '/(?<!\w):([a-z][a-z_]+)/';

    public function __construct(
        private readonly FactRenderer $facts,
        private readonly ResponseCatalog $responses,
        private readonly Locales $locales,
    ) {
    }

    public function reply(Playbook $playbook, Record $record): Resolution
    {
        $rule = $playbook->rule($record);
        $answers = $rule !== null ? $this->fill($playbook->texts($rule['reply']), $record) : [];
        $outcome = $rule['outcome'] ?? Resolution::UNRESOLVED;

        if ($answers === []) {
            // A status nobody described, or a text with nothing left: say so and offer a ticket
            $answers = $this->responses->answers('record_unknown');
            $outcome = Resolution::UNRESOLVED;
        }

        $actions = [];

        if ($outcome === Resolution::UNRESOLVED || isset($rule['ticket'])) {
            $label = isset($rule['ticket']) ? $playbook->texts($rule['ticket']) : [];
            $actions[] = [
                'id'       => 'escalate',
                'label'    => $label ?: $this->responses->answers('escalate_action'),
                'playbook' => $playbook->name,
                'record'   => $record->id,
                'summary'  => $this->label($playbook, $record),
            ];
        }

        return new Resolution(
            outcome: $outcome,
            source: 'playbook',
            answers: $this->markSample($playbook, $answers),
            persist: true,
            provenance: ['strategy' => 'playbook', 'playbook' => $playbook->name, 'record' => $record->id, 'status' => $record->status],
            actions: $actions,
        );
    }

    /**
     * Ask which record the user means, with one button each.
     *
     * @param  list<Record>  $records
     */
    public function choose(Playbook $playbook, array $records): Resolution
    {
        $actions = array_map(fn (Record $record) => $this->recordAction($playbook, $record), $records);
        $actions[] = $this->otherAction();

        return new Resolution(
            outcome: Resolution::CHOOSE,
            source: 'playbook',
            answers: $this->markSample($playbook, $this->responses->answers('record_choose')),
            persist: true,
            provenance: ['strategy' => 'playbook', 'playbook' => $playbook->name],
            actions: $actions,
        );
    }

    /**
     * Action texts are per language here; the serializer picks one.
     */
    public function recordAction(Playbook $playbook, Record $record): array
    {
        return ['id' => 'record', 'label' => $this->label($playbook, $record), 'playbook' => $playbook->name, 'record' => $record->id];
    }

    public function otherAction(): array
    {
        return [
            'id'    => 'other',
            'label' => $this->responses->answers('something_else'),
            'reply' => $this->responses->answers('something_else_reply'),
        ];
    }

    /**
     * Verified facts for a support ticket, read from the record, not from the browser.
     *
     * @return array<string, string>
     */
    public function ticketFacts(Playbook $playbook, Record $record): array
    {
        $facts = ['Issue' => $playbook->name, 'Record' => $record->id];

        foreach ($record->details as $name => $value) {
            if ($value !== null && $value !== '') {
                $facts[ucfirst(str_replace('_', ' ', (string) $name))] = (string) $value;
            }
        }

        $facts['Status'] = $record->status;
        $facts['Date'] = $this->date($record);

        return $playbook->isSample() ? ['Sample data' => 'yes'] + $facts : $facts;
    }

    /**
     * The user's records for this playbook from the last days: open ones first, then newest first.
     *
     * @return list<Record>
     */
    public function records(Playbook $playbook, UserContext $user, int $limit, bool $openOnly = false): array
    {
        $since = now()->subDays($playbook->recentDays());
        $open = $other = [];

        foreach ($playbook->source->recent($user, 20) as $record) {
            if ($playbook->isOpen($record)) {
                $open[] = $record; // however old: it still needs an answer
            } elseif (!$openOnly && $record->createdAt >= $since) {
                $other[] = $record;
            }
        }

        return array_slice(array_merge($open, $other), 0, $limit);
    }

    /**
     * @return array<string, string>
     */
    private function label(Playbook $playbook, Record $record): array
    {
        return $this->fill($playbook->texts('label'), $record) ?: [$this->locales->default() => $this->date($record)];
    }

    /**
     * @param  array<string, string>  $texts
     * @return array<string, string>
     */
    private function fill(array $texts, Record $record): array
    {
        $values = array_filter($record->details, fn ($value) => $value !== null && $value !== '');
        $values['date'] = $this->date($record);

        $filled = array_map(function (string $text) use ($values) {
            $lines = array_filter(
                preg_split('/\r\n|\n|\r/', $text),
                fn (string $line) => array_diff($this->detailsIn($line), array_keys($values)) === []
            );

            return trim(preg_replace_callback(
                self::DETAIL,
                fn ($match) => (string) $values[$match[1]],
                preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines))
            ));
        }, $texts);

        return array_filter($this->facts->render($filled), fn ($text) => $text !== '');
    }

    /**
     * @return list<string>
     */
    private function detailsIn(string $line): array
    {
        preg_match_all(self::DETAIL, $line, $matches);

        return $matches[1];
    }

    private function markSample(Playbook $playbook, array $answers): array
    {
        if (!$playbook->isSample()) {
            return $answers;
        }

        $mark = $this->responses->answers('record_sample');

        foreach ($answers as $locale => $text) {
            $answers[$locale] = $text . "\n\n" . ($this->locales->pick($mark, (string) $locale)['text'] ?? '');
        }

        return $answers;
    }

    private function date(Record $record): string
    {
        return $record->createdAt->format('d M Y, h:i A');
    }
}

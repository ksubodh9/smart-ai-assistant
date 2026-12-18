<?php

namespace Subodh\SmartAiAssistant\Faq;

use Subodh\SmartAiAssistant\Facts\FactManager;
use Subodh\SmartAiAssistant\Facts\FactRenderer;
use Subodh\SmartAiAssistant\Models\ErrorDefinition;

/**
 * Compares an answers sheet with the stored entries: what would change, what
 * stops the import and what a person should look at. Changes nothing.
 */
class FaqSheetChecker
{
    private const MAX_LABEL = 40;

    public function __construct(
        private readonly FaqRepository $faq,
        private readonly FactManager $facts,
    ) {
    }

    /**
     * @param  array{rows: list<array>, facts: array<string, string>, managed: bool}  $sheet  From FaqSheet::read()
     * @return array{errors: list<string>, warnings: list<string>, changes: list<string>, load: list<array>, retire: list<ErrorDefinition>, drafts: int, unchanged: int}
     */
    public function check(array $sheet, string $service): array
    {
        $report = ['errors' => [], 'warnings' => [], 'changes' => [], 'load' => [], 'retire' => [], 'drafts' => 0, 'unchanged' => 0];
        $seen = ['key' => [], 'question' => []];
        $gaps = [];
        $knownFacts = $sheet['facts'] + $this->facts->current()->all();

        foreach ($sheet['rows'] as $row) {
            $name = 'Row ' . $row['line'] . ($row['key'] !== '' ? " ({$row['key']})" : '');
            $error = function (string $text) use (&$report, $name) {
                $report['errors'][] = "{$name}: {$text}";
            };

            foreach (['key' => $row['key'], 'question' => mb_strtolower($row['question'])] as $field => $value) {
                if ($value !== '' && isset($seen[$field][$value])) {
                    $error("has the same {$field} as row {$seen[$field][$value]}.");
                }

                $seen[$field][$value] ??= $row['line'];
            }

            if (!in_array($row['action'], FaqSheet::ACTIONS, true)) {
                $error("unknown action \"{$row['action']}\" (use add, change, retire or nothing).");
            }

            if ($sheet['managed'] && !in_array($row['status'], FaqSheet::STATUSES, true)) {
                $error("unknown status \"{$row['status']}\" (use draft or approved).");
                continue;
            }

            if ($row['status'] === 'draft') {
                $report['drafts']++;
                continue; // may be incomplete
            }

            if ($sheet['managed'] && !preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $row['key'])) {
                $error('needs a key of lower-case letters, digits and "-", e.g. login-code-missing.');
                continue;
            }

            $entry = $this->faq->stored($service, $row);

            if ($row['action'] === 'retire') {
                if ($entry !== null) {
                    $report['retire'][] = $entry;
                    $report['changes'][] = "{$name}: retired, \"{$entry->key_text}\"";
                }

                continue;
            }

            if ($row['action'] === 'change' && $entry === null) {
                $error('nothing to change: no stored entry has this key or question. Loading it would add a second entry.');
                continue;
            }

            if ($row['question'] === '' || $row['answers'][FaqSheet::MASTER] === '') {
                $error('needs both a question and an answer.');
                continue;
            }

            if (mb_strlen($row['question']) > 255) {
                $error('the question is longer than 255 characters.');
            }

            $this->checkTexts($row, $name, $knownFacts, $sheet['managed'], $report);

            $changed = $this->changed($row, $entry);
            $report['load'][] = $row;

            if ($changed === []) {
                $report['unchanged']++;
            } else {
                $report['changes'][] = "{$name}: " . ($entry === null ? "new, \"{$row['question']}\"" : 'changed ' . implode(', ', $changed));
            }

            if ($sheet['managed']) {
                $this->checkUpkeep($row, $entry, $name, $report);

                foreach ($row['answers'] as $code => $text) {
                    $gaps["no {$code} answer"][] = $text === '' ? $row['line'] : null;
                }

                foreach (['source', 'approved_by'] as $field) {
                    $gaps["no {$field}"][] = $row[$field] === '' ? $row['line'] : null;
                }
            }
        }

        // One line per gap: after a first export it is in every row
        foreach (array_filter(array_map('array_filter', $gaps)) as $gap => $lines) {
            $report['warnings'][] = count($lines) . " rows with {$gap}: " . implode(', ', $lines) . '.';
        }

        $this->checkPhrasings($sheet['rows'], $service, $report);

        return $report;
    }

    private function checkTexts(array $row, string $name, array $knownFacts, bool $managed, array &$report): void
    {
        $master = $row['answers'][FaqSheet::MASTER];
        $facts = FactRenderer::keysIn($master);

        foreach (array_diff($facts, array_keys($knownFacts)) as $key) {
            // Older sheets only warn after the import
            if ($managed) {
                $report['errors'][] = "{$name}: the fact {$key} has no value. Set it with smart-ai:fact set {$key} \"...\".";
            }
        }

        if (preg_match('/(?:₹|\bRs\.?)\s*\d/iu', $master)) {
            $report['warnings'][] = "{$name}: an amount is written in the answer. If it can change, make it a fact.";
        }

        foreach ($row['answers'] as $code => $text) {
            if ($code === FaqSheet::MASTER || $text === '') {
                continue;
            }

            $keys = FactRenderer::keysIn($text);

            if (!$managed) {
                continue;
            }

            if (array_diff($keys, $facts) !== [] || array_diff($facts, $keys) !== []) {
                $report['errors'][] = "{$name}: the {$code} answer uses other facts than the English one.";
            }

            $numbers = $this->numbers($master);
            $translated = $this->numbers($text);

            if (($added = array_diff($translated, $numbers)) !== []) {
                $report['errors'][] = "{$name}: the {$code} answer has numbers that the English one does not have: " . implode(', ', $added) . '.';
            }

            if (($lost = array_diff($numbers, $translated)) !== []) {
                $report['warnings'][] = "{$name}: the {$code} answer lacks numbers of the English one: " . implode(', ', $lost) . '.';
            }
        }

        foreach ($row['labels'] as $code => $label) {
            if (mb_strlen($label) > self::MAX_LABEL) {
                $report['warnings'][] = "{$name}: the {$code} label is longer than " . self::MAX_LABEL . ' characters.';
            }
        }
    }

    private function checkUpkeep(array $row, ?ErrorDefinition $entry, string $name, array &$report): void
    {
        $outdated = $this->faq->outdated($row, $entry);

        foreach ($outdated as $code) {
            $report['warnings'][] = "{$name}: the {$code} answer is older than the English one and is not shown. Redo it, or write \"yes\" in translations_ok.";
        }

        if ($row['review_by'] !== '' && ($due = strtotime($row['review_by'])) !== false && $due < now()->startOfDay()->getTimestamp()) {
            $report['warnings'][] = "{$name}: was to be reviewed by {$row['review_by']}.";
        }
    }

    /**
     * One phrasing in two entries does not lead to either of them.
     */
    private function checkPhrasings(array $rows, string $service, array &$report): void
    {
        $owners = [];
        $stored = $this->faq->all($service);
        $inSheet = array_filter(array_map(fn (array $row) => $this->faq->stored($service, $row)?->id, $rows));

        foreach ($rows as $row) {
            if ($row['action'] !== 'retire' && $row['status'] !== 'draft') {
                foreach ([$row['question'], ...$row['phrasings']] as $phrase) {
                    $owners[FaqRepository::words($phrase)]['row ' . $row['line']] = $phrase;
                }
            }
        }

        foreach ($stored->whereNotIn('id', $inSheet) as $entry) {
            foreach ([$entry->key_text, ...(array) ($entry->meta['variants'] ?? [])] as $phrase) {
                $owners[FaqRepository::words((string) $phrase)]["\"{$entry->key_text}\""] = $phrase;
            }
        }

        foreach ($owners as $words => $places) {
            if ($words !== '' && count($places) > 1) {
                $report['warnings'][] = 'The phrasing "' . reset($places) . '" is in ' . implode(' and ', array_keys($places)) . '.';
            }
        }
    }

    /**
     * @return list<string> Names of the fields that differ from the stored entry
     */
    private function changed(array $row, ?ErrorDefinition $entry): array
    {
        if ($entry === null) {
            return ['everything'];
        }

        $answers = $entry->allAnswers();
        $changed = [];

        foreach ($row['answers'] as $code => $text) {
            if ($text !== ($answers[$code] ?? '')) {
                $changed[] = FaqSheet::column('answer', $code);
            }
        }

        foreach ($row['labels'] as $code => $text) {
            if ($text !== ($entry->meta['label'][$code] ?? '')) {
                $changed[] = FaqSheet::column('label', $code);
            }
        }

        return array_merge(array_keys(array_filter([
            'question'  => $row['question'] !== $entry->key_text,
            'phrasings' => $row['phrasings'] !== array_values((array) ($entry->meta['variants'] ?? [])),
            'key'       => $row['key'] !== '' && $row['key'] !== ($entry->meta['key'] ?? ''),
        ])), $changed);
    }

    /**
     * @return list<string> Numbers in a text, without the numbering of lists
     */
    private function numbers(string $text): array
    {
        $text = strtr(preg_replace('/^\s*[\d०-९]+[.)]\s/mu', '', $text), array_combine(mb_str_split('०१२३४५६७८९'), range(0, 9)));
        preg_match_all('/\d+(?:,\d+)*(?:\.\d+)?/', $text, $matches);

        return array_values(array_unique(str_replace(',', '', $matches[0])));
    }
}

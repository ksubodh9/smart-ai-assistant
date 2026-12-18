<?php

namespace Subodh\SmartAiAssistant\Faq;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Subodh\SmartAiAssistant\Models\ErrorDefinition;

/**
 * FAQ entries: rows of smart_ai_error_definitions with meta.match = faq.
 * key_text is the question; meta holds the other phrasings ('variants'), a short
 * button text per language ('label'), the fixed name of the entry in the answers
 * sheet ('key'), answers in languages without a column ('answers'), translations
 * not to show ('outdated') and where the answer comes from.
 */
class FaqRepository
{
    public const MATCH_TYPE = 'faq';

    /**
     * @param  list<int>  $ids
     * @return list<ErrorDefinition> In the order of $ids; unknown ids are left out
     */
    public function find(string $service, array $ids): array
    {
        $entries = $this->query($service)->whereIn('id', $ids)->get()->keyBy('id');

        return array_values(array_filter(array_map(fn ($id) => $entries->get($id), $ids)));
    }

    /**
     * @return Collection<int, ErrorDefinition>
     */
    public function all(?string $service = null): Collection
    {
        return $this->query($service)->orderBy('id')->get();
    }

    /**
     * The entry whose question or phrasing stands word for word in the text
     * (case, punctuation and white space aside). The longest one wins; one that
     * belongs to several entries does not decide.
     *
     * @param  int  $minWords  Shorter phrasings count only as the whole text
     */
    public function contained(string $service, string $text, int $minWords): ?ErrorDefinition
    {
        $text = self::words($text);
        $length = 0;
        $found = [];

        foreach ($text === '' ? [] : $this->all($service) as $entry) {
            foreach ([$entry->key_text, ...array_values((array) ($entry->meta['variants'] ?? []))] as $phrase) {
                $phrase = self::words((string) $phrase);

                if ($phrase === '' || strlen($phrase) < $length || !str_contains(" {$text} ", " {$phrase} ")) {
                    continue;
                }

                if ($phrase !== $text && substr_count($phrase, ' ') + 1 < $minWords) {
                    continue;
                }

                $found = strlen($phrase) > $length ? [$entry->id => $entry] : $found + [$entry->id => $entry];
                $length = strlen($phrase);
            }
        }

        return count($found) === 1 ? reset($found) : null;
    }

    /**
     * A text as plain lower-case words, for comparing phrasings.
     */
    public static function words(string $text): string
    {
        return trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower($text)) ?? '');
    }

    /**
     * Entries as the retrieval service indexes them: no answers, they stay here.
     *
     * @return list<array<string, mixed>>
     */
    public function indexEntries(): array
    {
        return $this->all()->map(fn (ErrorDefinition $entry) => [
            'id'         => $entry->id,
            'domain'     => $entry->service,
            'question'   => $entry->key_text,
            'variants'   => array_map(
                fn ($text) => ['text' => (string) $text, 'lang' => preg_match('/\p{Devanagari}/u', (string) $text) ? 'hi' : 'mixed'],
                array_values((array) ($entry->meta['variants'] ?? [])),
            ),
            'updated_at' => $entry->updated_at?->toIso8601String(),
        ])->all();
    }

    /**
     * The stored entry a sheet row stands for: by its key, else by its question.
     */
    public function stored(string $service, array $row): ?ErrorDefinition
    {
        $key = $row['key'] ?? '';

        return ($key !== '' ? $this->query($service)->where('meta->key', $key)->first() : null)
            ?? $this->query($service)->where('key_text', $row['question'])->orderBy('id')->get()
                // Another key: another entry that happens to ask the same
                ->first(fn (ErrorDefinition $entry) => $key === '' || ($entry->meta['key'] ?? $key) === $key);
    }

    /**
     * Translations that would not fit the master text after storing the row:
     * the master changes, the translation does not, and nobody confirmed it.
     *
     * @return list<string> Language codes
     */
    public function outdated(array $row, ?ErrorDefinition $entry): array
    {
        if ($entry === null || ($row['translations_ok'] ?? false)) {
            return [];
        }

        $before = $entry->allAnswers();
        $after = array_filter($row['answers'] + $before, fn ($text) => $text !== '');
        $masterChanged = ($before[FaqSheet::MASTER] ?? '') !== ($after[FaqSheet::MASTER] ?? '');

        return array_values(array_filter(
            array_diff(array_keys($after), [FaqSheet::MASTER]),
            fn ($code) => $after[$code] === ($before[$code] ?? null)
                && ($masterChanged || in_array($code, (array) ($entry->meta['outdated'] ?? []), true)),
        ));
    }

    /**
     * Create or update the entry of a sheet row (see FaqSheet). Languages the
     * row does not mention keep their text; an empty text removes it.
     */
    public function store(string $service, array $row): ErrorDefinition
    {
        $entry = $this->stored($service, $row) ?? new ErrorDefinition(['service' => $service]);
        $outdated = $this->outdated($row, $entry->exists ? $entry : null);
        $filled = fn (array $texts) => array_filter($texts, fn ($text) => $text !== null && $text !== '');

        $answers = $filled($row['answers'] + $entry->allAnswers());
        $meta = ['match' => self::MATCH_TYPE, 'variants' => $row['phrasings'], 'label' => $filled($row['labels'] + (array) ($entry->meta['label'] ?? []))];

        $entry->fill([
            'key_text'  => $row['question'],
            'answer_en' => $answers[FaqSheet::MASTER],
            'answer_hi' => $answers['hi'] ?? null,
            'meta'      => $meta + array_filter([
                'key'         => ($row['key'] ?? '') ?: ($entry->meta['key'] ?? ''),
                'answers'     => array_diff_key($answers, [FaqSheet::MASTER => 1, 'hi' => 1]),
                'outdated'    => $outdated,
                'source'      => $row['source'] ?? '',
                'approved_by' => $row['approved_by'] ?? '',
                'approved_on' => $row['approved_on'] ?? '',
                'review_by'   => $row['review_by'] ?? '',
                'note'        => $row['note'] ?? '',
            ]),
        ])->save();

        return $entry;
    }

    /**
     * @param  list<string>  $variants
     * @param  array<string, string>  $label  Per language code
     */
    public function save(string $service, string $question, string $answerEn, ?string $answerHi, array $variants, array $label): ErrorDefinition
    {
        return $this->store($service, [
            'question'  => $question,
            'answers'   => ['en' => $answerEn, 'hi' => (string) $answerHi],
            'labels'    => $label,
            'phrasings' => $variants,
        ]);
    }

    /**
     * The entries as rows for FaqSheet::write(). Outdated translations are left
     * out, so that they are not taken for current ones on another host.
     *
     * @return list<array>
     */
    public function sheetRows(string $service): array
    {
        $used = [];

        return $this->all($service)->map(function (ErrorDefinition $entry) use (&$used) {
            $meta = $entry->meta;
            $key = $base = ($meta['key'] ?? '') ?: (Str::limit(Str::slug($meta['label']['en'] ?? $entry->key_text), 50, '') ?: 'faq');

            for ($number = 2; isset($used[$key]); $number++) {
                $key = rtrim($base, '-') . "-{$number}";
            }

            $used[$key = trim($key, '-')] = true;
            $outdated = (array) ($meta['outdated'] ?? []);

            return [
                'key'         => $key,
                'action'      => '',
                'status'      => 'approved',
                'question'    => $entry->key_text,
                'answers'     => $entry->answers(),
                'labels'      => (array) ($meta['label'] ?? []),
                'phrasings'   => array_values((array) ($meta['variants'] ?? [])),
                'source'      => $meta['source'] ?? '',
                'approved_by' => $meta['approved_by'] ?? '',
                'approved_on' => $meta['approved_on'] ?? '',
                'review_by'   => $meta['review_by'] ?? '',
                'note'        => trim(($meta['note'] ?? '') . ($outdated ? "\nTranslation to redo (the English text changed): " . implode(', ', $outdated) : '')),
            ];
        })->all();
    }

    /**
     * Delete the FAQ entries of a service that no sheet row stands for.
     *
     * @param  list<array>  $rows
     */
    public function deleteExcept(string $service, array $rows): int
    {
        return $this->query($service)
            ->whereNotIn('id', array_filter(array_map(fn (array $row) => $this->stored($service, $row)?->id, $rows)))
            ->delete();
    }

    private function query(?string $service)
    {
        return ErrorDefinition::where('meta->match', self::MATCH_TYPE)
            ->when($service !== null, fn ($query) => $query->where('service', $service));
    }
}

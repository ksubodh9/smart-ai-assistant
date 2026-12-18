<?php

namespace Subodh\SmartAiAssistant\Faq;

use Illuminate\Support\Collection;
use Subodh\SmartAiAssistant\Models\ErrorDefinition;

/**
 * FAQ entries: rows of smart_ai_error_definitions with meta.match = faq.
 * key_text is the question; meta holds the other phrasings ('variants') and a
 * short button text per language ('label').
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
        $text = $this->words($text);
        $length = 0;
        $found = [];

        foreach ($text === '' ? [] : $this->all($service) as $entry) {
            foreach ([$entry->key_text, ...array_values((array) ($entry->meta['variants'] ?? []))] as $phrase) {
                $phrase = $this->words((string) $phrase);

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

    private function words(string $text): string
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
     * @param  list<string>  $variants
     * @param  array<string, string>  $label  Per language code
     */
    public function save(string $service, string $question, string $answerEn, ?string $answerHi, array $variants, array $label): ErrorDefinition
    {
        return ErrorDefinition::updateOrCreate(
            ['service' => $service, 'key_text' => $question],
            [
                'answer_en' => $answerEn,
                'answer_hi' => $answerHi,
                'meta'      => ['match' => self::MATCH_TYPE, 'variants' => $variants, 'label' => $label],
            ],
        );
    }

    /**
     * Delete the FAQ entries of a service whose question is not in the list.
     */
    public function deleteExcept(string $service, array $questions): int
    {
        return $this->query($service)->whereNotIn('key_text', $questions)->delete();
    }

    private function query(?string $service)
    {
        return ErrorDefinition::where('meta->match', self::MATCH_TYPE)
            ->when($service !== null, fn ($query) => $query->where('service', $service));
    }
}

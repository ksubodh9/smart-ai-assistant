<?php

namespace Subodh\SmartAiAssistant\Facts;

use DateTimeInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Subodh\SmartAiAssistant\Models\ErrorDefinition;
use Subodh\SmartAiAssistant\Models\Fact;

/**
 * Sets, withdraws and lists facts in smart_ai_facts. Used by smart-ai:fact;
 * hosts can call it from their own admin screens.
 */
class FactManager
{
    public const KEY_PATTERN = '[a-z][a-z0-9_]{0,63}';

    /**
     * @param  int  $maxLength  Longest text per language (characters)
     */
    public function __construct(private readonly int $maxLength = 500)
    {
    }

    /**
     * Give a fact a new value, now or from a later time. Earlier values stay as history.
     *
     * @param  array<string, string>  $texts  Text per language code; at least one
     *
     * @throws InvalidArgumentException When the key or texts are not usable
     */
    public function set(string $key, array $texts, ?DateTimeInterface $startsAt = null, ?string $setBy = null): Fact
    {
        $clean = [];

        foreach ($texts as $locale => $text) {
            $text = trim((string) $text);

            if (!is_string($locale) || $locale === '' || $text === '') {
                continue;
            }

            if (mb_strlen($text) > $this->maxLength) {
                throw new InvalidArgumentException("The {$locale} text is longer than {$this->maxLength} characters.");
            }

            // A value is inserted as it is; a placeholder in it would reach the user
            if (str_contains($text, '{{')) {
                throw new InvalidArgumentException('A fact cannot contain {{...}}.');
            }

            $clean[$locale] = $text;
        }

        if ($clean === []) {
            throw new InvalidArgumentException('A fact needs a text in at least one language.');
        }

        return $this->add($key, $clean, $startsAt, $setBy);
    }

    /**
     * Withdraw a fact: answers leave out the lines that use it.
     */
    public function remove(string $key, ?DateTimeInterface $startsAt = null, ?string $setBy = null): Fact
    {
        return $this->add($key, null, $startsAt, $setBy);
    }

    /**
     * @param  list<string>|null  $keys  null = all
     * @return Collection<string, Fact> Current value per key, sorted by key; withdrawn facts are left out
     */
    public function current(?array $keys = null): Collection
    {
        return Fact::query()
            ->when($keys !== null, fn ($query) => $query->whereIn('key', $keys))
            ->where('starts_at', '<=', now())
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->keyBy('key') // the last one per key wins
            ->filter(fn (Fact $fact) => !empty($fact->texts))
            ->sortKeys();
    }

    /**
     * @return Collection<int, Fact> Values that have not started yet, soonest first
     */
    public function scheduled(): Collection
    {
        return Fact::where('starts_at', '>', now())->orderBy('starts_at')->orderBy('id')->get();
    }

    /**
     * @return Collection<int, Fact> Every value of one fact, newest first
     */
    public function history(string $key): Collection
    {
        return Fact::where('key', $key)->orderByDesc('starts_at')->orderByDesc('id')->get();
    }

    /**
     * Facts that knowledge base answers use but that have no current value.
     *
     * @return array<string, int> Key => number of answers using it
     */
    public function missing(): array
    {
        $used = [];

        ErrorDefinition::query()
            ->where(fn ($query) => $query->where('answer_en', 'like', '%{{%')->orWhere('answer_hi', 'like', '%{{%')->orWhere('meta', 'like', '%{{%'))
            ->select(['id', 'answer_en', 'answer_hi', 'meta'])
            ->each(function (ErrorDefinition $entry) use (&$used) {
                foreach (FactRenderer::keysIn(implode("\n", $entry->answers())) as $key) {
                    $used[$key] = ($used[$key] ?? 0) + 1;
                }
            });

        $missing = array_diff_key($used, $this->current(array_keys($used))->all());
        ksort($missing);

        return $missing;
    }

    private function add(string $key, ?array $texts, ?DateTimeInterface $startsAt, ?string $setBy): Fact
    {
        if (!preg_match('/^' . self::KEY_PATTERN . '$/D', $key)) {
            throw new InvalidArgumentException('A key is 1 to 64 lower-case letters, digits or _, starting with a letter, e.g. support_email.');
        }

        return Fact::create([
            'key'       => $key,
            'texts'     => $texts,
            'starts_at' => $startsAt ?? now(),
            'set_by'    => $setBy,
        ]);
    }
}

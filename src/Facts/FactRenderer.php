<?php

namespace Subodh\SmartAiAssistant\Facts;

use Subodh\SmartAiAssistant\Core\Contracts\FactSource;
use Subodh\SmartAiAssistant\Support\Locales;

/**
 * Fills {{key}} in answers with the current facts.
 *
 * A line that uses a fact without a current value is left out, so users never
 * see a raw placeholder or a sentence with a gap. Write each changeable value
 * in a line of its own that the answer can do without.
 */
class FactRenderer
{
    private const PLACEHOLDER = '/\{\{\s*(' . FactManager::KEY_PATTERN . ')\s*\}\}/';

    public function __construct(
        private readonly FactSource $facts,
        private readonly Locales $locales,
    ) {
    }

    /**
     * @return list<string> Keys used in the text, each once
     */
    public static function keysIn(string $text): array
    {
        preg_match_all(self::PLACEHOLDER, $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @param  array<string, string>  $answers  Text per language code
     * @return array<string, string> The same with facts filled in; texts with nothing left are dropped
     */
    public function render(array $answers): array
    {
        $keys = self::keysIn(implode("\n", $answers));

        if ($keys === []) {
            return $answers;
        }

        $facts = $this->facts->current($keys);

        foreach ($answers as $locale => $text) {
            if (self::keysIn($text) !== []) {
                $answers[$locale] = $this->fill($text, $facts, (string) $locale);
            }
        }

        return array_filter($answers, fn ($text) => $text !== '');
    }

    private function fill(string $text, array $facts, string $locale): string
    {
        $lines = [];

        foreach (preg_split('/\r\n|\n|\r/', $text) as $line) {
            $complete = true;

            $filled = preg_replace_callback(self::PLACEHOLDER, function ($match) use ($facts, $locale, &$complete) {
                $value = $this->locales->pick($facts[$match[1]] ?? [], $locale)['text'] ?? null;
                $complete = $complete && $value !== null;

                return $value ?? '';
            }, $line);

            if ($complete) {
                $lines[] = $filled;
            }
        }

        // A dropped line can leave two blank lines in a row
        return trim(preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));
    }
}

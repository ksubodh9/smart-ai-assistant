<?php

namespace Subodh\SmartAiAssistant\Playbooks;

use InvalidArgumentException;
use Subodh\SmartAiAssistant\Core\Contracts\RecordSource;
use Subodh\SmartAiAssistant\Core\Data\Record;
use Subodh\SmartAiAssistant\Core\Data\Resolution;

/**
 * One configured playbook: which messages it answers, where its records come
 * from, and what to say for each status. See config 'playbooks'.
 */
final class Playbook
{
    private const OUTCOMES = [Resolution::PENDING, Resolution::ANSWERED, Resolution::UNRESOLVED];

    /**
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException When a status rule is incomplete
     */
    public function __construct(
        public readonly string $name,
        public readonly RecordSource $source,
        private readonly array $config,
    ) {
        foreach ((array) ($config['statuses'] ?? []) as $status => $rule) {
            foreach (array_filter([$rule, $rule['overdue'] ?? null]) as $part) {
                if (empty($this->texts((string) ($part['reply'] ?? ''))) || !in_array($part['outcome'] ?? null, self::OUTCOMES, true)) {
                    throw new InvalidArgumentException("Playbook {$name}: status '{$status}' needs a reply from 'texts' and an outcome (" . implode(', ', self::OUTCOMES) . ').');
                }
            }
        }
    }

    public function category(): string
    {
        return (string) ($this->config['category'] ?? '');
    }

    public function isSample(): bool
    {
        return $this->source instanceof SampleRecordSource;
    }

    public function recentDays(): int
    {
        return max(1, (int) ($this->config['recent_days'] ?? 7));
    }

    /**
     * @param  list<string>  $domains
     */
    public function covers(array $domains): bool
    {
        return in_array(mb_strtolower($this->category()), array_map('mb_strtolower', $domains), true);
    }

    public function matches(string $text): bool
    {
        foreach ((array) ($this->config['patterns'] ?? []) as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Still waiting for something, so worth offering when the widget opens.
     */
    public function isOpen(Record $record): bool
    {
        return (bool) ($this->statusConfig($record)['open'] ?? false);
    }

    /**
     * What to say about a record now; null when its status is not configured.
     *
     * @return array{reply: string, outcome: string, ticket?: string}|null
     */
    public function rule(Record $record): ?array
    {
        $rule = $this->statusConfig($record);

        if ($rule === null) {
            return null;
        }

        $overdue = $rule['overdue'] ?? null;

        return $overdue !== null && $record->createdAt <= now()->subMinutes((int) ($overdue['minutes'] ?? 0))
            ? $overdue
            : $rule;
    }

    /**
     * @return array<string, string> Text per language code
     */
    public function texts(string $key): array
    {
        return array_filter((array) ($this->config['texts'][$key] ?? []), 'is_string');
    }

    private function statusConfig(Record $record): ?array
    {
        $statuses = array_change_key_case((array) ($this->config['statuses'] ?? []));

        return $statuses[strtolower(trim($record->status))] ?? null;
    }
}

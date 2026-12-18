<?php

namespace Subodh\SmartAiAssistant\Playbooks;

use Illuminate\Contracts\Foundation\Application;
use Subodh\SmartAiAssistant\Core\Contracts\RecordSource;
use Subodh\SmartAiAssistant\Core\Data\Record;
use Subodh\SmartAiAssistant\Core\Data\UserContext;

/**
 * Made-up records from the playbook's 'samples', to try a playbook before the
 * host's own source exists. Every user sees the same ones, replies are marked
 * as sample data, and in production it returns nothing.
 */
class SampleRecordSource implements RecordSource
{
    /**
     * @param  list<array{id: string, status: string, minutes_ago: int, details?: array<string, string|null>}>  $samples
     */
    public function __construct(
        private readonly Application $app,
        private readonly array $samples = [],
    ) {
    }

    public function recent(UserContext $user, int $limit): array
    {
        if ($this->app->environment('production') || !$user->isAuthenticated()) {
            return [];
        }

        $records = array_map(fn (array $sample) => new Record(
            (string) $sample['id'],
            (string) $sample['status'],
            now()->subMinutes((int) $sample['minutes_ago']),
            (array) ($sample['details'] ?? []),
        ), array_values($this->samples));

        usort($records, fn (Record $a, Record $b) => $b->createdAt <=> $a->createdAt);

        return array_slice($records, 0, $limit);
    }

    public function find(UserContext $user, string $id): ?Record
    {
        foreach ($this->recent($user, PHP_INT_MAX) as $record) {
            if ($record->id === $id) {
                return $record;
            }
        }

        return null;
    }
}

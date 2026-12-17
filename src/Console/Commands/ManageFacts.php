<?php

namespace Subodh\SmartAiAssistant\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Subodh\SmartAiAssistant\Facts\FactManager;
use Subodh\SmartAiAssistant\Models\Fact;
use Throwable;

class ManageFacts extends Command
{
    protected $signature = 'smart-ai:fact
        {action=list : list, set, remove, history or check (facts that answers use but that have no value)}
        {key? : The fact, e.g. support_email; answers use it as {{support_email}}}
        {value? : set: the text in the default language}
        {--text=* : set: the text in another language, as code:text (repeatable)}
        {--from= : set, remove: when it starts, e.g. "2027-04-01 00:00" in the app time zone (default: now)}';

    protected $description = 'Manage values that change over time (fees, contact details) used in knowledge base answers';

    public function handle(FactManager $facts)
    {
        try {
            return match ($this->argument('action')) {
                'list'    => $this->list($facts),
                'set'     => $this->set($facts),
                'remove'  => $this->remove($facts),
                'history' => $this->history($facts),
                'check'   => $this->check($facts),
                default   => throw new InvalidArgumentException('Unknown action; use list, set, remove, history or check.'),
            };
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return 1;
        }
    }

    private function list(FactManager $facts): int
    {
        $rows = $facts->current()->values()->map(fn (Fact $fact) => $this->row($fact, 'now'))
            ->concat($facts->scheduled()->map(fn (Fact $fact) => $this->row($fact, 'scheduled')));

        if ($rows->isEmpty()) {
            $this->info('No facts.');

            return 0;
        }

        $this->table(['Key', 'Text', 'Languages', 'From', 'Set by', 'Active'], $rows->all());

        return 0;
    }

    private function set(FactManager $facts): int
    {
        $texts = [config('smart-ai-assistant.locales.default', 'en') => (string) $this->argument('value')];

        foreach ((array) $this->option('text') as $text) {
            [$code, $value] = array_pad(explode(':', (string) $text, 2), 2, '');

            if (trim($code) === '' || trim($value) === '') {
                throw new InvalidArgumentException("Write --text as code:text, e.g. --text=\"hi:...\" (got \"{$text}\").");
            }

            $texts[trim($code)] = $value;
        }

        $fact = $facts->set($this->key(), $texts, $this->from(), 'console');
        $this->info("{$fact->key} is set from {$fact->starts_at->toDateTimeString()}.");

        return 0;
    }

    private function remove(FactManager $facts): int
    {
        $key = $this->key();

        if ($facts->history($key)->isEmpty()) {
            throw new InvalidArgumentException("There is no fact {$key}.");
        }

        $fact = $facts->remove($key, $this->from(), 'console');
        $this->info("{$fact->key} has no value from {$fact->starts_at->toDateTimeString()}; answers leave out the lines that use it.");

        return 0;
    }

    private function history(FactManager $facts): int
    {
        $rows = $facts->history($this->key());

        if ($rows->isEmpty()) {
            $this->info('No values yet.');

            return 0;
        }

        $this->table(
            ['Key', 'Text', 'Languages', 'From', 'Set by'],
            $rows->map(fn (Fact $fact) => array_slice($this->row($fact, ''), 0, 5))->all()
        );

        return 0;
    }

    private function check(FactManager $facts): int
    {
        $missing = $facts->missing();

        if ($missing === []) {
            $this->info('Every fact used in the knowledge base has a value.');

            return 0;
        }

        foreach ($missing as $key => $answers) {
            $this->error("{$key} has no value; used in {$answers} answer(s).");
        }

        return 1;
    }

    private function key(): string
    {
        return trim((string) $this->argument('key'));
    }

    private function from(): ?Carbon
    {
        $from = $this->option('from');

        if ($from === null) {
            return null;
        }

        try {
            return Carbon::parse((string) $from);
        } catch (Throwable) {
            throw new InvalidArgumentException('--from is not a date, e.g. --from="2027-04-01 00:00".');
        }
    }

    private function row(Fact $fact, string $active): array
    {
        $texts = (array) $fact->texts;

        return [
            $fact->key,
            $texts === [] ? '(withdrawn)' : mb_strimwidth((string) reset($texts), 0, 60, '…'),
            implode(', ', array_keys($texts)),
            $fact->starts_at?->toDateTimeString(),
            $fact->set_by ?? '-',
            $active,
        ];
    }
}

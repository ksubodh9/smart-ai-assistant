<?php

namespace Subodh\SmartAiAssistant\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Subodh\SmartAiAssistant\Facts\FactManager;
use Subodh\SmartAiAssistant\Faq\FaqRepository;
use Subodh\SmartAiAssistant\Faq\FaqSheet;
use Subodh\SmartAiAssistant\Faq\FaqSheetChecker;

class ImportFaq extends Command
{
    protected $signature = 'smart-ai:import-faq
        {file : The answers sheet (Excel or CSV), e.g. from smart-ai:export-faq. Needs the columns question and answer_en; with key and status, only approved rows are loaded}
        {--check : Show what would change and what is wrong; change nothing}
        {--domain= : Knowledge domain (service) for the entries; defaults to config default_service}
        {--replace : Delete FAQ entries of this domain that are not in the file}
        {--variants-marker=Also asked as: : Starts the last line of an answer that lists other phrasings, separated by ";"}';

    protected $description = 'Check and load the answers sheet: answers, translations, button labels, phrasings, first values of facts (sheet "Facts"), then update the search';

    public function handle(FaqSheet $reader, FaqSheetChecker $checker, FaqRepository $faq, FactManager $facts)
    {
        $service = $this->option('domain') ?: config('smart-ai-assistant.default_service', 'general');

        try {
            $sheet = $reader->read((string) $this->argument('file'), (string) $this->option('variants-marker'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return 1;
        }

        $report = $checker->check($sheet, $service);

        // Without key and status this is an older sheet: no list of what to improve in it
        if ($this->option('check') || $sheet['managed']) {
            foreach ($report['changes'] as $line) {
                $this->line($line);
            }

            foreach ($report['warnings'] as $line) {
                $this->warn($line);
            }
        }

        foreach ($report['errors'] as $line) {
            $this->error($line);
        }

        if ($this->option('check') || $report['errors'] !== []) {
            $this->info(sprintf(
                '%d changes, %d unchanged, %d drafts (not loaded), %d warnings, %d errors. Nothing was saved.',
                count($report['changes']),
                $report['unchanged'],
                $report['drafts'],
                count($report['warnings']),
                count($report['errors']),
            ));

            return $report['errors'] === [] ? 0 : 1;
        }

        $deleted = DB::transaction(function () use ($report, $sheet, $faq, $service) {
            foreach ($report['retire'] as $entry) {
                $entry->delete();
            }

            foreach ($report['load'] as $row) {
                $faq->store($service, $row);
            }

            return $this->option('replace') ? $faq->deleteExcept($service, $sheet['rows']) : 0;
        });

        $this->info(sprintf('Imported %d FAQ entries with %d phrasings (%s).', count($report['load']), array_sum(array_map(fn ($row) => count($row['phrasings']), $report['load'])), $service));

        if ($report['drafts'] > 0) {
            $this->info("Left out {$report['drafts']} drafts.");
        }

        if ($report['retire'] !== []) {
            $this->info('Retired ' . count($report['retire']) . ' entries.');
        }

        if ($deleted > 0) {
            $this->info("Deleted {$deleted} entries that are not in the file.");
        }

        $this->importFacts($sheet['facts'], $facts);

        foreach ($facts->missing() as $key => $answers) {
            $this->warn("Fact {$key} has no value; the lines that use it are left out of {$answers} answer(s).");
        }

        if (!config('smart-ai-assistant.capabilities.faq_search')) {
            $this->line('The FAQ search is off (capability faq_search). Run smart-ai:reindex before you turn it on.');

            return 0;
        }

        if ($this->call('smart-ai:reindex') !== 0) {
            $this->error('The answers are saved, but the search still has the earlier ones. Run smart-ai:reindex when the service is up.');

            return 1;
        }

        return 0;
    }

    /**
     * First values only: a fact that already has one is managed with smart-ai:fact.
     */
    private function importFacts(array $values, FactManager $facts): void
    {
        foreach ($values as $key => $value) {
            if ($facts->history($key)->isNotEmpty()) {
                $current = $facts->current([$key])->get($key);

                if ($current === null || !in_array($value, $current->texts, true)) {
                    $this->line("Fact {$key} already has a value; kept.");
                }

                continue;
            }

            try {
                $facts->set($key, [config('smart-ai-assistant.locales.default', 'en') => $value], null, 'import');
                $this->line("Fact {$key} set to: {$value}");
            } catch (InvalidArgumentException $e) {
                $this->warn("Fact {$key} skipped: {$e->getMessage()}");
            }
        }
    }
}

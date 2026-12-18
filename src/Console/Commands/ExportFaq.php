<?php

namespace Subodh\SmartAiAssistant\Console\Commands;

use Illuminate\Console\Command;
use Subodh\SmartAiAssistant\Facts\FactManager;
use Subodh\SmartAiAssistant\Faq\FaqRepository;
use Subodh\SmartAiAssistant\Faq\FaqSheet;
use Throwable;

class ExportFaq extends Command
{
    protected $signature = 'smart-ai:export-faq
        {file : Where to write the sheet, e.g. answers.xlsx}
        {--domain= : Knowledge domain (service); defaults to config default_service}
        {--force : Overwrite an existing file}';

    protected $description = 'Write the current FAQ answers to an Excel sheet, to edit and load again with smart-ai:import-faq';

    public function handle(FaqSheet $sheet, FaqRepository $faq, FactManager $facts)
    {
        $file = (string) $this->argument('file');
        $service = $this->option('domain') ?: config('smart-ai-assistant.default_service', 'general');

        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'xlsx') {
            $this->error('The file name must end in .xlsx.');

            return 1;
        }

        // It may hold drafts that are not in the database
        if (file_exists($file) && !$this->option('force')) {
            $this->error("{$file} exists already. Use another name, or --force to overwrite it.");

            return 1;
        }

        $rows = $faq->sheetRows($service);

        if ($rows === []) {
            $this->error("There are no FAQ entries ({$service}).");

            return 1;
        }

        $values = $facts->current()->map(fn ($fact) => (string) ($fact->texts[config('smart-ai-assistant.locales.default', 'en')] ?? reset($fact->texts)))->all();

        try {
            $sheet->write($file, $rows, $values);
        } catch (Throwable $e) {
            $this->error('Failed to write the file: ' . $e->getMessage());

            return 1;
        }

        $this->info(sprintf('Wrote %d FAQ entries and %d facts to %s.', count($rows), count($values), $file));

        return 0;
    }
}

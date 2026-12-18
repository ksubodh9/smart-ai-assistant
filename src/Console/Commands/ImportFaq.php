<?php

namespace Subodh\SmartAiAssistant\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Subodh\SmartAiAssistant\Facts\FactManager;
use Subodh\SmartAiAssistant\Faq\FaqRepository;
use Throwable;

class ImportFaq extends Command
{
    protected $signature = 'smart-ai:import-faq
        {file : Excel or CSV file. First sheet, by header: question (or query), answer_en (or draft_answer), and optionally answer_hi, label_en, label_hi}
        {--domain= : Knowledge domain (service) for the entries; defaults to config default_service}
        {--replace : Delete FAQ entries of this domain that are not in the file}
        {--variants-marker=Also asked as: : Starts the last line of an answer that lists other phrasings, separated by ";"}';

    protected $description = 'Import FAQ entries for the FAQ search, with other phrasings, button labels and first values of facts (sheet "Facts")';

    private const COLUMNS = [
        'question'  => ['question', 'query'],
        'answer_en' => ['answer_en', 'draft_answer'],
        'answer_hi' => ['answer_hi'],
        'label_en'  => ['label_en'],
        'label_hi'  => ['label_hi'],
    ];

    public function handle(FaqRepository $faq, FactManager $facts)
    {
        try {
            $book = $this->open((string) $this->argument('file'));
            $rows = $this->rows($book);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return 1;
        }

        $service = $this->option('domain') ?: config('smart-ai-assistant.default_service', 'general');

        [$phrasings, $deleted] = DB::transaction(function () use ($rows, $faq, $service) {
            $phrasings = 0;

            foreach ($rows as $row) {
                [$answer, $variants] = $this->splitVariants($row['answer_en']);
                $faq->save($service, $row['question'], $answer, $row['answer_hi'] ?: null, $variants, array_filter(['en' => $row['label_en'], 'hi' => $row['label_hi']]));
                $phrasings += count($variants);
            }

            return [$phrasings, $this->option('replace') ? $faq->deleteExcept($service, array_column($rows, 'question')) : 0];
        });

        $this->info(sprintf('Imported %d FAQ entries with %d phrasings (%s).', count($rows), $phrasings, $service));

        if ($deleted > 0) {
            $this->info("Deleted {$deleted} entries that are not in the file.");
        }

        $this->importFacts($book, $facts);

        foreach ($facts->missing() as $key => $answers) {
            $this->warn("Fact {$key} has no value; the lines that use it are left out of {$answers} answer(s).");
        }

        $this->line('Now run smart-ai:reindex to update the search.');

        return 0;
    }

    private function open(string $file): Spreadsheet
    {
        if (!is_file($file)) {
            throw new InvalidArgumentException("File not found: {$file}");
        }

        try {
            $reader = IOFactory::createReaderForFile($file);
            $reader->setReadDataOnly(true);

            return $reader->load($file);
        } catch (Throwable $e) {
            throw new InvalidArgumentException('Failed to read the file: ' . $e->getMessage());
        }
    }

    /**
     * @return list<array{question: string, answer_en: string, answer_hi: string, label_en: string, label_hi: string}>
     */
    private function rows(Spreadsheet $book): array
    {
        $rows = $book->getSheet(0)->toArray(null, true, false);
        $header = array_map(fn ($name) => mb_strtolower(trim((string) $name)), array_shift($rows) ?? []);
        $columns = [];

        foreach (self::COLUMNS as $field => $names) {
            $found = array_intersect($header, $names);
            $columns[$field] = $found === [] ? null : array_key_first($found);
        }

        if ($columns['question'] === null || $columns['answer_en'] === null) {
            throw new InvalidArgumentException('The first sheet needs the columns question and answer_en.');
        }

        $entries = [];

        foreach ($rows as $number => $row) {
            $entry = array_map(fn ($column) => $column === null ? '' : trim((string) ($row[$column] ?? '')), $columns);

            if ($entry['question'] === '' && $entry['answer_en'] === '') {
                continue;
            }

            if ($entry['question'] === '' || $entry['answer_en'] === '') {
                throw new InvalidArgumentException('Row ' . ($number + 2) . ' needs both a question and an answer.');
            }

            if (mb_strlen($entry['question']) > 255) {
                throw new InvalidArgumentException('Row ' . ($number + 2) . ': the question is longer than 255 characters.');
            }

            $entries[] = $entry;
        }

        if ($entries === []) {
            throw new InvalidArgumentException('The first sheet has no entries.');
        }

        return $entries;
    }

    /**
     * @return array{0: string, 1: list<string>} The answer users see, and the phrasings that only the search uses
     */
    private function splitVariants(string $answer): array
    {
        $marker = trim((string) $this->option('variants-marker'));
        $start = $marker === '' ? false : mb_strripos($answer, "\n" . $marker);

        if ($start === false) {
            return [$answer, []];
        }

        $variants = array_map('trim', explode(';', mb_substr($answer, $start + 1 + mb_strlen($marker))));

        return [trim(mb_substr($answer, 0, $start)), array_values(array_unique(array_filter($variants, fn ($v) => $v !== '')))];
    }

    /**
     * First values only: a fact that already has one is managed with smart-ai:fact.
     */
    private function importFacts(Spreadsheet $book, FactManager $facts): void
    {
        $sheet = $book->getSheetByName('Facts');

        if ($sheet === null) {
            return;
        }

        $locale = config('smart-ai-assistant.locales.default', 'en');

        foreach (array_slice($sheet->toArray(null, true, false), 1) as $row) {
            [$key, $value] = [trim((string) ($row[0] ?? '')), trim((string) ($row[1] ?? ''))];

            if ($key === '' || $value === '') {
                continue;
            }

            if ($facts->history($key)->isNotEmpty()) {
                $this->line("Fact {$key} already has a value; kept.");
                continue;
            }

            try {
                $facts->set($key, [$locale => $value], null, 'import');
                $this->line("Fact {$key} set to: {$value}");
            } catch (InvalidArgumentException $e) {
                $this->warn("Fact {$key} skipped: {$e->getMessage()}");
            }
        }
    }
}

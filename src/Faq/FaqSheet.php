<?php

namespace Subodh\SmartAiAssistant\Faq;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Subodh\SmartAiAssistant\Support\Locales;
use Throwable;

/**
 * The answers sheet: one row per FAQ entry, columns found by their header, and
 * a sheet "Facts" (key, value). Language columns are answer_<code> and
 * label_<code>, with "-" as "_": answer_hi_latn for hi-Latn.
 *
 * A row is an array: line, key, action, status, question, answers (code => text),
 * labels (code => text), phrasings (list), translations_ok, source, approved_by,
 * approved_on, review_by, note. Languages without a column are left out of
 * answers and labels.
 */
class FaqSheet
{
    /** The language of the master text; translations are made from it */
    public const MASTER = 'en';

    public const ACTIONS = ['', 'add', 'change', 'retire'];
    public const STATUSES = ['draft', 'approved'];

    private const TEXT_COLUMNS = ['key', 'action', 'status', 'source', 'approved_by', 'approved_on', 'review_by', 'note'];
    private const OTHER_NAMES = ['question' => 'query', 'answer_en' => 'draft_answer'];

    public function __construct(private readonly Locales $locales)
    {
    }

    /**
     * @return list<string> The master first; 'hi' has its own database column, so it is always there
     */
    public function languages(): array
    {
        return array_values(array_unique([self::MASTER, 'hi', ...array_column($this->locales->forScript(), 'code')]));
    }

    public static function column(string $prefix, string $language): string
    {
        return $prefix . '_' . str_replace('-', '_', strtolower($language));
    }

    /**
     * @param  string  $marker  Starts the last line of an answer that lists phrasings (older sheets)
     * @return array{rows: list<array>, facts: array<string, string>, managed: bool} managed: has the columns key and status
     *
     * @throws InvalidArgumentException
     */
    public function read(string $file, string $marker = ''): array
    {
        $book = $this->open($file);
        $lines = $book->getSheet(0)->toArray(null, true, false);
        $header = array_map(fn ($name) => mb_strtolower(trim((string) $name)), array_shift($lines) ?? []);

        foreach (self::OTHER_NAMES as $name => $other) {
            if (!in_array($name, $header, true) && ($at = array_search($other, $header, true)) !== false) {
                $header[$at] = $name;
            }
        }

        if (!in_array('question', $header, true) || !in_array('answer_en', $header, true)) {
            throw new InvalidArgumentException('The first sheet needs the columns question and answer_en.');
        }

        $rows = [];

        foreach ($lines as $number => $line) {
            $cells = [];

            foreach ($header as $at => $name) {
                if ($name !== '' && !isset($cells[$name])) {
                    $cells[$name] = $this->text($line[$at] ?? null, in_array($name, ['approved_on', 'review_by'], true));
                }
            }

            if (($cells['question'] . $cells['answer_en'] . ($cells['key'] ?? '')) !== '') {
                $rows[] = ['line' => $number + 2] + $this->row($cells, $marker);
            }
        }

        if ($rows === []) {
            throw new InvalidArgumentException('The first sheet has no entries.');
        }

        return [
            'rows'    => $rows,
            'facts'   => $this->facts($book),
            'managed' => in_array('key', $header, true) && in_array('status', $header, true),
        ];
    }

    /**
     * @param  list<array>  $rows  As read() returns them
     * @param  array<string, string>  $facts
     */
    public function write(string $file, array $rows, array $facts): void
    {
        $languages = $this->languages();
        $answers = array_map(fn ($code) => self::column('answer', $code), $languages);
        $labels = array_map(fn ($code) => self::column('label', $code), $languages);
        $header = ['key', 'action', 'status', 'question', ...$answers, 'translations_ok', ...$labels, 'phrasings', 'source', 'approved_by', 'approved_on', 'review_by', 'note'];

        $lines = array_map(fn (array $row) => [
            $row['key'], $row['action'], $row['status'], $row['question'],
            ...array_map(fn ($code) => $row['answers'][$code] ?? '', $languages),
            '',
            ...array_map(fn ($code) => $row['labels'][$code] ?? '', $languages),
            implode('; ', $row['phrasings']),
            $row['source'], $row['approved_by'], $row['approved_on'], $row['review_by'], $row['note'],
        ], $rows);

        $book = new Spreadsheet();
        $this->fill($book->getActiveSheet()->setTitle('Answers'), [$header, ...$lines], array_map(
            fn ($name) => match (true) {
                str_starts_with($name, 'answer_')                        => 60,
                in_array($name, ['question', 'phrasings', 'note'], true) => 40,
                default                                                  => 20,
            },
            $header,
        ));
        $this->fill($book->createSheet()->setTitle('Facts'), [['Key', 'Current value'], ...array_map(null, array_keys($facts), array_values($facts))], [30, 60]);

        (new Xlsx($book))->save($file);
    }

    private function fill($sheet, array $lines, array $widths): void
    {
        foreach ($lines as $y => $line) {
            foreach ($line as $x => $text) {
                if ((string) $text !== '') {
                    // As text: an answer that starts with "=" is not a formula, "10004" not a number
                    $sheet->getCell([$x + 1, $y + 1])->setValueExplicit((string) $text, DataType::TYPE_STRING);
                }
            }
        }

        foreach ($widths as $x => $width) {
            $sheet->getColumnDimensionByColumn($x + 1)->setWidth($width);
        }

        $sheet->getStyle([1, 1, count($widths), max(1, count($lines))])->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getStyle([1, 1, count($widths), 1])->getFont()->setBold(true);
        $sheet->freezePane('A2');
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

    private function text(mixed $value, bool $isDate): string
    {
        // Excel stores a typed date as a number
        if ($isDate && is_numeric($value)) {
            return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        return trim((string) $value);
    }

    private function row(array $cells, string $marker): array
    {
        $row = ['question' => $cells['question'], 'answers' => [], 'labels' => []];

        foreach (self::TEXT_COLUMNS as $name) {
            $row[$name] = $cells[$name] ?? '';
        }

        $row['action'] = mb_strtolower($row['action']);
        $row['status'] = mb_strtolower($row['status']);
        $row['translations_ok'] = in_array(mb_strtolower($cells['translations_ok'] ?? ''), ['yes', 'y', '1', 'true'], true);

        foreach ($this->languages() as $code) {
            foreach (['answers' => 'answer', 'labels' => 'label'] as $field => $prefix) {
                $column = self::column($prefix, $code);

                if (isset($cells[$column])) {
                    $row[$field][$code] = $cells[$column];
                }
            }
        }

        [$row['answers'][self::MASTER], $listed] = $this->splitPhrasings($row['answers'][self::MASTER], $marker);
        $row['phrasings'] = array_values(array_unique([...$listed, ...$this->list($cells['phrasings'] ?? '')]));

        return $row;
    }

    /**
     * @return array{0: string, 1: list<string>} The answer users see, and the phrasings that only the search uses
     */
    private function splitPhrasings(string $answer, string $marker): array
    {
        $start = trim($marker) === '' ? false : mb_strripos($answer, "\n" . trim($marker));

        return $start === false
            ? [$answer, []]
            : [trim(mb_substr($answer, 0, $start)), $this->list(mb_substr($answer, $start + 1 + mb_strlen(trim($marker))))];
    }

    /**
     * @return list<string>
     */
    private function list(string $text): array
    {
        return array_values(array_filter(array_map('trim', explode(';', $text)), fn ($part) => $part !== ''));
    }

    /**
     * @return array<string, string>
     */
    private function facts(Spreadsheet $book): array
    {
        $facts = [];

        foreach (array_slice($book->getSheetByName('Facts')?->toArray(null, true, false) ?? [], 1) as $line) {
            [$key, $value] = [trim((string) ($line[0] ?? '')), trim((string) ($line[1] ?? ''))];

            if ($key !== '' && $value !== '') {
                $facts[$key] = $value;
            }
        }

        return $facts;
    }
}

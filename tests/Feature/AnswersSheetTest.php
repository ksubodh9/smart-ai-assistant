<?php

namespace Subodh\SmartAiAssistant\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Subodh\SmartAiAssistant\Facts\FactManager;
use Subodh\SmartAiAssistant\Faq\FaqRepository;
use Subodh\SmartAiAssistant\Faq\FaqSheet;
use Subodh\SmartAiAssistant\Models\ErrorDefinition;
use Subodh\SmartAiAssistant\Tests\TestCase;

/**
 * The content update: export the answers sheet, change and approve rows, check, load.
 */
class AnswersSheetTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir() . '/' . uniqid('answers') . '.xlsx';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private static function row(array $changes = []): array
    {
        return $changes + [
            'key' => 'cash-out', 'action' => 'add', 'status' => 'approved', 'question' => 'How do I cash out?',
            'answers' => ['en' => "1. Open the page.\n2. Enter 200 or more.", 'hi' => "1. पेज खोलें।\n2. २०० या ज़्यादा डालें।", 'hi-Latn' => "1. Page kholein.\n2. 200 ya zyada daalein."],
            'labels' => ['en' => 'Cash out', 'hi' => 'कैश निकालना', 'hi-Latn' => 'Cash nikalna'],
            'phrasings' => ['cash kaise nikale', 'cash out'],
            'source' => 'Guide, section 3', 'approved_by' => 'Asha', 'approved_on' => '2026-12-18', 'review_by' => '2099-01-01', 'note' => '',
        ];
    }

    private function load(array $rows, array $facts = [], array $options = [])
    {
        app(FaqSheet::class)->write($this->file, $rows, $facts);

        return $this->artisan('smart-ai:import-faq', ['file' => $this->file] + $options);
    }

    private function answer(string $locale): array
    {
        config(['smart-ai-assistant.capabilities.faq_search' => true]);

        $block = $this->postJson('/smart-assistant/message', ['text' => 'cash kaise nikale', 'source' => 'typed', 'locale' => $locale])->json('blocks.0');
        config(['smart-ai-assistant.capabilities.faq_search' => false]); // the imports here do not update the search

        return $block;
    }

    public function test_approved_rows_answer_in_every_language_and_drafts_are_left_out(): void
    {
        $this->load([
            self::row(),
            self::row(['key' => 'other', 'status' => 'draft', 'question' => 'Unfinished', 'answers' => ['en' => ''], 'phrasings' => []]),
        ])->expectsOutputToContain('Imported 1 FAQ entries with 2 phrasings (AEPS).')->expectsOutputToContain('Left out 1 drafts.')->assertSuccessful();

        $this->assertSame(1, ErrorDefinition::count());
        $this->assertSame("1. Open the page.\n2. Enter 200 or more.", $this->answer('en')['text']);
        $this->assertStringContainsString('पेज खोलें', $this->answer('hi')['text']);
        $this->assertStringContainsString('Page kholein', $this->answer('hi-Latn')['text']);
    }

    public function test_check_lists_changes_and_saves_nothing(): void
    {
        $this->load([self::row()], [], ['--check' => true])
            ->expectsOutputToContain('Row 2 (cash-out): new, "How do I cash out?"')
            ->expectsOutputToContain('1 changes, 0 unchanged, 0 drafts (not loaded), 0 warnings, 0 errors. Nothing was saved.')
            ->assertSuccessful();
        $this->assertSame(0, ErrorDefinition::count());

        $this->load([self::row()])->assertSuccessful();
        $this->load([self::row()], [], ['--check' => true])->expectsOutputToContain('0 changes, 1 unchanged')->assertSuccessful();
        $this->load([self::row(['phrasings' => ['cash out'], 'labels' => ['en' => 'New'] + self::row()['labels']])], [], ['--check' => true])
            ->expectsOutputToContain('changed phrasings, label_en')->assertSuccessful();
    }

    public function test_the_key_allows_a_new_question(): void
    {
        app(FaqRepository::class)->save('AEPS', 'How do I cash out?', 'Old', null, [], []);
        $id = ErrorDefinition::sole()->id;

        $this->load([self::row()])->assertSuccessful(); // the older entry gets its key
        $this->load([self::row(['question' => 'How can I withdraw cash?'])])->assertSuccessful();

        $this->assertSame([$id, 'How can I withdraw cash?', 'cash-out'], [ErrorDefinition::sole()->id, ErrorDefinition::sole()->key_text, ErrorDefinition::sole()->meta['key']]);
    }

    public function test_a_translation_of_an_earlier_english_text_is_not_shown(): void
    {
        $this->load([self::row()])->assertSuccessful();
        $row = self::row();
        $row['answers']['en'] = "1. Open the new page.\n2. Enter 200 or more.";
        $row['answers']['hi'] = "1. नया पेज खोलें।\n2. 200 या ज़्यादा डालें।"; // redone; Hinglish is not

        // Loading twice does not make the Hinglish text current
        foreach ([1, 2] as $time) {
            $this->load([$row])->expectsOutputToContain('the hi-Latn answer is older than the English one')->assertSuccessful();
        }

        $this->assertStringContainsString('नया पेज', $this->answer('hi')['text']);
        $this->assertSame('hi', $this->answer('hi-Latn')['locale']); // the configured fallback

        // Nor does the export pass it on
        $this->artisan('smart-ai:export-faq', ['file' => $this->file, '--force' => true])->assertSuccessful();
        $exported = app(FaqSheet::class)->read($this->file)['rows'][0];
        $this->assertSame('', $exported['answers']['hi-Latn']);
        $this->assertStringContainsString('hi-Latn', $exported['note']);

        // Until someone confirms that it still fits
        app(FaqSheet::class)->write($this->file, [$row], []);
        $book = IOFactory::load($this->file);
        $column = array_search('translations_ok', $book->getSheet(0)->toArray()[0], true);
        $book->getSheet(0)->setCellValue([$column + 1, 2], 'yes');
        IOFactory::createWriter($book, 'Xlsx')->save($this->file);
        $this->artisan('smart-ai:import-faq', ['file' => $this->file])->assertSuccessful();
        $this->assertSame('hi-Latn', $this->answer('hi-Latn')['locale']);
    }

    public function test_retired_entries_are_not_found_any_more(): void
    {
        $this->load([self::row(), self::row(['key' => 'b', 'question' => 'Other?', 'phrasings' => []])])->assertSuccessful();
        $this->load([self::row(['action' => 'retire'])])->expectsOutputToContain('Retired 1 entries.')->assertSuccessful();

        $this->assertSame(['Other?'], ErrorDefinition::pluck('key_text')->all());
        $this->load([self::row(['action' => 'retire'])])->assertSuccessful(); // again: nothing to do
    }

    public function test_errors_stop_the_whole_import(): void
    {
        $bad = [
            'has the same key as row 2'                                     => ['question' => 'Another?'],
            'has the same question as row 2'                                => ['key' => 'b'],
            'needs a key'                                                   => ['key' => 'Not a key', 'question' => 'B?'],
            'unknown status "ok"'                                           => ['key' => 'b', 'question' => 'B?', 'status' => 'ok'],
            'unknown action "delete"'                                       => ['key' => 'b', 'question' => 'B?', 'action' => 'delete'],
            'nothing to change: no stored entry'                            => ['key' => 'b', 'question' => 'B?', 'action' => 'change'],
            'needs both a question and an answer'                           => ['key' => 'b', 'question' => 'B?', 'answers' => ['en' => '']],
            'the fact fee has no value'                                     => ['key' => 'b', 'question' => 'B?', 'answers' => ['en' => 'Pay {{fee}}.']],
            'the hi answer uses other facts'                                => ['key' => 'b', 'question' => 'B?', 'answers' => ['en' => 'Pay.', 'hi' => '{{fee}} दें।']],
            'the hi answer has numbers that the English one does not have: 5000' => ['key' => 'b', 'question' => 'B?', 'answers' => ['en' => 'Up to 500.', 'hi' => '5,000 तक।']],
        ];

        foreach ($bad as $message => $changes) {
            $this->load([self::row(), self::row($changes + ['phrasings' => []])])->expectsOutputToContain($message)->assertFailed();
        }

        $this->assertSame(0, ErrorDefinition::count());
        // With its value in the Facts sheet the fact is known
        $this->load([self::row($bad['the fact fee has no value'])], ['fee' => '₹10'])->assertSuccessful();
    }

    public function test_warnings_do_not_stop_it(): void
    {
        $this->load([
            self::row(['answers' => ['en' => 'Pay ₹10 in 2 days.', 'hi' => '₹10 दें।', 'hi-Latn' => ''], 'source' => '', 'review_by' => '2020-01-31']),
            self::row(['key' => 'b', 'question' => 'B?', 'phrasings' => ['Cash, out!'], 'labels' => ['en' => str_repeat('x', 41)]]),
        ])
            ->expectsOutputToContain('an amount is written in the answer')
            ->expectsOutputToContain('the hi answer lacks numbers of the English one: 2.')
            ->expectsOutputToContain('1 rows with no hi-Latn answer: 2.')
            ->expectsOutputToContain('1 rows with no source: 2.')
            ->expectsOutputToContain('was to be reviewed by 2020-01-31')
            ->expectsOutputToContain('the en label is longer than 40')
            ->expectsOutputToContain('is in row 2 and row 3')
            ->assertSuccessful();
    }

    public function test_what_is_exported_can_be_loaded_unchanged(): void
    {
        $this->load([self::row(['answers' => ['en' => '=Pay {{fee}}', 'hi' => '{{fee}}', 'hi-Latn' => '{{fee}} dein']]), self::row(['key' => 'b', 'question' => 'B?', 'phrasings' => ['10004']])], ['fee' => '₹10'])->assertSuccessful();
        app(FaqRepository::class)->save('AEPS', 'No key yet?', 'A', null, [], ['en' => 'Cash out']);
        app(FactManager::class)->set('fee', ['en' => '₹12']);

        $this->artisan('smart-ai:export-faq', ['file' => $this->file])->expectsOutputToContain('exists already')->assertFailed();
        $this->artisan('smart-ai:export-faq', ['file' => $this->file, '--force' => true])->expectsOutputToContain('Wrote 3 FAQ entries and 1 facts')->assertSuccessful();

        $sheet = app(FaqSheet::class)->read($this->file);
        $this->assertSame(['fee' => '₹12'], $sheet['facts']);
        $this->assertSame(['cash-out', 'b', 'cash-out-2'], array_column($sheet['rows'], 'key'));
        $this->assertSame(['10004'], $sheet['rows'][1]['phrasings']);
        $this->artisan('smart-ai:import-faq', ['file' => $this->file, '--check' => true])->expectsOutputToContain('1 changes, 2 unchanged')->assertSuccessful(); // only the new key
    }

    public function test_loading_updates_the_search_when_it_is_on(): void
    {
        config(['smart-ai-assistant.capabilities.faq_search' => true]);
        Http::fake(['*/v1/info' => Http::response(['thresholds' => ['calibrated' => true]]), '*' => Http::sequence()->push(['ok' => true])->push([], 500)]);

        $this->load([self::row()])->expectsOutputToContain('Indexed 1 entries with 2 phrasings.')->assertSuccessful();
        $this->load([self::row()])->expectsOutputToContain('the search still has the earlier ones')->assertFailed();
    }
}

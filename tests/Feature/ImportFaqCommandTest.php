<?php

namespace Subodh\SmartAiAssistant\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Subodh\SmartAiAssistant\Facts\FactManager;
use Subodh\SmartAiAssistant\Faq\FaqRepository;
use Subodh\SmartAiAssistant\Models\ErrorDefinition;
use Subodh\SmartAiAssistant\Tests\TestCase;

class ImportFaqCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(sys_get_temp_dir(), 'faq') . '.xlsx';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function write(array $rows, array $facts = []): void
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray($rows);

        if ($facts !== []) {
            $book->createSheet()->setTitle('Facts')->fromArray([['Key', 'Current value'], ...$facts]);
        }

        (new Xlsx($book))->save($this->file);
    }

    private function import(array $options = [])
    {
        return $this->artisan('smart-ai:import-faq', ['file' => $this->file] + $options);
    }

    public function test_it_imports_answers_phrasings_labels_and_first_facts(): void
    {
        $this->write([
            ['query', 'draft_answer', 'answer_hi', 'label_en', 'label_hi'],
            ['How much is it?', "It costs {{fee}}.\n\nAlso asked as: price; फीस कितनी है; price", null, 'Fee', 'फीस'],
            ['Where are you?', 'Here: {{place}}', 'यहाँ', null, null],
        ], [['fee', '₹10']]);

        $this->import()
            ->expectsOutputToContain('Imported 2 FAQ entries with 2 phrasings (AEPS).')
            ->expectsOutputToContain('Fact fee set to: ₹10')
            ->expectsOutputToContain('Fact place has no value')
            ->assertSuccessful();

        $entry = ErrorDefinition::firstWhere('key_text', 'How much is it?');
        $this->assertSame('It costs {{fee}}.', $entry->answer_en);
        $this->assertNull($entry->answer_hi);
        $this->assertEquals(['match' => 'faq', 'variants' => ['price', 'फीस कितनी है'], 'label' => ['en' => 'Fee', 'hi' => 'फीस']], $entry->meta);
    }

    public function test_importing_again_updates_and_keeps_changed_facts(): void
    {
        $this->write([['question', 'answer_en'], ['Q1', 'A1']], [['fee', '₹10']]);
        $this->import()->assertSuccessful();
        $id = ErrorDefinition::sole()->id;
        app(FactManager::class)->set('fee', ['en' => '₹12']);

        $this->write([['question', 'answer_en'], ['Q1', 'A1 new']], [['fee', '₹10']]);
        $this->import()->expectsOutputToContain('Fact fee already has a value; kept.')->assertSuccessful();

        $this->assertSame([$id, 'A1 new'], [ErrorDefinition::sole()->id, ErrorDefinition::sole()->answer_en]);
        $this->assertSame('₹12', app(FactManager::class)->current()['fee']->texts['en']);
    }

    public function test_replace_deletes_only_faq_entries_of_the_domain(): void
    {
        $faq = app(FaqRepository::class);
        $faq->save('AEPS', 'Old question', 'x', null, [], []);
        $faq->save('OTHER', 'Other domain', 'x', null, [], []);
        ErrorDefinition::create(['service' => 'AEPS', 'key_text' => 'plain error', 'answer_en' => 'x']);

        $this->write([['question', 'answer_en'], ['New question', 'A']]);
        $this->import(['--replace' => true])->expectsOutputToContain('Deleted 1 entries')->assertSuccessful();

        $this->assertSame(['New question', 'Other domain', 'plain error'], ErrorDefinition::orderBy('key_text')->pluck('key_text')->all());
    }

    public function test_bad_files_change_nothing(): void
    {
        foreach ([
            [[['a', 'b'], ['Q', 'A']], 'needs the columns question and answer_en'],
            [[['question', 'answer_en'], ['Q1', 'A1'], ['Q2', null]], 'Row 3: needs both'],
            [[['question', 'answer_en'], [str_repeat('q', 256), 'A']], 'longer than 255'],
            [[['question', 'answer_en']], 'no entries'],
        ] as [$rows, $message]) {
            $this->write($rows);
            $this->import()->expectsOutputToContain($message)->assertFailed();
        }

        $this->assertSame(0, ErrorDefinition::count());
        $this->artisan('smart-ai:import-faq', ['file' => '/nope.xlsx'])->expectsOutputToContain('File not found')->assertFailed();
    }
}

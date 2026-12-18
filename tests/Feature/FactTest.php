<?php

namespace Subodh\SmartAiAssistant\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Subodh\SmartAiAssistant\Facts\FactManager;
use Subodh\SmartAiAssistant\Models\ErrorDefinition;
use Subodh\SmartAiAssistant\Models\Fact;
use Subodh\SmartAiAssistant\Tests\TestCase;

/**
 * Facts: values that change over time, filled into knowledge base answers.
 */
class FactTest extends TestCase
{
    use RefreshDatabase;

    private function answer(string $en, ?string $hi = null): void
    {
        ErrorDefinition::create(['service' => 'AEPS', 'key_text' => 'form fee', 'answer_en' => $en, 'answer_hi' => $hi]);
    }

    private function ask(array $payload = [])
    {
        return $this->postJson('/smart-assistant/message', $payload + ['text' => 'what is the form fee today']);
    }

    private function facts(): FactManager
    {
        return app(FactManager::class);
    }

    public function test_a_new_value_shows_at_once_and_the_old_one_stays_as_history(): void
    {
        $this->answer("The fee is {{form_fee}}.\nPay from the wallet.");
        $this->facts()->set('form_fee', ['en' => '₹10']);
        $this->ask()->assertJsonPath('blocks.0.text', "The fee is ₹10.\nPay from the wallet.");

        $this->facts()->set('form_fee', ['en' => '₹12']);
        $this->ask()->assertJsonPath('blocks.0.text', "The fee is ₹12.\nPay from the wallet.");
        $this->assertSame(['₹12', '₹10'], $this->facts()->history('form_fee')->map(fn ($f) => $f->texts['en'])->all());
    }

    public function test_a_scheduled_value_waits_for_its_time(): void
    {
        $this->answer('Fee: {{form_fee}}');
        $this->facts()->set('form_fee', ['en' => 'none']);
        $this->facts()->set('form_fee', ['en' => '₹99'], now()->addDay());

        $this->ask()->assertJsonPath('blocks.0.text', 'Fee: none');
        $this->travel(25)->hours();
        $this->ask()->assertJsonPath('blocks.0.text', 'Fee: ₹99');
    }

    public function test_a_line_without_a_value_is_left_out(): void
    {
        $this->answer("Open the form.\n\nFee: {{form_fee}}\n\nThen submit.");
        $this->ask()->assertJsonPath('blocks.0.text', "Open the form.\n\nThen submit.");

        $this->facts()->set('form_fee', ['en' => '₹10']);
        $this->facts()->remove('form_fee');
        $this->ask()->assertJsonPath('blocks.0.text', "Open the form.\n\nThen submit.");
    }

    public function test_an_answer_with_nothing_left_is_not_an_answer(): void
    {
        $this->answer('Fee: {{form_fee}}');

        $this->ask()->assertJsonPath('meta.source', 'unknown');
    }

    public function test_the_value_is_in_the_language_of_the_answer_or_the_default(): void
    {
        $this->answer('Fee: {{form_fee}}, mail {{mail}}', 'शुल्क: {{form_fee}}, ईमेल {{mail}}');
        $this->facts()->set('form_fee', ['en' => 'no fee', 'hi' => 'कोई शुल्क नहीं']);
        $this->facts()->set('mail', ['en' => 'help@example.com']);

        $this->ask(['locale' => 'hi'])->assertJsonPath('blocks.0.text', 'शुल्क: कोई शुल्क नहीं, ईमेल help@example.com');
        $this->ask(['locale' => 'en'])->assertJsonPath('blocks.0.text', 'Fee: no fee, mail help@example.com');
    }

    public function test_hindi_letters_survive_the_line_handling(): void
    {
        // अ ends in byte 0x85, which a byte-wise \R takes for a line break
        $this->answer('x', "अभी अपना शुल्क: {{form_fee}}\nऔर अंत");
        $this->facts()->set('form_fee', ['en' => '₹10']);

        $this->ask(['locale' => 'hi'])->assertJsonPath('blocks.0.text', "अभी अपना शुल्क: ₹10\nऔर अंत");
    }

    public function test_answers_without_placeholders_do_not_query_facts(): void
    {
        $this->answer('Nothing to fill in.');
        DB::enableQueryLog();

        $this->ask()->assertJsonPath('blocks.0.text', 'Nothing to fill in.');
        $this->assertStringNotContainsString('smart_ai_facts', json_encode(DB::getQueryLog()));
    }

    public function test_command_sets_lists_schedules_and_removes(): void
    {
        $this->artisan('smart-ai:fact', ['action' => 'set', 'key' => 'form_fee', 'value' => '₹10', '--text' => ['hi:दस रुपये']])->assertSuccessful();
        $fact = Fact::sole();
        $this->assertSame(['en' => '₹10', 'hi' => 'दस रुपये'], $fact->texts);
        $this->assertSame('console', $fact->set_by);

        $this->artisan('smart-ai:fact', ['action' => 'set', 'key' => 'form_fee', 'value' => '₹12', '--from' => '+2 days'])->assertSuccessful();
        $this->artisan('smart-ai:fact')->expectsOutputToContain('₹10')->expectsOutputToContain('scheduled')->assertSuccessful();

        $this->artisan('smart-ai:fact', ['action' => 'remove', 'key' => 'form_fee'])->assertSuccessful();
        $this->assertTrue($this->facts()->current()->isEmpty());
        $this->artisan('smart-ai:fact', ['action' => 'history', 'key' => 'form_fee'])->expectsOutputToContain('(withdrawn)')->assertSuccessful();
    }

    public function test_command_check_names_facts_without_a_value(): void
    {
        $this->answer('{{form_fee}} {{mail}}', '{{form_fee}}');
        $this->facts()->set('mail', ['en' => 'help@example.com']);

        $this->artisan('smart-ai:fact', ['action' => 'check'])->expectsOutputToContain('form_fee has no value; used in 1 answer(s)')->assertFailed();
        $this->facts()->set('form_fee', ['en' => '₹10']);
        $this->artisan('smart-ai:fact', ['action' => 'check'])->assertSuccessful();
    }

    public function test_command_rejects_bad_input(): void
    {
        foreach ([
            [['action' => 'set', 'key' => 'Form Fee', 'value' => 'x'], 'lower-case'],
            [['action' => 'set', 'key' => 'fee'], 'at least one language'],
            [['action' => 'set', 'key' => 'fee', 'value' => '{{other}}'], 'cannot contain'],
            [['action' => 'set', 'key' => 'fee', 'value' => str_repeat('x', 501)], 'longer than 500'],
            [['action' => 'set', 'key' => 'fee', 'value' => 'x', '--from' => 'someday maybe'], 'not a date'],
            [['action' => 'set', 'key' => 'fee', 'value' => 'x', '--text' => ['no-colon']], 'code:text'],
            [['action' => 'remove', 'key' => 'fee'], 'no fact'],
            [['action' => 'nope'], 'Unknown action'],
        ] as [$arguments, $message]) {
            $this->artisan('smart-ai:fact', $arguments)->expectsOutputToContain($message)->assertFailed();
        }

        $this->assertSame(0, Fact::count());
    }
}

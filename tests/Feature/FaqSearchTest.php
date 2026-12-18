<?php

namespace Subodh\SmartAiAssistant\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Subodh\SmartAiAssistant\Facts\FactManager;
use Subodh\SmartAiAssistant\Faq\FaqRepository;
use Subodh\SmartAiAssistant\Models\Conversation;
use Subodh\SmartAiAssistant\Models\ErrorDefinition;
use Subodh\SmartAiAssistant\Models\Message;
use Subodh\SmartAiAssistant\Tests\TestCase;

/**
 * FAQ search by meaning: the retrieval service decides, this package words the
 * reply, and everything works without the service.
 */
class FaqSearchTest extends TestCase
{
    use RefreshDatabase;

    private ErrorDefinition $mpin;
    private ErrorDefinition $login;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'smart-ai-assistant.capabilities.faq_search' => true,
            'smart-ai-assistant.retrieval.token' => 'secret-token',
        ]);

        $faq = app(FaqRepository::class);
        $this->mpin = $faq->save('AEPS', 'How do I reset my MPIN?', 'Open Profile.', 'प्रोफ़ाइल खोलें।', ['mpin bhul gaya', 'एमपिन भूल गया'], ['en' => 'Reset MPIN', 'hi' => 'MPIN रीसेट']);
        $this->login = $faq->save('AEPS', 'How do I change my password?', 'Use Forgot Password.', null, [], []);
    }

    private function service(string $decision, array $ids = [], int $status = 200): void
    {
        Http::fake(['*/v1/search' => Http::response([
            'decision' => $decision,
            'results'  => array_map(fn ($id) => ['kind' => 'faq', 'id' => $id, 'score' => 0.9, 'band' => 'high'], $ids),
        ], $status)]);
    }

    private function ask(string $text, array $payload = [])
    {
        return $this->postJson('/smart-assistant/message', $payload + ['text' => $text]);
    }

    public function test_a_confident_match_gets_the_stored_answer_and_a_way_out(): void
    {
        $this->service('answer', [$this->mpin->id, $this->login->id]);

        $this->ask('transaction wala code yaad nahi hai', ['locale' => 'hi'])->assertOk()
            ->assertJsonPath('meta.source', 'kb')
            ->assertJsonPath('blocks.0.text', 'प्रोफ़ाइल खोलें।')
            ->assertJsonPath('actions.0.id', 'other')
            ->assertJsonCount(1, 'actions');

        $this->assertSame('resolved', Conversation::sole()->status);
        $this->assertSame($this->mpin->id, Message::where('sender_type', 'ai')->sole()->data['matched_error_id']);
    }

    public function test_the_service_gets_redacted_text_and_the_token(): void
    {
        $this->service('none');
        $this->ask('mpin for 9876543210 is not working today');

        Http::assertSent(function (Request $request) {
            $this->assertStringNotContainsString('9876543210', $request->body());
            $this->assertSame(['faq'], $request['kinds']);
            $this->assertSame('AEPS', $request['domain']);

            return $request->hasHeader('Authorization', 'Bearer secret-token') && $request->url() === 'http://127.0.0.1:8001/v1/search';
        });
    }

    public function test_an_unsure_match_asks_with_buttons_and_the_pick_is_answered(): void
    {
        $this->actingAs(new GenericUser(['id' => 42, 'name' => 'U']));
        $this->service('ambiguous', [$this->login->id, 999, $this->mpin->id]);

        $reply = $this->ask('pin or password problem in my app')->assertJsonPath('blocks.0.text', 'Is it one of these?');
        $this->assertSame(['How do I change my password?', 'Reset MPIN', 'Something else'], array_column($reply['actions'], 'label'));
        $this->assertSame('open', Conversation::sole()->status);
        $this->assertSame([$this->login->id, $this->mpin->id], Message::where('sender_type', 'ai')->sole()->data['candidates']);

        $this->postJson('/smart-assistant/faq', ['entry' => $reply['actions'][1]['entry'], 'conversation_id' => $reply['conversation_id']])
            ->assertOk()
            ->assertJsonPath('blocks.0.text', 'Open Profile.')
            ->assertJsonPath('actions', [])
            ->assertJsonPath('conversation_id', $reply['conversation_id']);
        $this->assertSame('Reset MPIN', Message::where('sender_type', 'user')->latest('id')->first()->message);
    }

    public function test_a_vague_message_gets_a_choice_even_for_a_confident_match(): void
    {
        $this->service('answer', [$this->mpin->id, $this->login->id]);

        foreach (['error aa raha hai', 'एरर आ रहा है', 'refund nahi aaya', 'pan card issue'] as $text) {
            $reply = $this->ask($text, ['locale' => 'en'])->assertJsonPath('blocks.0.text', 'Is it one of these?');
            $this->assertSame(['Reset MPIN', 'How do I change my password?', 'Something else'], array_column($reply['actions'], 'label'), $text);
        }

        // Says what fails: answered
        $this->ask('mpin error aa raha hai', ['locale' => 'en'])->assertJsonPath('blocks.0.text', 'Open Profile.');
    }

    public function test_an_error_on_the_page_is_answered_word_for_word_without_the_service(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));
        $faq = app(FaqRepository::class);
        $faq->save('AEPS', 'Bank declined', 'Contact the bank.', null, ['Suspected Fraud', 'declined'], []);
        $faq->save('AEPS', 'Not linked', 'Select another bank.', null, ['Customer  number is not linked with Selected Bank.', 'shared by two'], []);
        $faq->save('AEPS', 'Other', 'Other.', null, ['shared by two'], []);

        $page = fn (string $text) => $this->ask($text, ['source' => 'page_error']);

        // The longest phrasing wins; case, punctuation and spaces do not matter
        $page("Reason: CW failed, suspected fraud. Customer number is NOT linked\nwith selected bank, Status Code: 10004")
            ->assertJsonPath('blocks.0.text', 'Select another bank.')->assertJsonPath('actions.0.id', 'other');
        $page('CW failed - SUSPECTED FRAUD, Code: 1')->assertJsonPath('blocks.0.text', 'Contact the bank.');
        Http::assertNothingSent();

        // One word, part of a word, or a phrasing of two entries does not decide
        foreach (['Payment was declined at 10:30', 'Unsuspected fraudster at the door', 'This is shared by two entries'] as $text) {
            $page($text)->assertJsonPath('meta.source', 'unknown');
        }
    }

    public function test_typed_messages_need_a_longer_phrasing_and_vague_ones_stay_a_choice(): void
    {
        $this->service('ambiguous', [$this->login->id, $this->mpin->id]);
        $faq = app(FaqRepository::class);
        $faq->save('AEPS', 'Bank declined', 'Contact the bank.', null, ['Suspected Fraud', 'bank says no again', 'error aa raha hai'], []);

        $this->ask('my card shows suspected fraud now')->assertJsonPath('blocks.0.text', 'Is it one of these?');
        $this->ask('error aa raha hai', ['locale' => 'en'])->assertJsonPath('blocks.0.text', 'Is it one of these?');
        $this->ask('Suspected fraud!')->assertJsonPath('blocks.0.text', 'Contact the bank.');
        $this->ask('help, the bank says no again today')->assertJsonPath('blocks.0.text', 'Contact the bank.');
    }

    public function test_no_match_goes_on_to_the_next_strategy(): void
    {
        $this->service('none', [$this->mpin->id]);

        $this->ask('something about the moon and stars')->assertJsonPath('meta.source', 'unknown')->assertJsonPath('actions.0.id', 'escalate');
    }

    public function test_a_question_taken_for_a_request_for_a_person_is_answered_and_keeps_the_ticket_button(): void
    {
        $this->service('answer', [$this->login->id]);

        $reply = $this->ask('forgot my password what to do')->assertJsonPath('blocks.0.text', 'Use Forgot Password.');
        $this->assertSame(['escalate', 'other'], array_column($reply['actions'], 'id'));
    }

    public function test_a_request_for_a_person_is_not_met_with_a_guess(): void
    {
        $this->service('ambiguous', [$this->login->id, $this->mpin->id]);

        $this->ask('I want to talk to a human')->assertJsonPath('meta.source', 'escalation');
    }

    public function test_greetings_and_abuse_never_reach_the_service(): void
    {
        $this->service('answer', [$this->mpin->id]);

        $this->ask('hello')->assertJsonPath('meta.source', 'greeting');
        $this->ask('you bastard')->assertJsonPath('meta.source', 'abuse_severe');
        Http::assertNothingSent();
    }

    public function test_facts_are_filled_in(): void
    {
        $this->mpin->update(['answer_en' => "Write to {{support_email}}.\nOr open Profile."]);
        app(FactManager::class)->set('support_email', ['en' => 'help@example.com']);
        $this->service('answer', [$this->mpin->id]);

        $this->ask('how to set the mpin again', ['locale' => 'en'])->assertJsonPath('blocks.0.text', "Write to help@example.com.\nOr open Profile.");
    }

    public function test_a_deleted_best_match_is_not_replaced_by_the_second(): void
    {
        $this->service('answer', [999, $this->mpin->id]);

        $this->ask('how to set the mpin again')->assertJsonPath('meta.source', 'unknown');
    }

    public function test_a_failing_service_is_skipped_for_a_while_and_then_tried_again(): void
    {
        $this->service('answer', [$this->mpin->id], 503);

        $this->ask('how to set the mpin again')->assertOk()->assertJsonPath('meta.source', 'unknown');
        $this->ask('how to set the mpin again please')->assertOk();
        Http::assertSentCount(1);

        $this->travel(31)->seconds();
        $this->ask('how to set the mpin again now');
        Http::assertSentCount(2);
    }

    public function test_a_timeout_or_a_strange_response_does_not_break_the_reply(): void
    {
        config(['smart-ai-assistant.retrieval.retry_after' => 0]);

        foreach ([fn () => throw new ConnectionException('timeout'), fn () => Http::response('<html>'), fn () => Http::response(['decision' => 'maybe'])] as $response) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            Http::fake(['*' => $response]);
            $this->ask('how to set the mpin again')->assertOk()->assertJsonPath('meta.source', 'unknown');
        }
    }

    public function test_picking_something_that_is_not_an_faq_entry(): void
    {
        $other = ErrorDefinition::create(['service' => 'AEPS', 'key_text' => 'x', 'answer_en' => 'internal']);

        foreach ([999, $other->id] as $id) {
            $this->postJson('/smart-assistant/faq', ['entry' => $id])->assertOk()->assertJsonPath('actions.0.id', 'escalate');
        }
        $this->postJson('/smart-assistant/faq', [])->assertUnprocessable();
    }

    public function test_switched_off_nothing_is_sent(): void
    {
        config(['smart-ai-assistant.capabilities.faq_search' => false]);
        Http::fake();

        $this->ask('how to set the mpin again')->assertJsonPath('meta.source', 'unknown');
        Http::assertNothingSent();
    }

    public function test_reindex_sends_questions_and_phrasings_but_no_answers(): void
    {
        ErrorDefinition::create(['service' => 'AEPS', 'key_text' => 'plain error text', 'answer_en' => 'x']);
        Http::fake([
            '*/v1/index/faq' => Http::response(['ok' => true]),
            '*/v1/info' => Http::response(['thresholds' => ['calibrated' => true]]),
        ]);

        $this->artisan('smart-ai:reindex')->expectsOutputToContain('Indexed 2 entries with 2 phrasings.')
            ->doesntExpectOutputToContain('no calibrated thresholds')->assertSuccessful();

        Http::assertSent(function (Request $request) {
            if (!str_ends_with($request->url(), '/v1/index/faq')) {
                return false;
            }

            $this->assertSame('PUT', $request->method());
            $this->assertSame([$this->mpin->id, $this->login->id], array_column($request['entries'], 'id'));
            $this->assertSame([['text' => 'mpin bhul gaya', 'lang' => 'mixed'], ['text' => 'एमपिन भूल गया', 'lang' => 'hi']], $request['entries'][0]['variants']);
            $this->assertStringNotContainsString('Open Profile', $request->body());

            return true;
        });
    }

    public function test_reindex_warns_when_the_service_is_not_calibrated(): void
    {
        Http::fake(['*' => Http::response(['thresholds' => ['calibrated' => false]])]);

        $this->artisan('smart-ai:reindex')->expectsOutputToContain('no calibrated thresholds')->assertSuccessful();
    }

    public function test_reindex_reports_a_failure(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 'unauthorized']], 401)]);

        $this->artisan('smart-ai:reindex')->expectsOutputToContain('HTTP 401 from /v1/index/faq (unauthorized)')->assertFailed();
    }
}

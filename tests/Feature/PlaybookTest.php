<?php

namespace Subodh\SmartAiAssistant\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Subodh\SmartAiAssistant\Core\Contracts\EscalationChannel;
use Subodh\SmartAiAssistant\Core\Contracts\RecordSource;
use Subodh\SmartAiAssistant\Core\Data\EscalationRequest;
use Subodh\SmartAiAssistant\Core\Data\EscalationResult;
use Subodh\SmartAiAssistant\Core\Data\Record;
use Subodh\SmartAiAssistant\Core\Data\UserContext;
use Subodh\SmartAiAssistant\Facts\FactManager;
use Subodh\SmartAiAssistant\Models\Conversation;
use Subodh\SmartAiAssistant\Models\Message;
use Subodh\SmartAiAssistant\Playbooks\PlaybookRegistry;
use Subodh\SmartAiAssistant\Tests\TestCase;

/**
 * Playbooks: status replies from the user's own records, run with the
 * MaddoxPay reference config (payout_pending).
 */
class PlaybookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        FakeRecordSource::$records = [];
        FakeRecordSource::$fail = false;

        config([
            'smart-ai-assistant.capabilities.playbooks' => true,
            'smart-ai-assistant.playbooks.payout_pending.source' => FakeRecordSource::class,
        ]);
    }

    private function record(string $id, string $status, int $minutesAgo = 60, array $details = ['amount' => '₹500.00'], int $user = 42): void
    {
        FakeRecordSource::$records[$user][] = new Record($id, $status, now()->subMinutes($minutesAgo), $details);
    }

    private function login(?int $user = 42): static
    {
        return $user === null ? $this : $this->actingAs(new GenericUser(['id' => $user, 'name' => 'U']));
    }

    private function ask(string $text, ?int $user = 42, array $payload = [])
    {
        return $this->login($user)->postJson('/smart-assistant/message', $payload + ['text' => $text]);
    }

    private function pick(string $record, ?int $user = 42, array $payload = [])
    {
        return $this->login($user)->postJson('/smart-assistant/record', $payload + ['playbook' => 'payout_pending', 'record' => $record]);
    }

    public function test_one_record_gets_its_status_and_the_conversation_stays_pending(): void
    {
        $this->record('7', 'processing');

        $reply = $this->ask('my payout is not received')->assertOk()
            ->assertJsonPath('meta.source', 'playbook')->assertJsonPath('actions', []);

        $this->assertStringContainsString('**₹500.00**', $reply['blocks'][0]['text']);
        $this->assertStringContainsString('still being processed', $reply['blocks'][0]['text']);
        $this->assertSame('pending', Conversation::sole()->status);
        $this->assertSame(['payout_pending', '7', 'processing'], array_values(array_intersect_key(
            Message::where('sender_type', 'ai')->sole()->data, array_flip(['playbook', 'record', 'status'])
        )));
    }

    public function test_the_usual_time_is_only_stated_when_the_fact_is_set(): void
    {
        $this->record('7', 'processing');
        $this->assertStringNotContainsString('usually', $this->pick('7')['blocks'][0]['text']);

        app(FactManager::class)->set('payout_credit_time', ['en' => '4 hours']);
        $this->assertStringContainsString('within 4 hours.', $this->pick('7')['blocks'][0]['text']);
    }

    public function test_several_records_become_buttons_with_open_ones_first(): void
    {
        $this->record('done', 'success', 10);
        $this->record('old', 'success', 60 * 24 * 30);
        $this->record('open', 'processing', 3000);

        $reply = $this->ask('payout kab aayega', payload: ['locale' => 'en'])->assertJsonPath('blocks.0.text', 'Which one do you mean?');

        $this->assertSame(['record', 'record', 'other'], array_column($reply['actions'], 'id'));
        $this->assertSame(['open', 'done'], array_column($reply['actions'], 'record'));
        $this->assertStringStartsWith('Payout ₹500.00, ', $reply['actions'][0]['label']);
        $this->assertSame('open', Conversation::sole()->status);
    }

    public function test_overdue_record_offers_a_ticket_that_carries_verified_facts(): void
    {
        $this->app->bind(EscalationChannel::class, FakeFactsChannel::class);
        $this->record('7', 'processing', 1441, ['amount' => '₹500.00', 'bank_reference' => null]);

        $action = $this->pick('7')->assertJsonPath('actions.0.id', 'escalate')->assertJsonPath('actions.0.confirm', true)['actions'][0];
        $this->assertSame('unresolved', Conversation::sole()->status);

        $this->login()->postJson('/smart-assistant/escalate', [
            'message' => 'Please check', 'playbook' => $action['playbook'], 'record' => $action['record'],
        ])->assertCreated();

        $request = FakeFactsChannel::$request;
        $this->assertSame(['Issue', 'Record', 'Amount', 'Status', 'Date'], array_keys($request->facts));
        $this->assertSame('processing', $request->facts['Status']);
        $this->assertStringContainsString('Amount: ₹500.00; Status: processing', $request->errorContext);
        $this->assertSame(['PAYOUT'], $request->domains);
    }

    public function test_a_ticket_cannot_carry_facts_of_someone_elses_record(): void
    {
        $this->app->bind(EscalationChannel::class, FakeFactsChannel::class);
        $this->record('9', 'processing', user: 7);

        $this->login()->postJson('/smart-assistant/escalate', ['message' => 'Check', 'playbook' => 'payout_pending', 'record' => '9'])->assertCreated();

        $this->assertSame([], FakeFactsChannel::$request->facts);
        $this->assertNull(FakeFactsChannel::$request->errorContext);
    }

    public function test_success_is_resolved_with_a_way_to_say_it_did_not_arrive(): void
    {
        $this->record('7', 'SUCCESS', details: ['amount' => '₹500.00', 'bank_reference' => 'UTR1']);

        $reply = $this->pick('7')->assertJsonPath('actions.0.label', 'Not in my bank');
        $this->assertStringContainsString('UTR1', $reply['blocks'][0]['text']);
        $this->assertSame('resolved', Conversation::sole()->status);
    }

    public function test_a_line_with_an_unknown_value_is_left_out(): void
    {
        $this->record('7', 'failed');

        $text = $this->pick('7')['blocks'][0]['text'];
        $this->assertStringContainsString('did not go through', $text);
        $this->assertStringNotContainsString('refund', $text); // no refund reference, so no claim of a refund
        $this->assertStringNotContainsString(':refund_reference', $text);
    }

    public function test_an_unknown_status_is_never_guessed(): void
    {
        $this->record('7', 'on_hold');

        $reply = $this->pick('7')->assertJsonPath('actions.0.id', 'escalate');
        $this->assertStringContainsString("can't tell you more", $reply['blocks'][0]['text']);
    }

    public function test_not_yours_and_does_not_exist_look_the_same(): void
    {
        $this->record('9', 'processing', user: 7);

        $theirs = $this->pick('9')['blocks'];
        $this->assertSame($theirs, $this->pick('404')['blocks']);
        $this->assertSame($theirs, $this->pick('9', null)['blocks']);
        $this->assertStringContainsString("couldn't find", $theirs[0]['text']);
        $this->assertSame(0, Message::count());
    }

    public function test_messages_the_playbook_does_not_cover_go_on(): void
    {
        $this->record('7', 'processing');

        $this->ask('what is the payout limit')->assertJsonPath('meta.source', 'unknown');   // no pattern
        $this->ask('my pan is pending')->assertJsonPath('meta.source', 'unknown');          // another service
        $this->ask('payout not received', 7)->assertJsonPath('meta.source', 'unknown');     // no records
    }

    public function test_guests_get_no_records(): void
    {
        $this->record('7', 'processing');

        $this->ask('payout not received', null)->assertJsonPath('meta.source', 'unknown');
        $this->getJson('/smart-assistant/open-items')->assertExactJson(['protocol' => 1, 'title' => null, 'actions' => []]);
    }

    public function test_a_vague_message_shows_open_records_only(): void
    {
        $this->record('done', 'success');
        $this->ask('payout issue')->assertJsonPath('meta.source', 'vague');

        $this->record('7', 'processing');
        $this->ask('payout issue')->assertJsonPath('meta.source', 'playbook');
    }

    public function test_a_typed_reference_is_left_to_the_data_tools(): void
    {
        config(['smart-ai-assistant.understanding.entities' => ['reference_id' => '/\b(TXN\d+)\b/']]);
        $this->record('7', 'processing');

        $this->ask('payout TXN123 not received')->assertJsonPath('meta.source', 'unknown');
    }

    public function test_asking_again_gets_the_status_again_not_an_exit(): void
    {
        $this->record('7', 'processing', 2000);

        $first = $this->ask('payout not received');
        $this->ask('payout not received', payload: ['conversation_id' => $first['conversation_id']])
            ->assertJsonPath('meta.source', 'playbook')->assertJsonPath('actions.0.id', 'escalate');
    }

    public function test_replies_follow_the_language(): void
    {
        $this->record('7', 'processing');

        $this->assertStringContainsString('प्रोसेस हो रहा है', $this->ask('मेरा payout नहीं आया अभी तक')['blocks'][0]['text']);
        $this->assertStringContainsString('process ho raha hai', $this->ask('mera payout abhi tak nahi aaya')['blocks'][0]['text']);
    }

    public function test_open_items_lists_open_records_newest_first(): void
    {
        $this->record('a', 'processing', 100);
        $this->record('b', 'processing', 50);
        $this->record('c', 'success', 10);

        $json = $this->login()->getJson('/smart-assistant/open-items?locale=hi')->assertOk()->json();
        $this->assertSame('क्या यह इनमें से किसी के बारे में है?', $json['title']);
        $this->assertSame(['b', 'a', null], array_map(fn ($a) => $a['record'] ?? null, $json['actions']));
        $this->assertStringStartsWith('पेआउट', $json['actions'][0]['label']);
        $this->assertSame(0, Conversation::count());
    }

    public function test_a_failing_source_never_breaks_the_assistant(): void
    {
        FakeRecordSource::$fail = true;

        $this->ask('payout not received')->assertOk()->assertJsonPath('meta.source', 'unknown');
        $this->login()->getJson('/smart-assistant/open-items')->assertOk()->assertJsonPath('actions', []);
        $this->pick('7')->assertOk()->assertJsonPath('blocks.0.text', "I couldn't check that right now. Please try again in a few minutes.");
    }

    public function test_the_capability_switches_everything_off(): void
    {
        config(['smart-ai-assistant.capabilities.playbooks' => false]);
        $this->record('7', 'processing');

        $this->ask('payout not received')->assertJsonPath('meta.source', 'unknown');
        $this->login()->getJson('/smart-assistant/open-items')->assertJsonPath('actions', []);
        $this->assertStringContainsString("couldn't find", $this->pick('7')['blocks'][0]['text']);
    }

    public function test_sample_records_are_marked_and_never_served_in_production(): void
    {
        config(['smart-ai-assistant.playbooks.payout_pending.source' => null]);

        $this->assertStringContainsString('(Sample data, not a real record)', $this->pick('SAMPLE-1')['blocks'][0]['text']);
        $this->login()->getJson('/smart-assistant/open-items')->assertJsonCount(3, 'actions');

        $this->app['env'] = 'production';
        $this->login()->getJson('/smart-assistant/open-items')->assertJsonPath('actions', []);
        $source = app(PlaybookRegistry::class)->get('payout_pending')->source;
        $this->assertNull($source->find(new UserContext('42'), 'SAMPLE-1'));
    }

    public function test_every_sample_gets_a_complete_reply(): void
    {
        config(['smart-ai-assistant.playbooks.payout_pending.source' => null]);

        foreach (['SAMPLE-1', 'SAMPLE-2', 'SAMPLE-3', 'SAMPLE-4', 'SAMPLE-5'] as $id) {
            foreach (['en', 'hi', 'hi-Latn'] as $locale) {
                $text = $this->pick($id, payload: ['locale' => $locale])['blocks'][0]['text'];
                $this->assertDoesNotMatchRegularExpression('/(?<!\w):[a-z]|\{\{/', $text);
            }
        }
    }
}

class FakeRecordSource implements RecordSource
{
    /** @var array<int, list<Record>> */
    public static array $records = [];
    public static bool $fail = false;

    public function recent(UserContext $user, int $limit): array
    {
        if (self::$fail) {
            throw new RuntimeException('down');
        }

        $records = self::$records[(int) $user->id] ?? [];
        usort($records, fn ($a, $b) => $b->createdAt <=> $a->createdAt);

        return array_slice($records, 0, $limit);
    }

    public function find(UserContext $user, string $id): ?Record
    {
        return array_values(array_filter($this->recent($user, 100), fn ($record) => $record->id === $id))[0] ?? null;
    }
}

class FakeFactsChannel implements EscalationChannel
{
    public static ?EscalationRequest $request = null;

    public function escalate(EscalationRequest $request): EscalationResult
    {
        self::$request = $request;

        return EscalationResult::created('Ticket raised.', 'T1');
    }
}

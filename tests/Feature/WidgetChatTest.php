<?php

namespace Tests\Feature;

use App\Events\InboxUpdated;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\CreatesTenants;
use Tests\Support\FakeAiClient;
use Tests\TestCase;

class WidgetChatTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useFakeAi();
    }

    private function chat(string $key, string $message, ?string $conversation = null)
    {
        return $this->postJson('/api/widget/chat', array_filter([
            'message' => $message,
            'conversation' => $conversation,
        ]), ['X-Widget-Key' => $key]);
    }

    public function test_an_invalid_widget_key_is_rejected(): void
    {
        $this->chat('wk_nope', 'hello')->assertUnauthorized();
    }

    public function test_a_question_covered_by_the_documents_is_answered_with_sources(): void
    {
        $tenant = $this->makeTenant();
        $this->makeReadyDocument($tenant, 'Refund policy', 'Refund policy: items can be returned within 30 days.');

        $response = $this->chat($tenant->widget_key, 'How do I get a refund?')->assertOk();

        $response->assertJsonPath('status', 'ai')
            ->assertJsonPath('messages.1.role', 'assistant')
            ->assertJsonPath('messages.1.content', FakeAiClient::$answer)
            ->assertJsonPath('messages.1.sources.0.title', 'Refund policy');

        $this->assertSame(0, Ticket::withoutGlobalScopes()->count());
        $this->assertSame(1, FakeAiClient::$generateCalls);
    }

    public function test_a_question_not_covered_by_the_documents_escalates_without_calling_the_llm(): void
    {
        Event::fake([InboxUpdated::class]);

        $tenant = $this->makeTenant();
        $this->makeReadyDocument($tenant, 'Refund policy', 'Refund policy: items can be returned within 30 days.');

        $response = $this->chat($tenant->widget_key, 'Do you sell gift cards for Mars?')->assertOk();

        $response->assertJsonPath('status', 'escalated')
            ->assertJsonPath('messages.1.content', config('support_ai.fallback_message'));

        $ticket = Ticket::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('open', $ticket->status);
        $this->assertSame('low_confidence', $ticket->reason);
        $this->assertSame($tenant->id, $ticket->tenant_id);
        $this->assertSame(0, FakeAiClient::$generateCalls, 'a low-confidence question must never reach the LLM');

        Event::assertDispatched(InboxUpdated::class, fn ($e) => $e->type === 'ticket_created' && $e->tenantId === $tenant->id);
    }

    public function test_the_model_can_decline_and_that_escalates(): void
    {
        $tenant = $this->makeTenant();
        $this->makeReadyDocument($tenant, 'Refund policy', 'Refund policy: 30 days.');
        FakeAiClient::$answer = 'ESCALATE';

        $this->chat($tenant->widget_key, 'refund for a damaged parcel?')
            ->assertJsonPath('status', 'escalated');

        $this->assertSame('model_declined', Ticket::withoutGlobalScopes()->firstOrFail()->reason);
    }

    public function test_a_provider_outage_escalates_instead_of_failing(): void
    {
        $tenant = $this->makeTenant();
        $this->makeReadyDocument($tenant, 'Refund policy', 'Refund policy: 30 days.');
        FakeAiClient::$throw = true;

        $this->chat($tenant->widget_key, 'How do I get a refund?')
            ->assertOk()
            ->assertJsonPath('status', 'escalated');

        $this->assertSame('ai_error', Ticket::withoutGlobalScopes()->firstOrFail()->reason);
    }

    public function test_the_monthly_token_budget_is_enforced(): void
    {
        $tenant = $this->makeTenant();
        $tenant->update(['monthly_token_limit' => 100]);
        $this->makeReadyDocument($tenant, 'Refund policy', 'Refund policy: 30 days.');

        FakeAiClient::$tokens = 100;
        $first = $this->chat($tenant->widget_key, 'refund?')->assertJsonPath('status', 'ai');

        // budget used up: the next question goes straight to a human
        $this->chat($tenant->widget_key, 'refund again?', $first->json('conversation'))
            ->assertJsonPath('status', 'escalated');

        $this->assertSame('token_limit', Ticket::withoutGlobalScopes()->firstOrFail()->reason);
    }

    public function test_after_escalation_the_bot_stays_quiet_and_agent_replies_reach_the_widget(): void
    {
        $tenant = $this->makeTenant();
        $agent = $this->makeOwner($tenant, 'agent');

        $first = $this->chat($tenant->widget_key, 'Do you sell gift cards for Mars?');
        $token = $first->json('conversation');
        $calls = FakeAiClient::$generateCalls;

        // follow-up on an escalated conversation: stored, but the bot does not answer
        $second = $this->chat($tenant->widget_key, 'Hello? Anyone there?', $token)->assertOk();
        $this->assertCount(1, $second->json('messages'));
        $this->assertSame($calls, FakeAiClient::$generateCalls);

        // agent answers from the inbox
        $ticket = Ticket::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($agent, 'sanctum')
            ->postJson("/api/tickets/{$ticket->id}/reply", ['content' => 'Sorry, no Mars gift cards yet!'])
            ->assertCreated();

        $ticket->refresh();
        $this->assertSame('pending', $ticket->status);
        $this->assertNotNull($ticket->first_response_at);

        // the widget polls and receives it
        $this->getJson("/api/widget/messages?conversation={$token}&after=0", ['X-Widget-Key' => $tenant->widget_key])
            ->assertOk()
            ->assertJsonFragment(['role' => 'agent', 'content' => 'Sorry, no Mars gift cards yet!']);

        // a customer message reopens a pending ticket
        $this->chat($tenant->widget_key, 'Thanks!', $token);
        $this->assertSame('open', $ticket->refresh()->status);
    }

    public function test_the_widget_never_exposes_internal_fields(): void
    {
        $tenant = $this->makeTenant();

        $body = $this->chat($tenant->widget_key, 'Do you sell gift cards for Mars?')->json();

        foreach ($body['messages'] as $message) {
            $this->assertArrayNotHasKey('tokens', $message);
            $this->assertArrayNotHasKey('tenant_id', $message);
            $this->assertArrayNotHasKey('confidence', $message);
        }
    }

    public function test_message_validation(): void
    {
        $tenant = $this->makeTenant();

        $this->chat($tenant->widget_key, '')->assertStatus(422);
        $this->chat($tenant->widget_key, str_repeat('a', 1001))->assertStatus(422);
        $this->assertSame(0, Message::withoutGlobalScopes()->count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Document;
use App\Models\Ticket;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Support\CreatesTenants;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_queries_only_return_the_current_tenants_rows(): void
    {
        $a = $this->makeTenant('Company A');
        $b = $this->makeTenant('Company B');

        $this->asTenant($a, fn () => Document::create(['title' => 'A doc', 'path' => 'a', 'status' => 'ready']));
        $this->asTenant($b, fn () => Document::create(['title' => 'B doc', 'path' => 'b', 'status' => 'ready']));

        $this->assertSame(['A doc'], $this->asTenant($a, fn () => Document::pluck('title')->all()));
        $this->assertSame(['B doc'], $this->asTenant($b, fn () => Document::pluck('title')->all()));
    }

    public function test_creating_tenant_data_without_a_tenant_is_refused(): void
    {
        app(TenantContext::class)->clear();

        $this->expectException(LogicException::class);

        Document::create(['title' => 'orphan', 'path' => 'x', 'status' => 'ready']);
    }

    public function test_a_user_cannot_open_another_companys_ticket(): void
    {
        $a = $this->makeTenant('Company A');
        $b = $this->makeTenant('Company B');

        $ticketOfB = $this->asTenant($b, function () {
            $conversation = Conversation::create([]);

            return Ticket::create(['conversation_id' => $conversation->id, 'subject' => 'Secret']);
        });

        $agentOfA = $this->makeOwner($a, 'agent');

        $this->actingAs($agentOfA, 'sanctum')
            ->getJson("/api/tickets/{$ticketOfB->id}")
            ->assertNotFound();                              // not 403: other tenants' ids look non-existent

        $this->actingAs($agentOfA, 'sanctum')
            ->getJson('/api/tickets')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_a_user_cannot_delete_another_companys_document(): void
    {
        $a = $this->makeTenant('Company A');
        $b = $this->makeTenant('Company B');

        $docOfB = $this->asTenant($b, fn () => Document::create(['title' => 'B', 'path' => 'b', 'status' => 'ready']));

        $this->actingAs($this->makeOwner($a), 'sanctum')
            ->deleteJson("/api/documents/{$docOfB->id}")
            ->assertNotFound();

        $this->assertSame(1, Document::withoutGlobalScopes()->count());
    }

    public function test_widget_key_of_one_company_cannot_open_another_companys_conversation(): void
    {
        $a = $this->makeTenant('Company A');
        $b = $this->makeTenant('Company B');

        $conversationOfB = $this->asTenant($b, fn () => Conversation::create([]));

        $this->getJson('/api/widget/messages?conversation='.$conversationOfB->public_token, ['X-Widget-Key' => $a->widget_key])
            ->assertNotFound();
    }
}

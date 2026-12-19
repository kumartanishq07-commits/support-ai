<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocument;
use App\Models\Chunk;
use App\Models\Document;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesTenants;
use Tests\TestCase;

class AuthAndDocumentsTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useFakeAi();
    }

    public function test_registering_creates_a_company_an_owner_and_a_widget_key(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'company' => 'Globex',
            'name' => 'Jane',
            'email' => 'jane@globex.test',
            'password' => 'secret-pass',
        ])->assertCreated();

        $tenant = Tenant::firstOrFail();

        $this->assertStringStartsWith('wk_', $tenant->widget_key);
        $this->assertDatabaseHas('users', ['email' => 'jane@globex.test', 'tenant_id' => $tenant->id, 'role' => 'owner']);
        $response->assertJsonPath('tenant.widget_key', $tenant->widget_key);
        $this->assertNotEmpty($response->json('token'));
    }

    public function test_login_rejects_a_wrong_password(): void
    {
        $user = $this->makeOwner($this->makeTenant());

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(422);
    }

    public function test_staff_endpoints_require_a_token(): void
    {
        $this->getJson('/api/tickets')->assertUnauthorized();
        $this->getJson('/api/documents')->assertUnauthorized();
    }

    public function test_uploading_a_document_queues_processing(): void
    {
        Queue::fake();
        Storage::fake('local');

        $owner = $this->makeOwner($this->makeTenant());

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/documents', ['file' => UploadedFile::fake()->createWithContent('help.txt', 'Refund policy text')])
            ->assertStatus(202)
            ->assertJsonPath('status', 'pending');

        Queue::assertPushed(ProcessDocument::class);
    }

    public function test_only_owners_can_upload_documents(): void
    {
        Queue::fake();
        Storage::fake('local');

        $agent = $this->makeOwner($this->makeTenant(), 'agent');

        $this->actingAs($agent, 'sanctum')
            ->postJson('/api/documents', ['file' => UploadedFile::fake()->createWithContent('help.txt', 'x')])
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_unsupported_file_types_are_rejected(): void
    {
        Storage::fake('local');

        $owner = $this->makeOwner($this->makeTenant());

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/documents', ['file' => UploadedFile::fake()->createWithContent('virus.exe', 'x')])
            ->assertStatus(422);
    }

    public function test_the_job_chunks_embeds_and_marks_the_document_ready(): void
    {
        $tenant = $this->makeTenant();

        $document = $this->makeReadyDocument($tenant, 'Policies', "Refund policy: 30 days.\n\nShipping takes 5 days.");

        $this->assertSame('ready', $document->status);
        $this->assertGreaterThan(0, $document->chunk_count);
        $this->assertSame($document->chunk_count, Chunk::withoutGlobalScopes()->where('document_id', $document->id)->count());
    }

    public function test_processing_twice_replaces_chunks_instead_of_duplicating_them(): void
    {
        $tenant = $this->makeTenant();
        $document = $this->makeReadyDocument($tenant, 'Policies', 'Refund policy: 30 days.');
        $first = $document->chunk_count;

        ProcessDocument::dispatchSync($document->id, $tenant->id);

        $this->assertSame($first, Chunk::withoutGlobalScopes()->where('document_id', $document->id)->count());
    }

    public function test_a_document_without_text_is_marked_failed(): void
    {
        $tenant = $this->makeTenant();

        try {
            $this->makeReadyDocument($tenant, 'Empty', "   \n  ");
            $this->fail('The job should have thrown.');
        } catch (\RuntimeException) {
            // expected: dispatchSync rethrows; the failed() hook still records the status
        }

        $this->assertSame('failed', Document::withoutGlobalScopes()->firstOrFail()->status);
    }
}

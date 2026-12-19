<?php

namespace Tests\Support;

use App\Contracts\AiClient;
use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Storage;

/**
 * Helpers shared by the feature tests.
 */
trait CreatesTenants
{
    protected function useFakeAi(): void
    {
        FakeAiClient::reset();
        $this->app->bind(AiClient::class, FakeAiClient::class);
    }

    protected function makeTenant(string $name = 'Acme'): Tenant
    {
        return Tenant::create(['name' => $name]);
    }

    protected function makeOwner(Tenant $tenant, string $role = 'owner'): User
    {
        return User::factory()->create(['tenant_id' => $tenant->id, 'role' => $role]);
    }

    /** Run code "as" a tenant, then restore the previous context. */
    protected function asTenant(Tenant $tenant, callable $callback): mixed
    {
        return app(TenantContext::class)->run($tenant->id, $callback);
    }

    /** Creates a document for a tenant and processes it synchronously with the fake AI. */
    protected function makeReadyDocument(Tenant $tenant, string $title, string $content): Document
    {
        Storage::fake('local');

        return $this->asTenant($tenant, function () use ($tenant, $title, $content) {
            $path = "documents/{$tenant->id}/".str($title)->slug().'.txt';
            Storage::disk('local')->put($path, $content);

            $document = Document::create(['title' => $title, 'path' => $path, 'mime' => 'text/plain', 'status' => 'pending']);

            ProcessDocument::dispatchSync($document->id, $tenant->id);

            return $document->refresh();
        });
    }
}

<?php

namespace Database\Seeders;

use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Creates a demo company ("Acme Store") with an owner login and a sample help document.
 *   php artisan db:seed --class=DemoSeeder
 * Make sure `php artisan queue:work` is running so the document gets processed.
 */
class DemoSeeder extends Seeder
{
    public function run(TenantContext $context): void
    {
        $tenant = Tenant::firstOrCreate(['slug' => 'acme-demo'], ['name' => 'Acme Store']);

        User::firstOrCreate(
            ['email' => 'owner@acme.test'],
            ['name' => 'Alex Owner', 'password' => 'password', 'tenant_id' => $tenant->id, 'role' => 'owner'],
        );

        $context->run($tenant->id, function () use ($tenant) {
            if (Document::where('title', 'Acme help centre')->exists()) {
                return;
            }

            $path = "documents/{$tenant->id}/acme-help.md";
            Storage::disk('local')->put($path, File::get(base_path('docs/sample-docs/acme-help.md')));

            $document = Document::create([
                'title' => 'Acme help centre',
                'path' => $path,
                'mime' => 'text/markdown',
                'status' => 'pending',
            ]);

            ProcessDocument::dispatch($document->id, $tenant->id);
        });

        $this->command?->info('Demo ready.');
        $this->command?->info('Login:       owner@acme.test / password');
        $this->command?->info('Widget key:  '.$tenant->widget_key);
        $this->command?->info('Try it:      /demo.html?key='.$tenant->widget_key);
    }
}

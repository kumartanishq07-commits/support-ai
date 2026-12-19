<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public widget requests carry the company's widget key (not a login).
 * We look the company up from the key and scope everything after this to it.
 */
class ResolveWidgetTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('X-Widget-Key') ?: $request->query('key') ?: $request->input('key');

        $tenant = $key ? Tenant::where('widget_key', $key)->first() : null;

        abort_unless($tenant, 401, 'Invalid widget key.');

        app(TenantContext::class)->set($tenant->id);
        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        app(TenantContext::class)->clear();
    }
}

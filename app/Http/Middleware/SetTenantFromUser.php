<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For logged-in staff: the tenant comes from the user, never from request input,
 * so nobody can ask for another company's data by changing an id or header.
 */
class SetTenantFromUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && $user->tenant_id, 403, 'Account has no company.');

        app(TenantContext::class)->set($user->tenant_id);
        $request->attributes->set('tenant', $user->tenant);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        app(TenantContext::class)->clear();
    }
}

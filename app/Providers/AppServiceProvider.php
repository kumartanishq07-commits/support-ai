<?php

namespace App\Providers;

use App\Contracts\AiClient;
use App\Http\Middleware\ResolveWidgetTenant;
use App\Http\Middleware\SetTenantFromUser;
use App\Services\GeminiClient;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // one TenantContext per app instance: "which company are we serving right now"
        $this->app->singleton(TenantContext::class);

        // the app only ever asks for AiClient; swap the provider (or fake it in tests) here
        $this->app->bind(AiClient::class, GeminiClient::class);
    }

    public function boot(): void
    {
        Route::aliasMiddleware('widget.tenant', ResolveWidgetTenant::class);
        Route::aliasMiddleware('tenant.user', SetTenantFromUser::class);

        // per company + visitor IP, so one noisy site cannot burn everyone's LLM budget
        RateLimiter::for('widget-chat', function (Request $request) {
            $key = $request->header('X-Widget-Key') ?: $request->input('key', 'none');

            return Limit::perMinute((int) config('support_ai.chat_rate_limit_per_minute'))
                ->by($key.'|'.$request->ip());
        });

        // agents may only listen to their own company's inbox
        Broadcast::channel('tenant.{tenantId}.inbox', function ($user, int $tenantId) {
            return (int) $user->tenant_id === $tenantId;
        });
    }
}

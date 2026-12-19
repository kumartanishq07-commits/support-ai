<?php

namespace App\Models\Scopes;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Adds "WHERE tenant_id = <current tenant>" to every query on a tenant-owned model.
 * This is the single place where data isolation between companies is enforced.
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = app(TenantContext::class)->id();

        // No tenant in context = system code (login, seeders, tests).
        // HTTP routes that touch tenant data always run behind a middleware that sets it.
        if ($tenantId !== null) {
            $builder->where($model->getTable().'.tenant_id', $tenantId);
        }
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Tenant extends Model
{
    protected $fillable = ['name', 'slug', 'widget_key', 'monthly_token_limit'];

    protected static function booted(): void
    {
        static::creating(function (Tenant $tenant) {
            $tenant->widget_key ??= 'wk_'.Str::random(32);
            $tenant->slug ??= Str::slug($tenant->name).'-'.Str::lower(Str::random(5));
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function tokenLimit(): int
    {
        return (int) ($this->monthly_token_limit ?? config('support_ai.default_monthly_token_limit'));
    }

    public function tokensUsedThisMonth(): int
    {
        return (int) Message::withoutGlobalScopes()
            ->where('tenant_id', $this->id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('tokens');
    }
}

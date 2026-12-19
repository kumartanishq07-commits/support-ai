<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Conversation extends Model
{
    use BelongsToTenant;

    // status: ai (bot is answering) | escalated (a human owns it)
    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (Conversation $conversation) {
            $conversation->public_token ??= (string) Str::uuid();
            $conversation->status ??= 'ai';
        });
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public function ticket(): HasOne
    {
        return $this->hasOne(Ticket::class);
    }
}

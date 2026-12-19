<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use BelongsToTenant;

    // role: customer | assistant | agent
    protected $guarded = [];

    protected function casts(): array
    {
        return ['sources' => 'array'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** What the public chat widget is allowed to see (no token counts, no tenant ids). */
    public function toWidget(): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role,
            'content' => $this->content,
            'sources' => $this->role === 'assistant' ? ($this->sources ?? []) : [],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Chunk extends Model
{
    use BelongsToTenant;

    protected $guarded = [];

    protected $hidden = ['embedding'];

    // Postgres returns a vector as the text "[0.1,0.2,...]" which is valid JSON,
    // so the same cast works for the pgvector column and the sqlite JSON fallback.
    protected function casts(): array
    {
        return ['embedding' => 'array'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use BelongsToTenant;

    // status: pending -> processing -> ready | failed
    protected $guarded = [];

    protected $hidden = ['path'];

    public function chunks(): HasMany
    {
        return $this->hasMany(Chunk::class);
    }
}

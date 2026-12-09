<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tag extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $hidden = [
        'pivot',
        'created_at',
        'updated_at',
    ];

    public function videos(): BelongsToMany
    {
        return $this->belongsToMany(Video::class);
    }
}

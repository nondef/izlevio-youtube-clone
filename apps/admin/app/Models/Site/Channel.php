<?php

namespace App\Models\Site;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Channel extends SiteModel
{
    protected $table = 'channels';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    /** Sitedeki kanal sayfası */
    public function siteUrl(): string
    {
        return config('site.url').'/@'.$this->identifier;
    }
}

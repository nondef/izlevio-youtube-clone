<?php

namespace App\Models\Concerns;

use App\Models\Vote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Tüm oyları istemciye göndermek yerine yalnızca sayıları ve
 * oturumdaki kullanıcının kendi oyunu yükler.
 */
trait HasVotes
{
    public function votes(): MorphMany
    {
        return $this->morphMany(Vote::class, 'voteable');
    }

    public function userVote(): MorphOne
    {
        return $this->morphOne(Vote::class, 'voteable')->where('user_id', auth()->id());
    }

    public function scopeWithVoteSummary(Builder $query): void
    {
        $query->withCount(self::voteCounts())->with('userVote:id,voteable_id,voteable_type,user_id,type');
    }

    public function loadVoteSummary(): static
    {
        return $this->loadCount(self::voteCounts())->load('userVote:id,voteable_id,voteable_type,user_id,type');
    }

    private static function voteCounts(): array
    {
        return [
            'votes as up_votes_count' => fn (Builder $query) => $query->where('type', 'up'),
            'votes as down_votes_count' => fn (Builder $query) => $query->where('type', 'down'),
        ];
    }
}

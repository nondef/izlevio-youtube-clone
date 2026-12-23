<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Models\Vote;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Tüm oyları istemciye göndermek yerine yalnızca sayıları ve
 * verilen kullanıcının (genelde oturumdaki) kendi oyunu yükler.
 */
trait HasVotes
{
    public function votes(): MorphMany
    {
        return $this->morphMany(Vote::class, 'voteable');
    }

    /**
     * Bir kullanıcının oyu. Kullanıcıya göre süzülmediği için doğrudan okunmaz; yalnızca
     * withVoteSummary / loadVoteSummary ile kullanıcı verilerek yüklenir.
     */
    public function userVote(): MorphOne
    {
        return $this->morphOne(Vote::class, 'voteable');
    }

    /** @param  ?User  $user  oyu gösterilecek kullanıcı; misafirde null (oy yok) */
    public function scopeWithVoteSummary(Builder $query, ?User $user): void
    {
        $query->withCount(self::voteCounts())->with(['userVote' => self::voteOf($user)]);
    }

    public function loadVoteSummary(?User $user): static
    {
        return $this->loadCount(self::voteCounts())->load(['userVote' => self::voteOf($user)]);
    }

    private static function voteOf(?User $user): Closure
    {
        return fn ($query) => $query
            ->select(['id', 'voteable_id', 'voteable_type', 'user_id', 'type'])
            ->where('user_id', $user?->id);
    }

    private static function voteCounts(): array
    {
        return [
            'votes as up_votes_count' => fn (Builder $query) => $query->where('type', 'up'),
            'votes as down_votes_count' => fn (Builder $query) => $query->where('type', 'down'),
        ];
    }
}

<?php

namespace App\Models;

use App\Events\CommentsChanged;
use App\Models\Concerns\HasVotes;
use App\Support\WordFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;

class Comment extends Model
{
    use HasFactory, HasUlids, HasVotes;

    /**
     * Gizlenen yorumlar (hidden_at; yönetim panelinden, yazarı yasaklanırken) her sorgudan düşer:
     * akış, yanıtlar, sayılar, stüdyo. Temizlik yapan sorgular (video/hesap silme) withHidden() kullanır.
     */
    public const string VISIBLE = 'visible';

    protected $guarded = [];

    protected $appends = [
      'comment_created_at'
    ];

    protected function casts(): array
    {
        return [
            'pinned_at' => 'datetime',
            'hearted_at' => 'datetime',
            'hidden_at' => 'datetime',
        ];
    }

    protected static function booted()
    {
        static::addGlobalScope(self::VISIBLE, fn (Builder $query) => $query->whereNull($query->qualifyColumn('hidden_at')));

        static::deleting(function ($comment){
            $ids = $comment->replies()->withHidden()->pluck('id')->push($comment->id);

            // Yanıtlar sorguyla silindiği için onların şikayetleri de burada kapanır; gizli yanıtlar da silinir
            Report::closeFor(Comment::class, $ids);

            // Oylar polimorfik (yabancı anahtar yok): yorumla birlikte gitmezse sahipsiz kalır.
            // Beğeni bildirimleri de artık açılamayan bir yoruma götürmesin.
            Vote::where('voteable_type', Comment::class)->whereIn('voteable_id', $ids)->delete();
            DatabaseNotification::where('type', 'like')->whereIn('data->subject_id', $ids)->delete();

            $comment->replies()->withHidden()->delete();
        });

        // Yasaklı kelimeler ("Yıldızla") yıldızlanır
        static::saving(function (Comment $comment) {
            if ($comment->isDirty('content')) {
                $comment->content = WordFilter::mask($comment->content);
            }
        });

        // ---- Canlı güncellemeler (Reverb) ----
        static::created(fn (Comment $comment) => CommentsChanged::broadcastQuietly(CommentsChanged::for($comment, 'created')));
        static::deleted(fn (Comment $comment) => CommentsChanged::broadcastQuietly(CommentsChanged::for($comment, 'deleted')));
    }

    public function video()
    {
        return $this->belongsTo(Video::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Yanıtın yanıtladığı ana yorum */
    public function parent()
    {
        return $this->belongsTo(Comment::class, 'comment_id');
    }

    public function replies()
    {
        return $this->hasMany(Comment::class, 'comment_id', 'id')
            ->whereNotNull('comment_id')
            ->orderBy('created_at', 'DESC');
    }

    /** Gizlenen yorumlar da: temizlik ve tarama sorguları için */
    public function scopeWithHidden(Builder $query): void
    {
        $query->withoutGlobalScope(self::VISIBLE);
    }

    public function commentCreatedAt(): Attribute
    {
        return Attribute::get(fn() => $this->created_at->diffForHumans());
    }
}

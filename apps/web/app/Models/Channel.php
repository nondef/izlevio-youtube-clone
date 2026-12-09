<?php

namespace App\Models;

use App\Traits\HasChannelPhoto;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Laravel\Scout\Attributes\SearchUsingPrefix;
use Laravel\Scout\Searchable;

class Channel extends Model
{
    use HasFactory, HasUlids, HasChannelPhoto, Searchable;

    protected $guarded = [];

    protected $appends = [
        'channel_photo_url',
        'channel_cover_photo_url'
    ];

    public function toSearchableArray(): array
    {
        return [
            'name' => $this->name,
            'identifier' => $this->identifier
        ];
    }

    public function searchableAs(): string
    {
        return 'channels_index';
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function videos()
    {
        return $this->hasMany(Video::class, 'channel_id');
    }

    /** Kanalın videolarının dönüştürme denemeleri (adil sıra: SubmitVideoForTranscoding) */
    public function transcodes()
    {
        return $this->hasManyThrough(VideoTranscode::class, Video::class);
    }

    /** Süren (henüz videoya dönüşmemiş) yüklemeler */
    public function uploads()
    {
        return $this->hasMany(VideoUpload::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class, 'channel_id');
    }

    public function userSubscription()
    {
        return $this->hasOne(Subscription::class, 'channel_id')->where('user_id', auth()->id());
    }

    public function subscribers()
    {
        return $this->belongsToMany(User::class, 'subscriptions', 'channel_id', 'user_id');
    }

    public function channel()
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

}

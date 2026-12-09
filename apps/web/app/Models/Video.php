<?php

namespace App\Models;

use App\Enums\VideoCategory;
use App\Events\PublicVideosChanged;
use App\Events\StudioVideoChanged;
use App\Jobs\NotifySubscribersOfNewVideo;
use App\Models\Concerns\HasVotes;
use App\Observers\VideoObserver;
use App\Support\Disks;
use App\Support\WordFilter;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

#[ObservedBy(VideoObserver::class)]
class Video extends Model
{
    use HasFactory, HasUlids, HasVotes, Searchable;

    /** Bir videoya eklenebilecek en fazla etiket */
    public const int MAX_TAGS = 15;

    protected $guarded = [];

    protected $appends = [
        'video_thumbnail',
        'video_url',
        'video_created_at',
        'category_label'
    ];

    // Yorum sayısı varsayılan olarak yüklenmez (her listede videolar başına bir COUNT alt sorgusu
    // demekti); gösteren sayfalar withCount('comments') / loadCount('comments') ile ister.

    /** Stüdyo sayfalarının işleme durumu için kullandığı alanlar (son dönüştürme denemesinden) */
    public const array TRANSCODE_ATTRIBUTES = ['transcode_status', 'transcode_error', 'processing_percentage'];

    protected $hidden = [
        'raw_file_path',
        'latestTranscode',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'subscribers_notified_at' => 'datetime',
            'blocked_at' => 'datetime',
            'playable_at' => 'datetime',
            'category' => VideoCategory::class
        ];
    }

    /**
     * Bu videoya ait dosyaların klasörü. Aynı yol iki diskte kullanılır: küçük resimler medya
     * diskinde (herkese açık), HLS çıktısı (hls/) video diskinde (Disks::videos).
     */
    public function mediaDirectory(): string
    {
        return "channels/channel-{$this->channel_id}/videos/{$this->id}";
    }

    /**
     * Dönüştürme servisinin HLS çıktısını yazdığı klasör. Her dönüştürme (iş) kendi klasörüne yazar;
     * böylece yeniden işlenen videonun yeni kaliteleri eskilerinin üzerine karışmaz.
     */
    public function hlsDirectory(string $jobId): string
    {
        return $this->mediaDirectory()."/hls/{$jobId}";
    }

    /** İzleyicilere görünüyor mu? (bkz. scopePublished) */
    public function isPublic(): bool
    {
        return $this->is_published && $this->playable_at && ! $this->blocked_at;
    }

    /**
     * İzleyicilere gösterilebilecek videolar: izlenebilir (en az bir kalitesi hazır), herkese açık ve
     * yönetimce kaldırılmamış. Diğer kaliteler o sırada hâlâ işleniyor olabilir.
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('playable_at')->where('is_published', true)->whereNull('blocked_at');
    }

    public function updateVideoThumbnail(UploadedFile $uploadedFile)
    {
        tap($this->thumbnail, function ($previous) use ($uploadedFile) {
            $this->forceFill([
                'thumbnail' => Disks::media()->putFile($this->mediaDirectory().'/thumbnails', $uploadedFile),
            ])->save();

            if ($previous && ! Str::startsWith($previous, ['http://', 'https://'])) {
                Disks::deleteQuietly(Disks::media(), $previous);
            }
        });
    }

    public function toSearchableArray(): array
    {
        return [
            'title' => $this->title
        ];
    }

    public function searchableAs(): string
    {
        return 'videos_index';
    }

    public function videoCreatedAt(): Attribute
    {
        return Attribute::get(function () {
            return $this->created_at?->diffForHumans();
        });
    }

    public function videoThumbnail(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->thumbnail || Str::startsWith($this->thumbnail, ['http://', 'https://'])) {
                return $this->thumbnail;
            }

            return Disks::media()->url($this->thumbnail);
        });
    }

    /**
     * Oynatma listesinin adresi. Dosyalar depolamadan doğrudan değil Laravel üzerinden verilir
     * (VideoMediaController): video gizlenince ya da kaldırılınca eski adres de çalışmaz.
     */
    public function videoUrl(): Attribute
    {
        return Attribute::get(function () {
            $prefix = $this->mediaDirectory().'/';

            if (! $this->processed_file_path || ! str_starts_with($this->processed_file_path, $prefix)) {
                return null;
            }

            return route('video.media', [
                'video' => $this->id,
                'path' => substr($this->processed_file_path, strlen($prefix)),
            ]);
        });
    }

    public function watchHistory()
    {
        return $this->hasMany(WatchHistory::class, 'video_id');
    }

    public function channel()
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    /** Dönüştürme denemeleri; yeniden deneme yeni satır açar */
    public function transcodes(): HasMany
    {
        return $this->hasMany(VideoTranscode::class);
    }

    /** Geçerli deneme (ULID zamana göre sıralı olduğundan en büyük id en yenisidir) */
    public function latestTranscode(): HasOne
    {
        return $this->hasOne(VideoTranscode::class)->latestOfMany();
    }

    /** Denemesi olmayan video (ör. örnek veri) hazır kabul edilir; arayüz boş durumu böyle yorumlar */
    public function transcodeStatus(): Attribute
    {
        return Attribute::get(fn () => $this->latestTranscode?->status);
    }

    public function transcodeError(): Attribute
    {
        return Attribute::get(fn () => $this->latestTranscode?->error);
    }

    public function processingPercentage(): Attribute
    {
        return Attribute::get(fn () => $this->latestTranscode?->progress);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class, 'video_id')
            ->whereNull('comment_id')
            ->orderBy('created_at', 'DESC');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('name');
    }

    /**
     * Etiketleri verilen adlarla değiştirir. Olmayan etiketler oluşturulur;
     * aynı slug'a düşen adlar ("Müzik", "#müzik") tek etiket sayılır.
     *
     * @param  array<int, string>  $names
     */
    public function syncTags(array $names): void
    {
        $tagIds = collect($names)
            // limit()'in varsayılan "..." eki 30 karakterlik sütunu taşırır
            ->map(fn ($name) => Str::of((string) $name)->trim()->ltrim('#')->squish()->limit(30, '')->toString())
            ->reject(fn ($name) => Str::slug($name) === '')
            ->unique(fn ($name) => Str::slug($name))
            ->take(self::MAX_TAGS)
            ->map(fn ($name) => Tag::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name])->id);

        $this->tags()->sync($tagIds);
    }

    public function categoryLabel(): Attribute
    {
        return Attribute::get(fn () => $this->category?->label());
    }
}

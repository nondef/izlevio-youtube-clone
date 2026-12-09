<?php

namespace App\Models;

use App\Enums\TranscodeStatus;
use App\Observers\VideoTranscodeObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bir videonun dönüştürme servisine bir gönderimi. id, servisteki iş kimliğidir ve
 * HLS çıktısının klasör adıdır (Video::hlsDirectory).
 */
#[ObservedBy(VideoTranscodeObserver::class)]
class VideoTranscode extends Model
{
    use HasFactory, HasUlids;

    protected $guarded = [];

    protected $attributes = [
        'status' => 'pending',
        'progress' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => TranscodeStatus::class,
            'progress' => 'integer',
        ];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\Comment;
use App\Models\Report;
use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    /** Şikayet edilebilen içerikler: istekteki tür => model */
    private const TYPES = [
        'video' => Video::class,
        'comment' => Comment::class,
    ];

    public function store(Request $request): Response
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'id' => ['required', 'string'],
            'reason' => ['required', Rule::enum(ReportReason::class)],
            'details' => ['nullable', 'string', 'max:500'],
        ], attributes: [
            'reason' => 'şikayet nedeni',
            'details' => 'açıklama',
        ]);

        $reportable = self::TYPES[$validated['type']]::findOrFail($validated['id']);
        $video = $reportable instanceof Video ? $reportable : $reportable->video;

        // Görülemeyen içerik (gizli video ya da onun yorumları) şikayet edilemez
        abort_unless($video?->isPublic(), 404);

        $authorId = $reportable instanceof Video ? $video->channel->user_id : $reportable->user_id;

        if ($authorId === $request->user()->id) {
            throw ValidationException::withMessages(['reason' => 'Kendi içeriğinizi şikayet edemezsiniz.']);
        }

        // Aynı içeriğe ikinci şikayet öncekini günceller; kapatılmışsa yeniden açılır
        Report::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'reportable_type' => $reportable->getMorphClass(),
                'reportable_id' => $reportable->getKey(),
            ],
            [
                'reason' => $validated['reason'],
                'details' => $validated['details'] ?? null,
                'status' => ReportStatus::Pending,
                'resolved_by' => null,
                'resolved_at' => null,
            ],
        );

        return response()->noContent();
    }
}

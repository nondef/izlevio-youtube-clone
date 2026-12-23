<?php

namespace App\Http\Controllers\Interaction;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Interaction\ReportRequest;
use App\Models\Report;
use App\Models\Video;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    public function store(ReportRequest $request): Response
    {
        $validated = $request->validated();

        $reportable = ReportRequest::TYPES[$validated['type']]::findOrFail($validated['id']);
        $video = $reportable instanceof Video ? $reportable : $reportable->video;

        // Görülemeyen içerik (gizli video ya da onun yorumları) şikayet edilemez
        abort_unless($video?->isPublic(), 404);

        $authorId = $reportable instanceof Video ? $video->channel->user_id : $reportable->user_id;

        if ($authorId === $request->user()->id) {
            throw ValidationException::withMessages(['reason' => __('Kendi içeriğinizi şikayet edemezsiniz.')]);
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

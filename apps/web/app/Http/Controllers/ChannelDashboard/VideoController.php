<?php

namespace App\Http\Controllers\ChannelDashboard;

use App\Enums\VideoCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChannelDashboard\VideoUpdateRequest;
use App\Models\Channel;
use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VideoController extends Controller
{
    private const SORTS = [
        'newest' => ['created_at', 'desc'],
        'oldest' => ['created_at', 'asc'],
        'views' => ['view_count', 'desc'],
        'title' => ['title', 'asc'],
    ];

    public function index(Request $request, Channel $channel)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'visibility' => ['nullable', Rule::in(['public', 'private'])],
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
        ]);

        [$column, $direction] = self::SORTS[$filters['sort'] ?? 'newest'];

        $videos = $channel->videos()
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('title', 'like', "%{$search}%"))
            ->when($filters['visibility'] ?? null, fn ($query, $visibility) => $query->where('is_published', $visibility === 'public'))
            ->withVoteSummary()
            ->withCount('comments')
            ->with('latestTranscode')
            ->orderBy($column, $direction)
            ->paginate(10)
            ->withQueryString();

        $videos->getCollection()->each->append(Video::TRANSCODE_ATTRIBUTES);

        return inertia('ChannelDashboard/Videos/Videos', [
            'channel' => $channel->only('id', 'name'),
            'videos' => $videos,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'visibility' => $filters['visibility'] ?? '',
                'sort' => $filters['sort'] ?? 'newest',
            ],
        ]);
    }

    public function edit(Video $video)
    {
        return inertia('ChannelDashboard/Videos/Edit', [
            'video' => $video->load('tags', 'latestTranscode')->loadCount('comments')->loadVoteSummary()->append(Video::TRANSCODE_ATTRIBUTES),
            'channel' => $video->channel->only('id', 'name', 'identifier', 'channel_photo_url'),
            'categories' => VideoCategory::options(),
        ]);
    }

    public function update(VideoUpdateRequest $request, Video $video)
    {
        $validated = $request->validated();

        if ($request->hasFile('thumbnail')) {
            $video->updateVideoThumbnail($request->file('thumbnail'));
        }

        $video->update(collect($validated)->except('thumbnail', 'tags')->all());

        if (array_key_exists('tags', $validated)) {
            $video->syncTags($validated['tags'] ?? []);
        }

        return back(303);
    }

    public function destroy(Request $request, Channel $channel)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['string'],
        ]);

        // Model olayları (dosya ve bağlı kayıt temizliği) çalışsın diye tek tek siliniyor
        $channel->videos()->whereIn('id', $validated['ids'])->get()->each->delete();

        // Düzenleme sayfasından silindiyse geri dönülecek sayfa artık yok
        return $request->boolean('to_index')
            ? to_route('channel-dashboard.videos.index', $channel, 303)
            : back(303);
    }
}

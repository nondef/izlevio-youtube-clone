<?php

namespace App\Http\Controllers\ChannelDashboard\Video;

use App\Actions\Media\ReplaceStoredImage;
use App\Actions\Videos\DeleteVideo;
use App\Enums\VideoCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChannelDashboard\Video\VideoUpdateRequest;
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
            ->withVoteSummary($request->user())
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

    public function edit(Request $request, Video $video)
    {
        return inertia('ChannelDashboard/Videos/Edit', [
            'video' => $video->load('tags', 'latestTranscode')->loadCount('comments')->loadVoteSummary($request->user())->append(Video::TRANSCODE_ATTRIBUTES),
            'channel' => $video->channel->only('id', 'name', 'identifier', 'channel_photo_url'),
            'categories' => VideoCategory::options(),
        ]);
    }

    public function update(VideoUpdateRequest $request, Video $video, ReplaceStoredImage $replaceImage)
    {
        $validated = $request->validated();

        if ($request->hasFile('thumbnail')) {
            $replaceImage($video, 'thumbnail', $request->file('thumbnail'), $video->mediaDirectory().'/thumbnails');
        }

        $video->update(collect($validated)->except('thumbnail', 'tags')->all());

        if (array_key_exists('tags', $validated)) {
            $video->syncTags($validated['tags'] ?? []);
        }

        return back(303);
    }

    public function destroy(Request $request, Channel $channel, DeleteVideo $deleteVideo)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['string'],
        ]);

        // Her video DeleteVideo ile (dosya ve bağlı kayıt temizliği) tek tek silinir
        $channel->videos()->whereIn('id', $validated['ids'])->get()->each(fn (Video $video) => $deleteVideo($video));

        // Düzenleme sayfasından silindiyse geri dönülecek sayfa artık yok
        return $request->boolean('to_index')
            ? to_route('channel-dashboard.videos.index', $channel, 303)
            : back(303);
    }
}

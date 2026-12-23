<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    @include('partials.icons')
    <title>{{ $video ? $video->title.' - '.config('app.name') : __('Video kullanılamıyor') }}</title>
    @vite(['resources/css/app.css', 'resources/js/embed.js'])
</head>
<body class="h-full overflow-hidden bg-black text-white">
@if ($video)
    <div id="embed" class="video-player relative h-full"
         data-src="{{ $video->video_url }}"
         data-start="{{ $start ?? 0 }}"
         data-autoplay="{{ $autoplay ? 1 : 0 }}"
         data-watch-url="{{ route('view', ['v' => $video->id]) }}">
        <video playsinline poster="{{ $video->video_thumbnail }}"></video>

        {{-- Başlık ve kanal: tıklayınca video sitede, yeni sekmede, kalınan yerden açılır --}}
        <a data-watch-link href="{{ route('view', array_filter(['v' => $video->id, 't' => $start])) }}" target="_blank" rel="noopener"
           class="embed-title absolute inset-x-0 top-0 z-10 flex items-center gap-3 bg-linear-to-b from-black/80 to-transparent p-3 pb-10">
            @if ($video->channel->channel_photo_url)
                <img src="{{ $video->channel->channel_photo_url }}" alt="" class="size-9 shrink-0 rounded-full bg-white/10 object-cover">
            @endif
            <span class="min-w-0">
                <span class="block truncate text-base font-semibold">{{ $video->title }}</span>
                <span class="block truncate text-xs text-white/70">{{ $video->channel->name }}</span>
            </span>
        </a>
    </div>
@else
    <div class="flex h-full flex-col items-center justify-center gap-2 p-6 text-center">
        <p class="text-lg font-semibold">{{ __('Video kullanılamıyor') }}</p>
        <p class="text-sm text-white/70">{{ __('Bu video kaldırılmış ya da gizlenmiş olabilir.') }}</p>
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="mt-2 text-sm font-medium underline">
            {{ config('app.name') }} sitesine git
        </a>
    </div>
@endif
</body>
</html>

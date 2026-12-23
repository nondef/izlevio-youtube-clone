{{--
    Yedek hata sayfası: Inertia sayfası (Error.vue) gösterilemediğinde ya da bakım modunda
    (php artisan down --render="errors::503") kullanılır. Vite'a ve JavaScript'e ihtiyaç duymaz.
--}}
@php
    $status ??= isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500;
    $error = \App\Support\ErrorPage::for($status);
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    @include('partials.icons')
    <title>{{ $error['title'] }} · {{ $error['appName'] }}</title>
    <script>
        (function () {
            try {
                var theme = localStorage.getItem('theme') || 'auto';
                var dark = theme === 'dark' || (theme === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
            } catch (e) {}
        })();
    </script>
    <style>
        :root {
            --canvas: #fafafa; --surface: #fff; --line: #e4e4e7; --fg: #18181b; --fg-muted: #63636e;
            --accent: #e7000b; --accent-hover: #c10007; --muted: #f1f1f3;
            color-scheme: light;
        }
        .dark {
            --canvas: #0e0e10; --surface: #17171a; --line: #2a2a2e; --fg: #f5f5f6; --fg-muted: #a7a7ae;
            --accent: #fb2c36; --accent-hover: #ff6467; --muted: #26262a;
            color-scheme: dark;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100dvh; display: flex; flex-direction: column;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
            background: var(--canvas); color: var(--fg); overflow: hidden;
        }
        .blob { position: fixed; z-index: -1; border-radius: 9999px; filter: blur(64px); animation: float 14s ease-in-out infinite; }
        .blob-a { top: -8rem; left: -6rem; width: 28rem; height: 28rem; background: color-mix(in oklab, var(--accent) 15%, transparent); }
        .blob-b { bottom: -10rem; right: -6rem; width: 24rem; height: 24rem; background: rgb(139 92 246 / .1); animation-delay: -6s; }
        header { padding: 12px 24px; }
        header a { display: inline-flex; align-items: center; gap: 8px; font-weight: 600; color: inherit; text-decoration: none; }
        main { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 0 16px 64px; text-align: center; }
        .tv { width: min(18rem, 100%); padding: 12px; border: 1px solid var(--line); border-radius: 28px; background: var(--surface); box-shadow: 0 25px 50px -12px rgb(0 0 0 / .15); margin-bottom: 40px; animation: pop-in 200ms ease-out both; }
        .screen { position: relative; aspect-ratio: 4 / 3; border-radius: 16px; overflow: hidden; background: #18181b; display: grid; place-items: center; box-shadow: inset 0 0 60px rgb(0 0 0 / .85); }
        .static { position: absolute; inset: 0; opacity: .25; animation: static 400ms steps(4) infinite;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='160' height='160'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='1.1' numOctaves='2' stitchTiles='stitch'/%3E%3CfeColorMatrix values='0 0 0 0 1 0 0 0 0 1 0 0 0 0 1 0 0 0 1.4 -0.2'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E"); }
        .code { position: relative; font: 700 4rem/1 ui-monospace, SFMono-Regular, Menlo, monospace; color: #fff; letter-spacing: -.02em; animation: glitch 4s steps(1) infinite; }
        .picture { position: absolute; inset: 0; display: grid; place-items: center; animation: power-on 650ms 120ms cubic-bezier(.2,.7,.3,1) both; }
        .tv-wrap { animation: hover 5s ease-in-out infinite; }
        .btn-primary:hover, .btn-secondary:hover { translate: 0 -1px; }
        .btn { transition: background-color 150ms, translate 150ms; }
        @keyframes power-on { 0% { transform: scale(.02, .004); filter: brightness(6); } 35% { transform: scale(1, .006); filter: brightness(4); } 70% { transform: none; filter: brightness(1.6); } }
        @keyframes glitch { 0%, 86%, 100% { text-shadow: none; translate: 0 0; } 88% { text-shadow: -3px 0 #f43f5e, 3px 0 #38bdf8; translate: 2px 0; } 90% { text-shadow: 4px 0 #f43f5e, -4px 0 #38bdf8; translate: -3px 1px; } }
        @keyframes hover { 50% { translate: 0 -8px; } }
        h1 { margin: 0; font-size: 1.75rem; letter-spacing: -.02em; animation: rise 380ms 150ms cubic-bezier(.2,.7,.3,1) both; }
        p { margin: 12px 0 0; max-width: 28rem; color: var(--fg-muted); line-height: 1.5; animation: rise 380ms 220ms cubic-bezier(.2,.7,.3,1) both; }
        .actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 32px; animation: rise 380ms 300ms cubic-bezier(.2,.7,.3,1) both; }
        .btn { display: inline-flex; align-items: center; height: 40px; padding: 0 16px; border-radius: 9999px; border: 0; font: 500 14px/1 inherit; font-family: inherit; text-decoration: none; cursor: pointer; transition: background-color 150ms; }
        .btn-primary { background: var(--accent); color: #fff; }
        .btn-primary:hover { background: var(--accent-hover); }
        .btn-secondary { background: var(--muted); color: var(--fg); }
        @keyframes float { 0%, 100% { translate: 0 0; } 33% { translate: -40px 30px; } 66% { translate: 20px 50px; } }
        @keyframes static { 0% { background-position: 0 0; } 25% { background-position: -53px 37px; } 50% { background-position: 71px -19px; } 75% { background-position: -29px -83px; } }
        @keyframes pop-in { from { opacity: 0; scale: .95; } }
        @keyframes rise { from { opacity: 0; transform: translateY(12px); } }
        @media (prefers-reduced-motion: reduce) { *, ::before, ::after { animation: none !important; } }
    </style>
</head>
<body>
    <div class="blob blob-a" aria-hidden="true"></div>
    <div class="blob blob-b" aria-hidden="true"></div>

    <header>
        <a href="{{ url('/') }}">
            <img src="{{ asset('brand/izlevio-icon.svg') }}?v=izlevio-3" width="32" height="32" alt="" aria-hidden="true">
            {{ $error['appName'] }}
        </a>
    </header>

    <main>
        <div class="tv-wrap" aria-hidden="true">
            <div class="tv">
                <div class="screen">
                    {{-- Tüp ekran gibi açılır --}}
                    <div class="picture">
                        <div class="static"></div>
                        <span class="code">{{ $status }}</span>
                    </div>
                </div>
            </div>
        </div>

        <h1>{{ $error['title'] }}</h1>
        <p>{{ $error['description'] }}</p>

        <div class="actions">
            @if ($status === 419 || $status === 429 || $status >= 500)
                <button type="button" class="btn btn-primary" onclick="location.reload()">
                    {{ $status === 419 ? __('Sayfayı yenile') : __('Tekrar dene') }}
                </button>
            @endif
            @if ($status !== 503)
                <a href="{{ url('/') }}" class="btn {{ $status === 419 || $status === 429 || $status >= 500 ? 'btn-secondary' : 'btn-primary' }}">{{ __('Ana sayfa') }}</a>
            @endif
        </div>
    </main>
</body>
</html>

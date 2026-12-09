<!doctype html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=izlevio-3">
    <style>
        :root { color-scheme: light dark; font-family: system-ui, sans-serif; }
        body { margin: 0; min-height: 100dvh; display: grid; place-items: center; background: light-dark(#fafafa, #18181b); color: light-dark(#18181b, #fafafa); }
        main { padding: 32px; text-align: center; }
        img { width: 64px; height: 64px; }
        h1 { font-size: 28px; }
        p { color: light-dark(#52525b, #a1a1aa); }
        a { display: inline-block; margin-top: 16px; padding: 12px 24px; border-radius: 12px; background: #e7000b; color: #fff; text-decoration: none; font-weight: 600; }
        a:hover { background: #c10007; }
    </style>
</head>
<body>
    <main>
        <img src="{{ asset('brand/izlevio-icon.svg') }}?v=izlevio-3" alt="">
        <h1>{{ config('app.name') }}</h1>
        <p>İzlevio içerik ve moderasyon yönetimi.</p>
        <a href="{{ url('/admin') }}">Yönetim paneline git</a>
    </main>
</body>
</html>
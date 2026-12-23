{{--
    Başlık ve paylaşım etiketleri (bkz. App\Support\PageMeta). Bağlantı önizlemeleri ve
    arama motorları bunları JavaScript çalıştırmadan okur. Sayfa içinde gezinirken
    başlığı Inertia'nın <Head> bileşeni günceller.
--}}
@php($meta ??= \App\Support\PageMeta::default())

<title data-inertia>{{ $meta->title === config('app.name') ? $meta->title : $meta->title.' · '.config('app.name') }}</title>
<meta name="description" content="{{ $meta->description }}">
@if ($meta->noIndex)
    <meta name="robots" content="noindex, nofollow">
@endif

<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:locale" content="{{ app()->getLocale() === 'en' ? 'en_US' : 'tr_TR' }}">
<meta property="og:type" content="{{ $meta->type }}">
<meta property="og:title" content="{{ $meta->title }}">
<meta property="og:description" content="{{ $meta->description }}">
@if ($meta->url)
    <meta property="og:url" content="{{ $meta->url }}">
    <link rel="canonical" href="{{ $meta->url }}">
@endif
@if ($meta->image)
    <meta property="og:image" content="{{ $meta->image }}">
@endif

<meta name="twitter:card" content="{{ $meta->twitterCard }}">
<meta name="twitter:title" content="{{ $meta->title }}">
<meta name="twitter:description" content="{{ $meta->description }}">
@if ($meta->image)
    <meta name="twitter:image" content="{{ $meta->image }}">
@endif

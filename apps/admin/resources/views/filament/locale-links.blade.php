{{-- Giriş ekranında dil seçimi (giriş yapmadan kullanıcı menüsü yok) --}}
<div style="display: flex; justify-content: center; gap: 0.75rem; font-size: 0.875rem;">
    @foreach (['tr' => 'Türkçe', 'en' => 'English'] as $code => $label)
        @if (app()->getLocale() === $code)
            <span lang="{{ $code }}" style="font-weight: 600;">{{ $label }}</span>
        @else
            <a href="{{ route('locale.update', $code) }}" lang="{{ $code }}" style="text-decoration: underline; opacity: 0.75;">{{ $label }}</a>
        @endif
    @endforeach
</div>

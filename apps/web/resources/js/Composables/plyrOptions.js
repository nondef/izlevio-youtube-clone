// Plyr oynatıcısının ortak ayarları: video sayfası ve İndirilenler'deki oynatıcı
const i18n = {
    restart: 'Baştan başlat', rewind: '{seektime} sn geri', play: 'Oynat', pause: 'Duraklat',
    fastForward: '{seektime} sn ileri', seek: 'Ara', played: 'Oynatıldı', buffered: 'Arabelleğe alındı',
    currentTime: 'Geçerli süre', duration: 'Süre', volume: 'Ses', mute: 'Sesi kapat', unmute: 'Sesi aç',
    enterFullscreen: 'Tam ekran', exitFullscreen: 'Tam ekrandan çık', settings: 'Ayarlar',
    pip: 'Resim içinde resim', speed: 'Hız', normal: 'Normal', quality: 'Kalite', loop: 'Döngü',
    disabled: 'Kapalı', enabled: 'Açık', qualityLabel: {0: 'Otomatik'},
}

export const plyrBaseOptions = {
    i18n,
    controls: ['play-large', 'play', 'progress', 'current-time', 'duration', 'mute', 'volume', 'settings', 'pip', 'fullscreen'],
    settings: ['quality', 'speed'],
    speed: {selected: 1, options: [0.5, 0.75, 1, 1.25, 1.5, 2]},
    keyboard: {focused: true, global: true},
    tooltips: {controls: true, seek: true},
}

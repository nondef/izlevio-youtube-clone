// Plyr oynatıcısının ortak ayarları: video sayfası ve İndirilenler'deki oynatıcı
import {t} from '@Utils/i18n.js'

const i18n = {
    restart: t('Baştan başlat'), rewind: t('{seektime} sn geri'), play: t('Oynat'), pause: t('Duraklat'),
    fastForward: t('{seektime} sn ileri'), seek: t('Videoda ara'), played: t('Oynatıldı'), buffered: t('Arabelleğe alındı'),
    currentTime: t('Geçerli süre'), duration: t('Süre'), volume: t('Ses'), mute: t('Sesi kapat'), unmute: t('Sesi aç'),
    enterFullscreen: t('Tam ekran'), exitFullscreen: t('Tam ekrandan çık'), settings: t('Ayarlar'),
    pip: t('Resim içinde resim'), speed: t('Hız'), normal: t('Normal'), quality: t('Kalite'), loop: t('Döngü'),
    disabled: t('Kapalı'), enabled: t('Açık'), qualityLabel: {0: t('Otomatik')},
}

export const plyrBaseOptions = {
    i18n,
    controls: ['play-large', 'play', 'progress', 'current-time', 'duration', 'mute', 'volume', 'settings', 'pip', 'fullscreen'],
    settings: ['quality', 'speed'],
    speed: {selected: 1, options: [0.5, 0.75, 1, 1.25, 1.5, 2]},
    keyboard: {focused: true, global: true},
    tooltips: {controls: true, seek: true},
}

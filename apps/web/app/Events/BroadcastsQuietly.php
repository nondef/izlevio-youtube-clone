<?php

namespace App\Events;

/**
 * Canlı güncellemeler en iyi çaba ile gönderilir: Reverb o an kapalıysa asıl işlem
 * (ör. dönüştürme olayının işlenmesi) yarıda kalmaz. Tarayıcı bu durumda düzenli
 * durum sorgusuyla güncel kalır.
 */
trait BroadcastsQuietly
{
    public static function broadcastQuietly(self $event): void
    {
        rescue(fn () => event($event), report: false);
    }
}

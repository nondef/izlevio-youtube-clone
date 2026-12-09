<?php

return [

    /*
     * Önündeki vekil sunucular (Kubernetes'teki nginx gateway, yük dengeleyici). Bunlara güvenilince
     * kullanıcının gerçek IP'si ve https bilgisi X-Forwarded-* başlıklarından okunur.
     * "*" doğrudan bağlanan sunucuya güvenir; panel yalnızca vekil arkasından erişilebiliyorsa kullanılmalı.
     * Boşsa hiçbir başlığa güvenilmez (yerel "./run serve").
     */
    'proxies' => env('TRUSTED_PROXIES'),

];

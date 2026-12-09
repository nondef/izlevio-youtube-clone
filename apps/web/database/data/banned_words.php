<?php

/**
 * Başlangıç yasaklı kelime listesi (BannedWordSeeder). Liste daha sonra yönetim panelinden düzenlenir.
 *
 * Filtre (App\Support\WordFilter) her kökün şu hallerini kendisi yakalar; ayrıca yazmaya gerek yok:
 * - Sonu "*" ise ekli halleri: "aptal*" → aptalsın, aptallar, aptallık
 * - Büyük-küçük harf, kaçış yazımları: APTAL, a.p.t.a.l, @ptal, aaaptal, a p t a l
 * - Türkçe harfsiz yazım: "şerefsiz" → serefsiz, SEREFSIZ
 *
 * Bu yüzden liste kök odaklıdır; birkaç yüz kök binlerce yazımı kapsar. Liste büyüdükçe masum metin
 * yakalanmaya başlar; bu yüzden tek başına nötr olan ya da başka kelimelerle çakışan kökler yoktur:
 * - "am", "göt", "anan*", "amın", "amına": "I am", "I got", "ananas", "amin", "Amina" yakalanırdı
 * - "ananı", "bacını", "sülaleni": tek başına nötr ("ananı ara"); yalnızca küfür kalıpları var
 * - "koyayım", "sokarım": gündelik fiil ("buraya koyayım")
 * - "sik" yıldızsız: "sik*" ASCII yazılmış "sikayet"i (şikayet) yakalardı
 * - "retard*", "wank*", "negro", "cum": "retardant", "Wankel", İspanyolca "negro", "cum laude"
 * Bkz. tests/Feature/BannedWordSeederTest.php (masum metin listesi).
 *
 * block: içerik kaydedilmez (nefret söylemi, aileye yönelik ağır küfür, kendine zarar teşviki)
 * mask:  kelime yıldızlanır (genel küfür ve hakaret)
 */
return [
    'block' => [
        // ---- Nefret söylemi (İngilizce) ----
        'nigger*', 'nigga*', 'niggah*', 'sandnigger*',
        'faggot*', 'fag', 'fags', 'faggy',
        'kike*', 'spic', 'spics', 'wetback*', 'gook*', 'raghead*', 'towelhead*',
        'tranny', 'trannies', 'shemale*',
        'retard', 'retards', 'retarded',

        // ---- Nefret söylemi (Türkçe) ----
        'ibne*', 'ipne*', 'ibine*', 'nonoş*',

        // ---- Aileye yönelik ağır küfür ----
        'ananı sikeyim', 'ananı sikerim', 'ananı sikim', 'ananı avradını', 'ananın amı', 'ananın amına',
        'ananızı sikeyim', 'anasını sikeyim', 'anasını sikerim', 'anasını sikim', 'ana avrat*', 'avradını', 'avradına',
        'bacını sikeyim', 'bacını sikerim', 'sülaleni sikeyim', 'sülaleni sikerim', 'ecdadını sikeyim',
        'ölünü sikeyim', 'ölüsünü sikeyim',
        'orospu çocuğu', 'orospu çocukları', 'orospu evladı', 'kahpe dölü', 'piç kurusu',
        'motherfuck*', 'motherfuk*', 'mothafuck*', 'muthafuck*',
        'son of a bitch', 'sonofabitch',

        // ---- Kendine zarar ve ölüm teşviki ----
        'kys', 'kill yourself', 'kill urself', 'go die', 'hang yourself', 'neck yourself',
        'kendini öldür', 'kendini as', 'geber*', 'öl git', 'ölsene',
    ],

    'mask' => [
        // ---- Türkçe: cinsel küfür ----
        'amk', 'amq', 'aq', 'amına koy*', 'amina koy*', 'amınakoy*', 'aminakoy*', 'amına koyim', 'amına koyayım',
        'amcık*', 'amcik*', 'amını sikeyim', 'amın oğlu', 'amk çocuğu', 'amk evladı',
        'sik', 'sikik*', 'siktir*', 'siktiğim*', 'siktigim*', 'sikeyim', 'sikerim', 'sikerler', 'sikersin',
        'sikim*', 'sikiş*', 'sikis*', 'sikiyim', 'sikicem', 'sikicez', 'sikko*', 'sikmek', 'sikmiş*', 'sikti',
        'sikişmek', 'sikkafa*', 'siksok', 'sikertme*', 'sktr', 'skrm', 'skym',
        'yarrak*', 'yarak', 'yarağı*', 'yarağım*', 'yarram*', 'yarrağ*', 'dalyarak*', 'dalyarrak*',
        'taşak*', 'taşşak*', 'daşak*',
        'göte', 'götü', 'götün*', 'götüne', 'götünü', 'götüm*', 'götler', 'götveren*', 'götlek*', 'götoş*',
        'götoğlanı*', 'götelek*', 'götlalesi*', 'göt deliği', 'götvereni*',
        'koyarım ağzına', 'ağzına sıçayım', 'ağzına sıçarım', 'sıçayım*', 'sıçarım ağzına',

        // ---- Türkçe: hakaret ----
        'orospu*', 'orosbu*', 'orspu*', 'oç', 'oçe', 'piç', 'piçin', 'piçler', 'piçlik', 'piçe',
        'pezevenk*', 'pezo', 'gavat*', 'kahpe*', 'kaltak*', 'sürtük*', 'şırfıntı*', 'fahişe*', 'kevaşe*', 'kaşar karı',
        'yavşak*', 'puşt', 'puştlar', 'puştluk', 'deyyus*', 'dürzü*', 'kerhane*', 'kerane*',
        'şerefsiz*', 'namussuz*', 'haysiyetsiz*', 'cibilliyetsiz*',
        'it oğlu it', 'köpek oğlu', 'eşşoğlueşek', 'eşek oğlu eşek', 'domuz oğlu',

        // ---- Türkçe: aşağılama ----
        'aptal*', 'salak*', 'gerizekalı*', 'geri zekalı*', 'gerzek*', 'dangalak*', 'ahmak*', 'budala*',
        'embesil*', 'beyinsiz*', 'mankafa*', 'angut*', 'andaval*', 'hödük*', 'lavuk*', 'dallama*',
        'öküz herif', 'mal herif', 'mal mısın', 'malsın', 'mallık', 'hıyarağası*', 'hıyar ağası',
        'keriz*', 'enayi*', 'avanak*', 'çomar*', 'yobaz*',
        'şaklaban*', 'soytarı*', 'zibidi*', 'şıllık*',

        // ---- İngilizce: küfür ----
        'fuck*', 'fuk', 'fuq*', 'fck*', 'phuck*', 'f*ck*', 'fuckwit*', 'clusterfuck*',
        // "shit*" değil: harf uzatması "shiitake"yi de yakalardı
        'shit', 'shits', 'shitty', 'shitting', 'shitter', 'shithole*', 'sh*t', 'bullshit*', 'horseshit*', 'dipshit*', 'shithead*',
        'ass', 'asses', 'asshole*', 'arse', 'arsehole*', 'dumbass*', 'jackass*', 'smartass*', 'fatass*', 'asshat*',
        'bitch*', 'biatch*', 'b*tch*', 'bastard*',
        'cunt*', 'twat*', 'wanker*', 'wank', 'wanking', 'tosser*', 'bollocks', 'bellend*',
        'dick', 'dicks', 'dickhead*', 'dickface*', 'cock', 'cocks', 'cocksucker*', 'cockhead*',
        'prick', 'pricks', 'pussy', 'pussies', 'whore*', 'slut*', 'skank*',
        'douche*', 'scumbag*', 'dumbfuck*', 'numbnuts', 'jerkoff*', 'jerk off',
        'piss off', 'pissed off', 'piss', 'pissing', 'crap', 'crappy',
        'stfu', 'gtfo', 'mofo*',
        'blowjob*', 'handjob*', 'cumshot*', 'jizz*', 'dildo*', 'porn*', 'pornhub', 'xvideos', 'onlyfans',
        'tits', 'titties', 'boobs', 'nudes', 'send nudes',
        'idiot*', 'moron*', 'imbecile*', 'loser*',
    ],
];

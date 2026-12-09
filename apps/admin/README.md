# Admin (moderasyon paneli)

Sitenin ([apps/web](../web)) moderasyon paneli. Laravel 13 ve Filament 5 ile yazıldı. Siteden ayrı bir uygulamadır; kendi `composer.json`, `.env` ve `vendor` klasörü vardır, komutlar bu klasörde çalıştırılır.

## Ne yapar

- **Şikayetler:** Sitede kullanıcıların gönderdiği video ve yorum şikayetleri listelenir. Her şikayet için şu işlemler var:
  - Reddet (içerik uygun)
  - Videoyu kaldır ya da kaldırmayı geri al
  - Yorumu sil (yanıtlarıyla birlikte)

  Bir karar, o içeriğe gelen bekleyen tüm şikayetleri kapatır ve kararı veren yöneticinin e-postasını kaydeder.
- **Kullanıcılar:** Sitenin kullanıcıları aranır ve yasaklanır. Yasak süresi 1, 7 ya da 30 gün veya süresiz olabilir; neden yazmak zorunludur. İstenirse kanalın videoları kaldırılır ve yorumları gizlenir (silinmez; sitede hiçbir yerde görünmez, yasak kaldırılırken geri getirilebilir). Yasaklı kullanıcı sitede giriş yapamaz, açık oturumu bir sonraki isteğinde kapanır ve giriş ekranında yasak nedenini ve bitiş tarihini görür. Süresi dolan yasak kendiliğinden kalkar. Şikayetler ekranında içeriğin sahibi "Yazarı yasakla" ile doğrudan yasaklanabilir.
- **Videolar:** Şikayet beklemeden videoyu aramak, kaldırmak ve kaldırmayı geri almak için kullanılır. Kaldırılan video sitede görünmez ve kanal sahibi yeniden yayınlayamaz. Dosyalar silinmez.
- **Yasaklı kelimeler:** Her kelime için iki seçenek var:
  - **Engelle:** metin kaydedilmez.
  - **Yıldızla:** kelime `***` olarak kaydedilir.

  Sonuna `*` eklenen kelime ekli halleri de yakalar: `aptal*` yazılırsa "aptalsın" da yakalanır. Kaçış yazımları da yakalanır: "a.p.t.a.l", "@ptal", "aaaptal", "a p t a l", Türkçe harfsiz "serefsiz".

  Değişiklik yeni içerikte hemen geçerli olur. Eski yorum ve videolar sitenin zamanlanmış görevi (`moderation:scan`, 5 dakikada bir, yalnızca liste değiştiyse) tarafından taranıp yıldızlanır; kanal adları değiştirilmez, taramanın çıktısında listelenir.
- **Sistem → İşlem geçmişi:** Yöneticilerin her işlemi kaydedilir: şikayet kararları, video kaldırma/geri alma, yorum silme, yasaklama ve yasağı kaldırma, yasaklı kelime ekleme/düzenleme/silme, giriş, çıkış ve başarısız giriş denemeleri. Kayıtta kim, ne zaman, hangi IP'den, neyi (içeriğin o anki adı ve bağlantısı; içerik sonradan silinse de okunur) ve ayrıntılar (neden, süre, sayılar, eski → yeni değer) tutulur. Başarısız girişte parola saklanmaz. Kayıtlar panelin kendi veritabanındadır ve panelden değiştirilip silinemez.
- **Sistem → Uygulama logları:** Sitenin ve panelin Laravel logları (`storage/logs/laravel*.log`): seviyeye, ortama göre filtre, metin arama, stack trace için "Ayrıntı". Büyük dosyalarda yalnızca son 2 MB okunur (en yeni kayıtlar). Sitenin log klasörü varsayılan olarak monorepo'daki `../web/storage/logs`; site başka sunucudaysa `SITE_LOG_PATH` ile verilir.

## İki veritabanı

| Bağlantı | Ne tutar | Migration |
|---|---|---|
| varsayılan (`database/database.sqlite`) | Panelin yöneticileri, oturumlar, önbellek | Bu projede çalışır |
| `site` (`SITE_DB_*`) | Sitenin tabloları: `reports`, `banned_words`, `videos`, `comments`, `users`, `channels` | **Çalışmaz.** Şemanın sahibi site ([apps/web](../web)) |

Panelde `php artisan migrate:fresh` çalıştırmak sadece panelin sqlite veritabanını sıfırlar, sitenin verisine dokunmaz. Sitenin tablolarını kullanan modeller `app/Models/Site` altındadır.

Şikayet kayıtlarındaki tür adları sitedeki sınıf adlarıyla tutulur (`App\Models\Video`). `AppServiceProvider` bu adları buradaki modellere eşler.

## Kurulum

Gereken: PHP 8.4. Sitenin veritabanında moderasyon migration'ı (`apps/web/database/migrations/2026_10_12_100000_create_moderation_tables.php`) çalışmış olmalı.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
```

`.env` içindeki `SITE_DB_*` değerlerini sitenin `.env` dosyasındaki `DB_*` değerleriyle doldurun. `SITE_URL` sitenin adresi olmalı; panelde içerik bağlantıları bu adrese gider.

İlk yöneticiyi oluşturun:

```bash
php artisan make:filament-user
```

Çalıştırın (site 8000 portunda çalışıyorsa):

```bash
php artisan serve --port=8001
```

Panel `http://localhost:8001/admin` adresinde açılır.

## Testler

```bash
php artisan test
```

Testlerde `site` bağlantısı bellek içi sqlite'tır. Sitenin tabloları testin kendisinde kurulur, gerçek veritabanına dokunulmaz.

<?php

namespace App\Providers;

use App\Enums\AuditAction;
use App\Models\Site;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sitenin şikayet kayıtlarındaki tür adları (reportable_type) buradaki modellere eşlenir
        Relation::morphMap([
            'App\Models\Video' => Site\Video::class,
            'App\Models\Comment' => Site\Comment::class,
        ]);

        // İşlem geçmişi: yönetici girişleri. Giriş olayı oturum açılmadan önce gelir; yönetici olaydan alınır.
        // Başarısız denemede yalnızca e-posta ve IP saklanır, parola asla.
        Event::listen(Login::class, fn (Login $event) => $event->user instanceof User
            ? Audit::log(AuditAction::AdminLogin, admin: $event->user)
            : null);
        Event::listen(Logout::class, fn (Logout $event) => $event->user instanceof User
            ? Audit::log(AuditAction::AdminLogout, admin: $event->user)
            : null);
        Event::listen(Failed::class, fn (Failed $event) => Audit::log(
            AuditAction::AdminLoginFailed,
            email: (string) ($event->credentials['email'] ?? ''),
        ));
    }
}

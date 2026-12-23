<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_pages_render(): void
    {
        $this->get(route('login'))->assertOk()->assertInertia(fn ($page) => $page->component('Auth/Login'));
        $this->get(route('register'))->assertOk()->assertInertia(fn ($page) => $page->component('Auth/Register'));
        $this->get(route('password.request'))->assertOk()->assertInertia(fn ($page) => $page->component('Auth/ForgotPassword'));
        $this->get(route('password.reset', ['token' => 'abc', 'email' => 'a@example.com']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/ResetPassword')->where('email', 'a@example.com')->where('token', 'abc'));
    }

    public function test_logged_in_users_are_redirected_away_from_guest_pages(): void
    {
        $this->actingAs(User::factory()->create())->get(route('login'))->assertRedirect('/');
    }

    public function test_registration_creates_user_with_channel_and_logs_in(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Ayşe Yılmaz',
            'email' => 'ayse@example.com',
            'password' => 'guclu-parola-123',
            'password_confirmation' => 'guclu-parola-123',
        ])->assertRedirect('/');

        $user = User::firstWhere('email', 'ayse@example.com');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->channel);
    }

    public function test_registration_works_with_non_latin_and_very_long_names(): void
    {
        foreach (['山田太郎', 'محمد علي', str_repeat('a', 255)] as $index => $name) {
            $this->post(route('register.store'), [
                'name' => $name,
                'email' => "kullanici{$index}@example.com",
                'password' => 'guclu-parola-123',
                'password_confirmation' => 'guclu-parola-123',
            ])->assertRedirect('/');

            $user = User::firstWhere('email', "kullanici{$index}@example.com");
            $channel = $user->channel;

            // Kanal ayarlarındaki kurallara uyar (SettingRequest): yoksa kullanıcı ayarları kaydedemez
            $this->assertNotNull($channel);
            $this->assertSame(1, Channel::where('user_id', $user->id)->count());
            $this->assertMatchesRegularExpression('/^[a-z0-9][a-z0-9\-]{2,29}$/', $channel->identifier);
            $this->assertLessThanOrEqual(60, mb_strlen($channel->name));

            auth()->logout();
        }
    }

    public function test_people_with_the_same_name_get_different_channel_names(): void
    {
        foreach ([1, 2] as $index) {
            $this->post(route('register.store'), [
                'name' => 'Ahmet Yılmaz',
                'email' => "ahmet{$index}@example.com",
                'password' => 'guclu-parola-123',
                'password_confirmation' => 'guclu-parola-123',
            ])->assertRedirect('/');

            auth()->logout();
        }

        $this->assertSame(2, Channel::distinct()->count('name'));
    }

    public function test_user_is_not_created_when_the_channel_cannot_be_created(): void
    {
        Channel::creating(fn () => throw new RuntimeException('kanal oluşturulamadı'));

        $this->post(route('register.store'), [
            'name' => 'Ayşe Yılmaz',
            'email' => 'ayse@example.com',
            'password' => 'guclu-parola-123',
            'password_confirmation' => 'guclu-parola-123',
        ])->assertServerError();

        // Kanalsız hesap kalmaz; kişi aynı e-postayla yeniden kayıt olabilir
        $this->assertDatabaseMissing('users', ['email' => 'ayse@example.com']);
        $this->assertGuest();
    }

    public function test_registration_errors_are_in_turkish(): void
    {
        $this->post(route('register.store'), ['name' => '', 'email' => 'gecersiz', 'password' => 'a', 'password_confirmation' => 'b'])
            ->assertSessionHasErrors(['name', 'email', 'password']);

        $this->assertStringContainsString('gereklidir', session('errors')->first('name'));
    }

    public function test_login_and_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'yanlis'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_reset_link_and_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status', __('passwords.sent'));

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'yepyeni-parola-1',
                'password_confirmation' => 'yepyeni-parola-1',
            ])->assertRedirect(route('login'));

            return true;
        });

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'yepyeni-parola-1']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_two_factor_full_flow(): void
    {
        $user = User::factory()->create();
        $google2fa = app(Google2FA::class);

        // Etkinleştirme parola onayı gerektirir
        $this->actingAs($user)->postJson(route('two-factor.enable'))->assertStatus(423);

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('two-factor.enable'))->assertOk();

        $secret = decrypt($user->fresh()->two_factor_secret);

        $this->postJson(route('two-factor.confirm'), ['code' => '000000'])->assertUnprocessable();
        $this->postJson(route('two-factor.confirm'), ['code' => $google2fa->getCurrentOtp($secret)])->assertOk();
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);

        // Paylaşılan kullanıcı verisinde gizli anahtar yok
        $this->get(route('settings.index'))->assertInertia(fn ($page) => $page
            ->where('twoFactor', ['enabled' => true, 'confirmed' => true])
            ->missing('auth.user.two_factor_secret'));

        // Girişte kod istenir
        auth()->logout();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->get(route('two-factor.login'))->assertOk()->assertInertia(fn ($page) => $page->component('Auth/TwoFactorChallenge'));

        // Kurtarma koduyla giriş
        $recoveryCode = $user->fresh()->recoveryCodes()[0];
        $this->post(route('two-factor.login.store'), ['recovery_code' => $recoveryCode])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertNotContains($recoveryCode, $user->fresh()->recoveryCodes());
    }

    public function test_json_login_reports_two_factor_requirement(): void
    {
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt(json_encode(['kod-1'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJson(['two_factor' => true]);
        $this->assertGuest();
    }
}

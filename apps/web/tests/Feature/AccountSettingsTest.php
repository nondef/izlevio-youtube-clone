<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_page_renders_and_shares_only_safe_user_fields(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings')
                ->has('sessions')
                ->where('auth.user', ['id' => $user->id, 'name' => $user->name, 'email' => $user->email]));
    }

    public function test_guest_is_redirected(): void
    {
        $this->get(route('settings.index'))->assertRedirect(route('login'));
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('user-profile-information.update'), ['name' => 'Yeni Ad', 'email' => 'yeni@example.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame('yeni@example.com', $user->fresh()->email);
    }

    public function test_password_change_keeps_user_logged_in(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'yeni-parola-123',
                'password_confirmation' => 'yeni-parola-123',
            ])
            ->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('yeni-parola-123', $user->fresh()->password));
    }

    public function test_other_devices_are_signed_out_after_password_change_whatever_the_session_store(): void
    {
        $user = User::factory()->create();
        // Başka bir cihazdaki oturum: parola değişmeden önceki özeti taşır
        $oldHash = auth()->guard('web')->hashPasswordForCookie($user->password);

        $user->forceFill(['password' => Hash::make('yeni-parola-123')])->save();

        $this->actingAs($user)
            ->withSession(['password_hash_web' => $oldHash])
            ->get(route('settings.index'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_settings_lists_devices_only_when_sessions_are_in_the_database(): void
    {
        $user = User::factory()->create();

        // Testlerde oturumlar bellekte (array); Redis'te olduğu gibi kullanıcıya göre listelenemez
        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertInertia(fn ($page) => $page->where('sessionsListed', false)->where('sessions', []));

        config(['session.driver' => 'database']);

        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertInertia(fn ($page) => $page->where('sessionsListed', true));
    }

    public function test_wrong_current_password_shows_turkish_error(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('user-password.update'), [
                'current_password' => 'yanlis',
                'password' => 'yeni-parola-123',
                'password_confirmation' => 'yeni-parola-123',
            ])
            ->assertSessionHasErrorsIn('updatePassword', [
                'current_password' => 'Belirtilen parola mevcut parolanızla eşleşmiyor.',
            ]);
    }

    public function test_logging_out_other_sessions_requires_correct_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete(route('settings.other-browser-sessions.destroy'), ['password' => ''])
            ->assertSessionHasErrors('password');

        $this->actingAs($user)
            ->delete(route('settings.other-browser-sessions.destroy'), ['password' => 'yanlis'])
            ->assertSessionHasErrors('password');

        $this->actingAs($user)
            ->delete(route('settings.other-browser-sessions.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors();
    }
}

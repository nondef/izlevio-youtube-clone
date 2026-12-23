<?php

namespace Tests\Feature;

use App\Enums\VideoCategory;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_turkish_is_the_default(): void
    {
        $this->withHeader('Accept-Language', '')->get(route('home'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('locale', 'tr')->where('locales', ['tr', 'en']));
    }

    public function test_browser_language_is_used_when_nothing_is_chosen(): void
    {
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->get(route('home'))
            ->assertInertia(fn ($page) => $page->where('locale', 'en'));

        $this->withHeader('Accept-Language', 'de-DE')
            ->get(route('home'))
            ->assertInertia(fn ($page) => $page->where('locale', 'tr'));
    }

    public function test_guest_choice_is_kept_in_a_cookie(): void
    {
        $this->from(route('home'))
            ->put(route('locale.update'), ['locale' => 'en'])
            ->assertRedirect(route('home'))
            ->assertCookie(SetLocale::COOKIE, 'en', encrypted: false);

        $this->withUnencryptedCookie(SetLocale::COOKIE, 'en')
            ->withHeader('Accept-Language', 'tr')
            ->get(route('home'))
            ->assertInertia(fn ($page) => $page->where('locale', 'en'));
    }

    public function test_user_choice_is_saved_to_the_account_and_wins_over_the_browser(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('locale.update'), ['locale' => 'en'])
            ->assertSessionHasNoErrors();

        $this->assertSame('en', $user->fresh()->locale);
        $this->assertSame('en', $user->fresh()->preferredLocale());

        $this->actingAs($user->fresh())
            ->withHeader('Accept-Language', 'tr')
            ->get(route('home'))
            ->assertInertia(fn ($page) => $page->where('locale', 'en'));
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        $this->put(route('locale.update'), ['locale' => 'de'])->assertSessionHasErrors('locale');
    }

    public function test_server_messages_are_translated(): void
    {
        $this->app->setLocale('en');

        $this->assertSame('The password you entered is incorrect.', __('Girdiğiniz parola yanlış.'));

        $this->app->setLocale('tr');

        $this->assertSame('Girdiğiniz parola yanlış.', __('Girdiğiniz parola yanlış.'));

        $this->app->setLocale('en');

        $this->assertSame('Music', VideoCategory::Music->label());
        $this->assertSame('Too many attempts. Try again in 1 second.', trans_choice('Çok fazla deneme yaptınız. :count saniye sonra tekrar deneyin.', 1));
        $this->assertSame('Too many attempts. Try again in 5 seconds.', trans_choice('Çok fazla deneme yaptınız. :count saniye sonra tekrar deneyin.', 5));
    }

    public function test_validation_messages_use_english_field_names_in_english(): void
    {
        $this->withHeader('Accept-Language', 'en')
            ->post(route('login'), ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email' => 'The email field is required.']);

        $this->withHeader('Accept-Language', 'tr')
            ->post(route('login'), ['email' => '', 'password' => ''])
            ->assertSessionHasErrors('email');

        $this->assertMatchesRegularExpression('/e-posta/iu', session('errors')->first('email'));
    }

    public function test_error_pages_follow_the_chosen_language_even_without_a_matching_route(): void
    {
        $this->withHeader('Accept-Language', 'en')
            ->get('/bu-sayfa-yok')
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page->component('Error')->where('title', 'Page not found'));

        $this->withHeader('Accept-Language', 'tr')
            ->get('/bu-sayfa-yok')
            ->assertInertia(fn ($page) => $page->where('title', 'Sayfa bulunamadı'));

        $this->withUnencryptedCookie(SetLocale::COOKIE, 'en')
            ->withHeader('Accept-Language', 'tr')
            ->get('/bu-sayfa-yok')
            ->assertInertia(fn ($page) => $page->where('title', 'Page not found'));
    }
}

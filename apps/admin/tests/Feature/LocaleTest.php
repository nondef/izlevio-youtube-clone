<?php

namespace Tests\Feature;

use App\Enums\ReportReason;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSiteSchema;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use CreatesSiteSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSiteSchema();
    }

    public function test_panel_follows_the_browser_language_and_defaults_to_turkish(): void
    {
        $this->withHeader('Accept-Language', 'en-US')->get('/admin/login')->assertOk()->assertSee('lang="en"', false);
        $this->withHeader('Accept-Language', 'de-DE')->get('/admin/login')->assertOk()->assertSee('lang="tr"', false);
    }

    public function test_chosen_language_is_kept_in_a_cookie_and_wins_over_the_browser(): void
    {
        $this->from('/admin/login')
            ->get(route('locale.update', 'en'))
            ->assertRedirect('/admin/login')
            ->assertCookie(SetLocale::COOKIE, 'en');

        $this->withCookie(SetLocale::COOKIE, 'en')
            ->withHeader('Accept-Language', 'tr')
            ->get('/admin/login')
            ->assertSee('lang="en"', false);

        $this->get(route('locale.update', 'de'))->assertNotFound();
    }

    public function test_panel_pages_are_translated(): void
    {
        $this->actingAs(User::factory()->create())
            ->withCookie(SetLocale::COOKIE, 'en')
            ->get('/admin/users')
            ->assertOk()
            ->assertSee('Users')
            ->assertSee('Moderation')
            ->assertDontSee('Kullanıcılar');

        app()->setLocale('en');
        $this->assertSame('Hate speech', ReportReason::Hate->getLabel());
        $this->assertSame(':count videos removed.', str_replace('5', ':count', trans_choice(':count video kaldırıldı.', 5)));
    }
}

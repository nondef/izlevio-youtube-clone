<?php

namespace Tests\Feature;

use App\Actions\Videos\DeleteVideo;
use App\Enums\BannedWordAction;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\BannedWord;
use App\Models\Channel;
use App\Models\Comment;
use App\Models\Report;
use App\Models\User;
use App\Models\Video;
use App\Support\WordFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Moderasyonun site tarafı. Kararlar (şikayeti reddetme, videoyu kaldırma) ayrı yönetim panelinde verilir.
 */
class ModerationTest extends TestCase
{
    use RefreshDatabase;

    private function videoOf(User $owner, array $attributes = []): Video
    {
        $channel = Channel::factory()->for($owner)->create();

        return Video::factory()->for($channel)->create($attributes);
    }

    // ---- Şikayet ----

    public function test_user_can_report_a_video_and_a_second_report_updates_the_first(): void
    {
        $video = $this->videoOf(User::factory()->create());
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('reports.store'), ['type' => 'video', 'id' => $video->id, 'reason' => 'spam'])
            ->assertNoContent();
        $this->actingAs($user)->postJson(route('reports.store'), ['type' => 'video', 'id' => $video->id, 'reason' => 'hate', 'details' => 'Ayrıntı'])
            ->assertNoContent();

        $this->assertSame(1, Report::count());
        $report = Report::first();
        $this->assertSame(ReportReason::Hate, $report->reason);
        $this->assertSame(ReportStatus::Pending, $report->status);
        $this->assertTrue($report->reportable->is($video));
    }

    public function test_user_can_report_a_comment(): void
    {
        $video = $this->videoOf(User::factory()->create());
        $comment = Comment::factory()->for($video)->for(User::factory())->create();

        $this->actingAs(User::factory()->create())
            ->postJson(route('reports.store'), ['type' => 'comment', 'id' => $comment->id, 'reason' => 'harassment'])
            ->assertNoContent();

        $this->assertTrue(Report::first()->reportable->is($comment));
    }

    public function test_own_content_hidden_videos_and_guests_cannot_be_reported(): void
    {
        $owner = User::factory()->create();
        $video = $this->videoOf($owner);
        $hidden = $this->videoOf(User::factory()->create(), ['is_published' => false]);

        $this->actingAs($owner)->postJson(route('reports.store'), ['type' => 'video', 'id' => $video->id, 'reason' => 'spam'])
            ->assertJsonValidationErrors(['reason' => 'Kendi içeriğinizi']);
        $this->actingAs(User::factory()->create())->postJson(route('reports.store'), ['type' => 'video', 'id' => $hidden->id, 'reason' => 'spam'])
            ->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson(route('reports.store'), ['type' => 'video', 'id' => $video->id, 'reason' => 'yok'])
            ->assertJsonValidationErrors('reason');

        auth()->logout();
        $this->postJson(route('reports.store'), ['type' => 'video', 'id' => $video->id, 'reason' => 'spam'])->assertUnauthorized();

        $this->assertSame(0, Report::count());
    }

    public function test_deleting_content_closes_its_pending_reports(): void
    {
        $video = $this->videoOf(User::factory()->create());
        $comment = Comment::factory()->for($video)->for(User::factory())->create();
        $reply = Comment::factory()->for($video)->for(User::factory())->create(['comment_id' => $comment->id]);
        $reporter = User::factory()->create();

        foreach ([$comment, $reply] as $reportable) {
            Report::create(['user_id' => $reporter->id, 'reportable_type' => Comment::class, 'reportable_id' => $reportable->id, 'reason' => 'spam']);
        }
        Report::create(['user_id' => $reporter->id, 'reportable_type' => Video::class, 'reportable_id' => $video->id, 'reason' => 'spam']);

        $comment->delete();
        $this->assertSame(2, Report::where('status', ReportStatus::Resolved)->count());

        app(DeleteVideo::class)($video);
        $this->assertSame(0, Report::pending()->count());
        $this->assertSame(3, Report::count());
    }

    // ---- Kaldırılan video ----

    public function test_blocked_video_is_hidden_everywhere_and_cannot_be_republished(): void
    {
        $owner = User::factory()->create();
        $video = $this->videoOf($owner, ['blocked_at' => now()]);

        $this->assertFalse($video->isPublic());
        $this->assertFalse(Video::published()->whereKey($video->id)->exists());
        $this->get(route('view', ['v' => $video->id]))->assertNotFound();
        $this->get(route('embed', ['video' => $video->id]))->assertNotFound();

        $this->actingAs($owner)
            ->patchJson(route('channel-dashboard.video.published', $video), ['is_published' => true])
            ->assertStatus(422);

        // Yayındayken kaldırılan videonun formu mevcut değeri (true) gönderir; diğer alanlar yine kaydedilir
        $this->actingAs($owner)
            ->putJson(route('channel-dashboard.videos.update', $video), ['title' => 'Düzeltilmiş', 'is_published' => true])
            ->assertRedirect();
        $this->assertSame('Düzeltilmiş', $video->fresh()->title);

        // Sahibi gizleyebilir
        $this->actingAs($owner)
            ->patchJson(route('channel-dashboard.video.published', $video), ['is_published' => false])
            ->assertOk();

        // Düzenleme formundan da yeniden yayınlanamaz
        $this->actingAs($owner)
            ->putJson(route('channel-dashboard.videos.update', $video), ['is_published' => true])
            ->assertJsonValidationErrors('is_published');
        $this->assertFalse($video->fresh()->is_published);

        // Formun diğer alanları kaydedilebilir
        $this->actingAs($owner)
            ->putJson(route('channel-dashboard.videos.update', $video), ['title' => 'Yeni başlık', 'is_published' => false])
            ->assertRedirect();
        $this->assertSame('Yeni başlık', $video->fresh()->title);
    }

    // ---- Yasaklı kelimeler ----

    public function test_word_filter_matches_whole_words_suffixes_and_turkish_case(): void
    {
        BannedWord::create(['word' => 'Aptal*', 'action' => BannedWordAction::Mask]);
        BannedWord::create(['word' => 'ama', 'action' => BannedWordAction::Mask]);
        BannedWord::create(['word' => 'kötü  söz', 'action' => BannedWordAction::Block]);
        BannedWord::create(['word' => 'ığrenç', 'action' => BannedWordAction::Block]);

        $this->assertSame('aptal*', BannedWord::firstWhere('word', 'aptal*')?->word);
        $this->assertSame('Sen ******** ve ******** ***, tamam mı? Kaptan!', WordFilter::mask('Sen aptalsın ve APTALLAR ama, tamam mı? Kaptan!'));
        $this->assertTrue(WordFilter::blocks("Bu KÖTÜ\nsöz değil mi"));
        $this->assertTrue(WordFilter::blocks('IĞRENÇ'));
        $this->assertFalse(WordFilter::blocks('kötüsöz yazmak serbest'));

        // Liste başka bir uygulamadan (yönetim paneli) değişse de önbellek tazelenir
        BannedWord::query()->where('word', 'ama')->delete();
        $this->assertSame('ama', WordFilter::mask('ama'));
        BannedWord::query()->insert(['id' => strtolower((string) str()->ulid()), 'word' => 'yeni', 'action' => 'mask', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('****', WordFilter::mask('yeni'));
    }

    public function test_word_filter_catches_evasions(): void
    {
        BannedWord::create(['word' => 'aptal*', 'action' => BannedWordAction::Mask]);
        BannedWord::create(['word' => 'şerefsiz', 'action' => BannedWordAction::Block]);

        foreach (['a.p.t.a.l', 'a-p-t-a-l', 'a_p_t_a_l', '@ptal', '4PT4L', 'aaaptaaal', 'a p t a l', 'A P T A L', 'a.p.t.a.l.l.a.r'] as $evasion) {
            $this->assertSame(str_repeat('*', mb_strlen($evasion)), WordFilter::mask($evasion), $evasion);
        }

        // Cümle sonu boşluksuz yazılınca sonraki kelime yutulmaz
        $this->assertSame('*****.Sonra geldi', WordFilter::mask('aptal.Sonra geldi'));

        foreach (['serefsiz', 'SEREFSIZ', '$erefsiz', 'ş e r e f s i z', 'Ş.E.R.E.F.S.İ.Z', 'şerefsizzz'] as $evasion) {
            $this->assertTrue(WordFilter::blocks("bu {$evasion} adam"), $evasion);
        }
    }

    public function test_long_symbol_runs_do_not_let_banned_words_through(): void
    {
        BannedWord::create(['word' => 'sus', 'action' => BannedWordAction::Block]);
        BannedWord::create(['word' => 'salak*', 'action' => BannedWordAction::Mask]);

        // "$" hem "s" harfi hem harf arası işaret sayılabilir; uzun dizide PCRE geri izleme sınırı aşılıyordu
        foreach (['$', '!', '+', 's$', '$$$$$s'] as $symbol) {
            $padding = str_repeat($symbol, 5000);
            $this->assertTrue(WordFilter::blocks("{$padding} sus"), $symbol);
            $this->assertTrue(WordFilter::matchesAny("{$padding} salak"), $symbol);

            $masked = WordFilter::mask("{$padding} salak");
            $this->assertIsString($masked, $symbol);
            $this->assertStringEndsWith(' *****', $masked, $symbol);
        }

        // Uzun ama masum dizi engellenmez ve olduğu gibi kalır
        $innocent = str_repeat('!', 5000).' harika video';
        $this->assertFalse(WordFilter::blocks($innocent));
        $this->assertSame($innocent, WordFilter::mask($innocent));
    }

    public function test_word_filter_leaves_innocent_text_alone(): void
    {
        BannedWord::create(['word' => 'ama', 'action' => BannedWordAction::Mask]);
        BannedWord::create(['word' => 'sik', 'action' => BannedWordAction::Block]);
        BannedWord::create(['word' => 'aptal*', 'action' => BannedWordAction::Mask]);

        // Başka kelimenin içinde, boşlukla ayrılmış kısa kelime, Türkçe ı/i ayrımı
        foreach (['tamam', 'amaç', 'a mantık', 'kaptan', 'Sık sık gelirim', 'SIK SIK', 'sıkıcı', 'Ama gerçekten'] as $text) {
            $this->assertFalse(WordFilter::blocks($text), $text);
        }

        $this->assertSame('tamam, *** kaptan', WordFilter::mask('tamam, ama kaptan'));
        $this->assertSame('Sık sık gelirim', WordFilter::mask('Sık sık gelirim'));
        $this->assertTrue(WordFilter::blocks('SİK'));
        $this->assertTrue(WordFilter::blocks('s1k'));
    }

    public function test_scan_applies_new_words_to_existing_content(): void
    {
        $video = $this->videoOf(User::factory()->create(), ['title' => 'Aptal başlık', 'description' => 'Temiz açıklama']);
        $channel = $video->channel;
        $channel->forceFill(['name' => 'Yasak Kanal', 'description' => 'Burası yasak bölge'])->saveQuietly();
        $comment = Comment::factory()->for($video)->for(User::factory())->create(['content' => 'Bu video a.p.t.a.l işi']);
        $editedAt = $comment->updated_at;

        // Kelimeler içerik yazıldıktan sonra listeye eklenir
        BannedWord::create(['word' => 'aptal*', 'action' => BannedWordAction::Mask]);
        BannedWord::create(['word' => 'yasak', 'action' => BannedWordAction::Block]);

        $this->artisan('moderation:scan')
            ->expectsOutputToContain('Adında yasaklı kelime olan 1 kanal var')
            ->assertSuccessful();

        $comment->refresh();
        $this->assertSame('Bu video ********* işi', $comment->content);
        // "(düzenlendi)" görünmesin
        $this->assertTrue($comment->updated_at->eq($editedAt));
        $this->assertSame('***** başlık', $video->fresh()->title);
        $this->assertSame('Temiz açıklama', $video->fresh()->description);
        // "Engelle" kelimesi eski içerikte yıldızlanır; kanal adı benzersiz olduğu için değişmez
        $this->assertSame('Burası ***** bölge', $channel->fresh()->description);
        $this->assertSame('Yasak Kanal', $channel->fresh()->name);

        // Liste değişmediyse zamanlanmış tarama bir şey yapmaz; değişince yeniden tarar
        $this->artisan('moderation:scan --if-changed')->expectsOutputToContain('değişmedi')->assertSuccessful();
        BannedWord::create(['word' => 'temiz', 'action' => BannedWordAction::Mask]);
        $this->artisan('moderation:scan --if-changed')->assertSuccessful();
        $this->assertSame('***** açıklama', $video->fresh()->description);
    }

    public function test_comments_and_video_details_are_masked_or_rejected(): void
    {
        BannedWord::create(['word' => 'aptal*', 'action' => BannedWordAction::Mask]);
        BannedWord::create(['word' => 'yasak', 'action' => BannedWordAction::Block]);
        $owner = User::factory()->create();
        $video = $this->videoOf($owner);
        $user = User::factory()->create();
        Channel::factory()->for($user)->create();

        $this->actingAs($user)->postJson(route('comments.store', $video), ['text' => 'Çok yasak bir şey'])
            ->assertJsonValidationErrors(['text' => 'uygunsuz']);

        $this->actingAs($user)->postJson(route('comments.store', $video), ['text' => 'Aptalca bir video'])
            ->assertCreated()
            ->assertJsonPath('content', '******* bir video');

        $this->actingAs($owner)->put(route('channel-dashboard.videos.update', $video), ['title' => 'Yasak başlık'])
            ->assertSessionHasErrors('title');

        $video->update(['title' => 'Aptal başlık']);
        $this->assertSame('***** başlık', $video->fresh()->title);
    }
}

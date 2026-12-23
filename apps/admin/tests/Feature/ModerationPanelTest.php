<?php

namespace Tests\Feature;

use App\Enums\BannedWordAction;
use App\Enums\ReportStatus;
use App\Filament\Resources\BannedWords\Pages\ManageBannedWords;
use App\Filament\Resources\Reports\Pages\ManageReports;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Filament\Resources\Videos\Pages\ManageVideos;
use App\Models\Site\BannedWord;
use App\Enums\AuditAction;
use App\Filament\Resources\ActivityLogs\Pages\ManageActivityLogs;
use App\Models\ActivityLog;
use App\Models\Site\Channel;
use App\Models\Site\Comment;
use App\Models\Site\Report;
use App\Models\Site\User as SiteUser;
use App\Models\Site\Video;
use App\Models\User;
use App\Support\Audit;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesSiteSchema;
use Tests\TestCase;

/**
 * Panelin moderasyon ekranları ve işlem geçmişi. Sitenin tabloları: Tests\Concerns\CreatesSiteSchema.
 */
class ModerationPanelTest extends TestCase
{
    use CreatesSiteSchema, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSiteSchema();
    }

    private function siteUser(string $name = 'Ayşe'): SiteUser
    {
        return SiteUser::create(['name' => $name, 'email' => strtolower($name).uniqid().'@example.com']);
    }

    private function video(array $attributes = []): Video
    {
        $channel = Channel::create(['user_id' => $this->siteUser('Kanal')->id, 'name' => 'Kanal', 'identifier' => 'kanal'.uniqid()]);

        return Video::create(['channel_id' => $channel->id, 'title' => 'Bir video', ...$attributes]);
    }

    private function report(Video|Comment $reportable, ?SiteUser $reporter = null): Report
    {
        return Report::create([
            'user_id' => ($reporter ?? $this->siteUser())->id,
            // Sitedeki sınıf adı ("App\Models\Video") morph eşlemesiyle yazılır
            'reportable_type' => $reportable->getMorphClass(),
            'reportable_id' => $reportable->id,
            'reason' => 'spam',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['email' => 'yonetici@example.com']);
    }

    public function test_reportable_types_match_the_site_class_names(): void
    {
        $this->assertSame('App\Models\Video', (new Video)->getMorphClass());
        $this->assertSame('App\Models\Comment', (new Comment)->getMorphClass());
    }

    public function test_guests_are_sent_to_login_and_admins_see_all_pages(): void
    {
        $this->get('/')->assertRedirect('/admin');
        $this->get('/admin/reports')->assertRedirect('/admin/login');

        $this->actingAs($this->admin());

        foreach (['/admin', '/admin/reports', '/admin/videos', '/admin/users', '/admin/banned-words', '/admin/activity-logs', '/admin/logs'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_dismissing_closes_every_pending_report_for_the_content(): void
    {
        $this->actingAs($this->admin());
        $video = $this->video();
        $first = $this->report($video);
        $second = $this->report($video);

        Livewire::test(ManageReports::class)
            ->assertCanSeeTableRecords([$first, $second])
            ->callAction(TestAction::make('dismiss')->table($first))
            ->assertHasNoErrors();

        foreach ([$first, $second] as $report) {
            $report->refresh();
            $this->assertSame(ReportStatus::Dismissed, $report->status);
            $this->assertSame('yonetici@example.com', $report->resolved_by);
        }
    }

    public function test_blocking_and_unblocking_a_reported_video(): void
    {
        $this->actingAs($this->admin());
        $video = $this->video();
        $report = $this->report($video);

        Livewire::test(ManageReports::class)
            ->callAction(TestAction::make('blockVideo')->table($report));

        $this->assertNotNull($video->fresh()->blocked_at);
        $this->assertSame(ReportStatus::Resolved, $report->fresh()->status);

        Livewire::test(ManageReports::class)
            ->filterTable('status', null)
            ->callAction(TestAction::make('unblockVideo')->table($report));

        $this->assertNull($video->fresh()->blocked_at);
    }

    public function test_deleting_a_reported_comment_removes_its_replies_and_closes_their_reports(): void
    {
        $this->actingAs($this->admin());
        $video = $this->video();
        $author = $this->siteUser('Yazar');
        $comment = Comment::create(['user_id' => $author->id, 'video_id' => $video->id, 'content' => 'Kötü yorum']);
        $reply = Comment::create(['user_id' => $author->id, 'video_id' => $video->id, 'comment_id' => $comment->id, 'content' => 'Yanıt']);
        $report = $this->report($comment);
        $replyReport = $this->report($reply);
        $voter = $this->siteUser('Oy');
        $site = DB::connection('site');
        foreach ([$comment, $reply] as $voted) {
            $site->table('votes')->insert(['id' => (string) Str::ulid(), 'voteable_type' => 'App\Models\Comment', 'voteable_id' => $voted->id, 'type' => 'up', 'user_id' => $voter->id]);
            $site->table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => 'like', 'notifiable_type' => 'App\Models\User', 'notifiable_id' => $author->id, 'video_id' => $video->id, 'comment_id' => $voted->id, 'data' => json_encode(['subject_id' => $voted->id])]);
        }
        // Başka bir içeriğe ait oy ve bildirim kalır
        $site->table('votes')->insert(['id' => (string) Str::ulid(), 'voteable_type' => 'App\Models\Video', 'voteable_id' => $video->id, 'type' => 'up', 'user_id' => $voter->id]);
        $site->table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => 'like', 'notifiable_type' => 'App\Models\User', 'notifiable_id' => $author->id, 'video_id' => $video->id, 'data' => json_encode(['subject_id' => $video->id])]);

        Livewire::test(ManageReports::class)
            ->callAction(TestAction::make('deleteComment')->table($report));

        $this->assertNull(Comment::find($comment->id));
        $this->assertNull(Comment::find($reply->id));
        // Polimorfik oylar ve beğeni bildirimleri yorumla birlikte gider
        $this->assertSame(['App\Models\Video'], $site->table('votes')->pluck('voteable_type')->all());
        $this->assertSame([$video->id], $site->table('notifications')->pluck('data')->map(fn ($data) => json_decode($data, true)['subject_id'])->all());
        $this->assertSame(ReportStatus::Resolved, $replyReport->fresh()->status);
        $this->assertSame('Silinmiş içerik', $report->fresh()->load('reportable')->contentPreview());
    }

    public function test_videos_page_can_block_without_a_report(): void
    {
        $this->actingAs($this->admin());
        $video = $this->video();

        Livewire::test(ManageVideos::class)
            ->assertCanSeeTableRecords([$video])
            ->callAction(TestAction::make('block')->table($video));

        $this->assertNotNull($video->fresh()->blocked_at);
    }

    public function test_users_can_be_banned_for_a_period_and_unbanned(): void
    {
        $this->actingAs($this->admin());
        $user = $this->siteUser('Spamcı');

        Livewire::test(ManageUsers::class)
            ->assertCanSeeTableRecords([$user])
            ->callAction(TestAction::make('ban')->table($user), data: ['duration' => '7', 'reason' => 'Spam yorumlar', 'block_videos' => false])
            ->assertHasNoActionErrors();

        $user->refresh();
        $this->assertTrue($user->isBanned());
        $this->assertSame('Spam yorumlar', $user->activeBan->reason);
        $this->assertSame('yonetici@example.com', $user->activeBan->banned_by);
        $this->assertTrue($user->activeBan->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));

        // Neden zorunlu
        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('unban')->table($user))
            ->callAction(TestAction::make('ban')->table($user), data: ['duration' => '1', 'reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        $this->assertFalse($user->fresh()->isBanned());
        $this->assertNull($user->fresh()->activeBan);
        // Kaldırılan yasak geçmişte kalır
        $this->assertSame('yonetici@example.com', $user->bans()->first()->lifted_by);
    }

    public function test_permanent_ban_can_remove_the_channels_videos(): void
    {
        $this->actingAs($this->admin());
        $video = $this->video();
        $otherVideo = $this->video();
        $owner = $video->channel->user;

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('ban')->table($owner), data: ['duration' => 'permanent', 'reason' => 'Telif', 'block_videos' => true])
            ->assertHasNoActionErrors();

        $this->assertNull($owner->fresh()->activeBan->expires_at);
        $this->assertTrue($owner->fresh()->isBanned());
        $this->assertNotNull($video->fresh()->blocked_at);
        // Başka kanalların videoları etkilenmez
        $this->assertNull($otherVideo->fresh()->blocked_at);
        $this->assertSame(1, SiteUser::banned()->count());
    }

    public function test_ban_can_hide_comments_and_unban_brings_them_back(): void
    {
        $this->actingAs($this->admin());
        $video = $this->video();
        $author = $this->siteUser('Yazar');
        $other = $this->siteUser('Başkası');
        $comments = collect(['Bir', 'İki'])->map(fn (string $content) => Comment::create(['user_id' => $author->id, 'video_id' => $video->id, 'content' => $content]));
        $othersComment = Comment::create(['user_id' => $other->id, 'video_id' => $video->id, 'content' => 'Başkasının yorumu']);
        $report = $this->report($comments[0]);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('ban')->table($author), data: ['duration' => '7', 'reason' => 'Taciz', 'hide_comments' => true])
            ->assertHasNoActionErrors();

        $comments->each(fn (Comment $comment) => $this->assertTrue($comment->fresh()->isHidden()));
        $this->assertFalse($othersComment->fresh()->isHidden());
        // Gizlenen yoruma gelen şikayet kapanır
        $this->assertSame(ReportStatus::Resolved, $report->fresh()->status);

        // Yasak kaldırılırken "geri getir" varsayılan olarak açık
        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('unban')->table($author))
            ->assertHasNoActionErrors();

        $comments->each(fn (Comment $comment) => $this->assertFalse($comment->fresh()->isHidden()));
    }

    public function test_unban_can_keep_comments_hidden(): void
    {
        $this->actingAs($this->admin());
        $author = $this->siteUser('Yazar');
        $comment = Comment::create(['user_id' => $author->id, 'video_id' => $this->video()->id, 'content' => 'Yorum']);
        $author->ban(null, 'Spam');
        $author->hideComments();

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('unban')->table($author), data: ['restore_comments' => false]);

        $this->assertFalse($author->fresh()->isBanned());
        $this->assertTrue($comment->fresh()->isHidden());
    }

    public function test_expired_ban_is_not_active(): void
    {
        $user = $this->siteUser();
        $user->ban(now()->subMinute(), 'Eski yasak');

        $this->assertFalse($user->fresh()->isBanned());
        $this->assertSame(0, SiteUser::banned()->count());
    }

    public function test_report_author_can_be_banned_from_reports(): void
    {
        $this->actingAs($this->admin());
        $video = $this->video();
        $author = $this->siteUser('Yazar');
        $comment = Comment::create(['user_id' => $author->id, 'video_id' => $video->id, 'content' => 'Taciz']);
        $commentReport = $this->report($comment);
        $videoReport = $this->report($video);

        Livewire::test(ManageReports::class)
            ->callAction(TestAction::make('banAuthor')->table($commentReport), data: ['duration' => '30', 'reason' => 'Taciz'])
            ->callAction(TestAction::make('banAuthor')->table($videoReport), data: ['duration' => '1', 'reason' => 'Spam'])
            ->assertHasNoActionErrors();

        // Yorumda yazan, videoda kanal sahibi yasaklanır
        $this->assertTrue($author->fresh()->isBanned());
        $this->assertTrue($video->channel->user->fresh()->isBanned());
        $this->assertSame('Spam', $video->channel->user->fresh()->activeBan->reason);
    }

    // ---- İşlem geçmişi ----

    public function test_moderation_actions_are_written_to_the_activity_log(): void
    {
        $this->actingAs($this->admin());
        $video = $this->video(['title' => 'Kural dışı video']);
        $author = $this->siteUser('Yazar');
        $comment = Comment::create(['user_id' => $author->id, 'video_id' => $video->id, 'content' => 'Kötü yorum']);
        Comment::create(['user_id' => $author->id, 'video_id' => $video->id, 'comment_id' => $comment->id, 'content' => 'Yanıt']);

        Livewire::test(ManageReports::class)
            ->callAction(TestAction::make('dismiss')->table($this->report($video)))
            ->callAction(TestAction::make('blockVideo')->table($this->report($video)))
            ->callAction(TestAction::make('deleteComment')->table($this->report($comment)));
        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('ban')->table($author), data: ['duration' => '7', 'reason' => 'Spam', 'block_videos' => false, 'hide_comments' => true])
            ->callAction(TestAction::make('unban')->table($author));

        $logs = ActivityLog::orderBy('id')->get();
        $this->assertSame(
            [AuditAction::ReportDismissed, AuditAction::VideoBlocked, AuditAction::CommentDeleted, AuditAction::UserBanned, AuditAction::UserUnbanned],
            $logs->pluck('action')->all(),
        );
        $logs->each(fn (ActivityLog $log) => $this->assertSame('yonetici@example.com', $log->admin_email));

        [$dismissed, $blocked, $deleted, $banned] = $logs;
        $this->assertSame('Kural dışı video', $dismissed->subject_label);
        $this->assertSame("http://site.test/view?v={$video->id}", $dismissed->subject_url);
        $this->assertSame('Spam veya yanıltıcı', $dismissed->properties['report_reason']);
        $this->assertSame('video', $blocked->subject_type);
        // Silinen yorum: başlık ve yanıt sayısı silmeden önceki halinden
        $this->assertSame('Kötü yorum', $deleted->subject_label);
        $this->assertSame(1, $deleted->properties['replies']);
        $this->assertSame('7 gün · Neden: Spam', $banned->summary());
        $this->assertSame('Yazar ('.$author->email.')', $banned->subject_label);

        // Videolar ekranından kaldırma ayrıca işaretlenir
        Livewire::test(ManageVideos::class)->callAction(TestAction::make('block')->table($this->video()));
        $this->assertSame('Videolar', ActivityLog::latest('id')->first()->properties['via']);
    }

    public function test_banned_word_changes_are_logged_with_old_and_new_values(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(ManageBannedWords::class)
            ->callAction('create', data: ['word' => 'aptal*', 'action' => BannedWordAction::Mask->value]);
        $word = BannedWord::first();
        Livewire::test(ManageBannedWords::class)
            ->callAction(TestAction::make('edit')->table($word), data: ['word' => 'aptal*', 'action' => BannedWordAction::Block->value])
            ->callAction(TestAction::make('delete')->table($word));

        $logs = ActivityLog::orderBy('id')->get();
        $this->assertSame([AuditAction::BannedWordCreated, AuditAction::BannedWordUpdated, AuditAction::BannedWordDeleted], $logs->pluck('action')->all());
        $this->assertSame('Eylem: Yıldızla → Engelle', $logs[1]->summary());
        $this->assertSame('aptal*', $logs[2]->subject_label);
    }

    public function test_admin_logins_logouts_and_failed_attempts_are_logged_without_passwords(): void
    {
        $admin = User::factory()->create(['email' => 'yonetici@example.com', 'password' => 'dogru-parola']);

        Auth::attempt(['email' => 'yonetici@example.com', 'password' => 'yanlis-parola']);
        Auth::attempt(['email' => 'yonetici@example.com', 'password' => 'dogru-parola']);
        Auth::logout();

        $logs = ActivityLog::orderBy('id')->get();
        $this->assertSame([AuditAction::AdminLoginFailed, AuditAction::AdminLogin, AuditAction::AdminLogout], $logs->pluck('action')->all());
        $this->assertNull($logs[0]->user_id);
        $this->assertSame('yonetici@example.com', $logs[0]->admin_email);
        $this->assertSame($admin->id, $logs[1]->user_id);
        $this->assertStringNotContainsString('parola', ActivityLog::query()->toBase()->get()->toJson());
    }

    public function test_activity_log_is_read_only(): void
    {
        $this->actingAs($this->admin());
        $log = Audit::log(AuditAction::VideoBlocked, $this->video(), ['via' => 'Videolar']);

        Livewire::test(ManageActivityLogs::class)
            ->assertCanSeeTableRecords([$log])
            ->assertActionVisible(TestAction::make('view')->table($log))
            ->assertActionDoesNotExist(TestAction::make('edit')->table($log))
            ->assertActionDoesNotExist(TestAction::make('delete')->table($log));
    }

    public function test_banned_words_are_normalized_and_unique(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(ManageBannedWords::class)
            ->callAction('create', data: ['word' => '  Çirkin*  ', 'action' => BannedWordAction::Block->value])
            ->assertHasNoActionErrors();

        $word = BannedWord::first();
        $this->assertSame('çirkin*', $word->word);
        $this->assertSame(BannedWordAction::Block, $word->action);
        $this->assertSame('ıı i', BannedWord::normalize('II   İ'));

        Livewire::test(ManageBannedWords::class)
            ->callAction('create', data: ['word' => 'çirkin*', 'action' => BannedWordAction::Mask->value])
            ->assertHasActionErrors(['word' => 'unique']);
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\ApplicationLogs;
use App\Models\User;
use App\Support\LogReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\Concerns\CreatesSiteSchema;
use Tests\TestCase;

class ApplicationLogsTest extends TestCase
{
    use CreatesSiteSchema, RefreshDatabase;

    private string $logs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSiteSchema();

        // Sitenin log klasörü yerine geçici bir klasör
        $this->logs = storage_path('framework/testing/site-logs');
        File::ensureDirectoryExists($this->logs);
        File::cleanDirectory($this->logs);
        config(['site.log_path' => $this->logs]);

        File::put($this->logs.'/laravel.log', implode("\n", [
            '[2026-10-14 09:00:00] local.INFO: Bilgi mesajı',
            '[2026-10-14 09:05:00] local.WARNING: Disk dolmak üzere {"free":"5%"}',
            '[2026-10-14 09:10:00] local.ERROR: Ödeme servisi yanıt vermedi {"exception":"[object] (RuntimeException(code: 0): Ödeme servisi yanıt vermedi at /app/Payment.php:42)',
            '[stacktrace]',
            '#0 /app/Http/Controller.php(10): pay()',
            '#1 {main}',
            '"}',
            '[2026-10-14 09:15:00] testing.ERROR: Testten gelen hata',
            '',
        ]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->logs);

        parent::tearDown();
    }

    public function test_unchanged_files_are_not_parsed_again_and_new_lines_are_picked_up(): void
    {
        $file = $this->logs.'/laravel.log';
        $this->assertCount(4, LogReader::entries('web'));

        // Boyutu ve değişiklik zamanı aynı kalan dosya önbellekten okunur
        $mtime = filemtime($file);
        File::put($file, str_replace('Bilgi', 'Bilgo', File::get($file)));
        touch($file, $mtime);
        $this->assertTrue(LogReader::entries('web')->contains('message', 'Bilgi mesajı'));

        // Dosyaya yazıldı: yeniden okunur
        File::append($file, "[2026-10-14 09:20:00] local.INFO: Yeni kayıt\n");
        $entries = LogReader::entries('web');
        $this->assertCount(5, $entries);
        $this->assertTrue($entries->contains('message', 'Yeni kayıt'));
    }

    public function test_reader_splits_entries_with_their_stack_traces(): void
    {
        $entries = LogReader::entries('web')->values();

        $this->assertCount(4, $entries);
        // En yeni önce
        $this->assertSame('Testten gelen hata', $entries[0]['message']);
        $this->assertSame('testing', $entries[0]['env']);

        $error = $entries[1];
        $this->assertSame('error', $error['level']);
        // Listede yalnızca mesaj; bağlam ve stack trace ayrıntıda
        $this->assertSame('Ödeme servisi yanıt vermedi', $error['message']);
        $this->assertStringContainsString('#0 /app/Http/Controller.php(10): pay()', $error['details']);
        $this->assertStringNotContainsString('Testten gelen', $error['details']);
    }

    public function test_reader_only_reads_the_tail_of_large_files_and_skips_the_cut_entry(): void
    {
        // İlk kaydın gövdesi okuma sınırını aşar; okumaya onun ortasından başlanır
        File::put($this->logs.'/laravel.log',
            '[2026-10-14 08:00:00] local.ERROR: Çok uzun kayıt'."\n".str_repeat("x\n", LogReader::MAX_BYTES)
            .'[2026-10-14 08:30:00] local.ERROR: Son kayıt'."\n");

        $entries = LogReader::entries('web')->values();

        $this->assertCount(1, $entries);
        $this->assertSame('Son kayıt', $entries[0]['message']);
    }

    public function test_missing_log_folder_shows_no_entries(): void
    {
        config(['site.log_path' => $this->logs.'/yok']);

        $this->assertCount(0, LogReader::entries('web'));
    }

    public function test_page_filters_by_level_and_searches(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/logs')->assertOk()->assertSee('Ödeme servisi yanıt vermedi');

        Livewire::test(ApplicationLogs::class)
            ->assertSee('Disk dolmak üzere')
            ->filterTable('level', ['error'])
            ->assertSee('Ödeme servisi yanıt vermedi')
            ->assertDontSee('Disk dolmak üzere')
            ->filterTable('level', [])
            ->searchTable('Controller.php')
            ->assertSee('Ödeme servisi yanıt vermedi')
            ->assertDontSee('Bilgi mesajı');
    }

    public function test_details_modal_shows_the_stack_trace(): void
    {
        $this->actingAs(User::factory()->create());
        // Stack trace'i olan kayıt (en yeni hata "Testten gelen hata"nın stack trace'i yok)
        $error = LogReader::entries('web')->firstWhere('message', 'Ödeme servisi yanıt vermedi');

        Livewire::test(ApplicationLogs::class)
            ->mountAction(TestAction::make('details')->table($error['id']))
            ->assertActionMounted(TestAction::make('details')->table($error['id']))
            ->assertMountedActionModalSee('#0 /app/Http/Controller.php(10): pay()');
    }
}

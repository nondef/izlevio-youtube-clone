<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Models\Comment;
use App\Models\Video;
use App\Support\WordFilter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Yasaklı kelime listesi değişince (yönetim panelinden) eski içeriğe de uygular. Yeni içerik zaten
 * kaydedilirken süzülür; bu komut listeye sonradan eklenen kelimeler içindir.
 *
 * Yayındaki içerik geriye dönük reddedilemeyeceği için "Engelle" kelimeleri de yıldızlanır.
 * Değişiklikler updated_at'e dokunmaz: yorum "(düzenlendi)" görünmez, sıralamalar kaymaz.
 * Kanal adları benzersiz olduğundan değiştirilmez, yalnızca listelenir.
 */
class ScanBannedWords extends Command
{
    protected $signature = 'moderation:scan
        {--if-changed : Yalnızca liste son taramadan beri değiştiyse tara (zamanlanmış görev)}';

    protected $description = 'Yorumlarda, video başlık/açıklamalarında ve kanal açıklamalarında yasaklı kelimeleri yıldızlar';

    /** Son taranan listenin parmak izi */
    public const LAST_SCAN_KEY = 'banned-words:last-scan';

    private const CHUNK = 500;

    public function handle(): int
    {
        $fingerprint = WordFilter::fingerprint();

        if ($this->option('if-changed') && Cache::get(self::LAST_SCAN_KEY) === $fingerprint) {
            $this->components->info('Liste son taramadan beri değişmedi.');

            return self::SUCCESS;
        }

        $counts = [
            // Gizlenen yorumlar da: yasak kalkıp geri getirildiklerinde temiz olsunlar
            'Yorum' => $this->scan(Comment::withHidden(), ['content']),
            'Video' => $this->scan(Video::query(), ['title', 'description']),
            'Kanal açıklaması' => $this->scan(Channel::query(), ['description']),
        ];

        foreach ($counts as $label => $count) {
            $this->components->twoColumnDetail($label, $count ? "<fg=yellow>{$count} güncellendi</>" : 'temiz');
        }

        $this->reportChannelNames();

        Cache::forever(self::LAST_SCAN_KEY, $fingerprint);

        return self::SUCCESS;
    }

    /**
     * @param  array<int, string>  $columns
     * @return int güncellenen kayıt sayısı
     */
    private function scan($query, array $columns): int
    {
        $updated = 0;

        // withCount gibi ek sütunlar gelmesin; yalnızca kimlik ve taranan sütunlar
        $query->select(['id', ...$columns])->lazyById(self::CHUNK)->each(function ($model) use ($columns, &$updated) {
            $changes = [];

            foreach ($columns as $column) {
                $masked = WordFilter::mask($model->{$column}, includeBlocked: true);

                if ($masked !== $model->{$column}) {
                    $changes[$column] = $masked;
                }
            }

            if ($changes) {
                // toBase(): model olayları ve updated_at devreye girmez; kapsamsız: gizli yorumlar da yazılır
                $model->newQueryWithoutScopes()->whereKey($model->getKey())->toBase()->update($changes);
                $updated++;
            }
        });

        return $updated;
    }

    /** Kanal adları benzersiz olduğundan değiştirilmez; yönetim incelesin diye listelenir */
    private function reportChannelNames(): void
    {
        $channels = Channel::query()
            ->select(['id', 'name', 'identifier'])
            ->lazyById(self::CHUNK)
            ->filter(fn (Channel $channel) => WordFilter::matchesAny($channel->name))
            ->values();

        if ($channels->isEmpty()) {
            return;
        }

        $this->newLine();
        $this->components->warn("Adında yasaklı kelime olan {$channels->count()} kanal var (adlar değiştirilmedi):");

        foreach ($channels as $channel) {
            $this->line("  @{$channel->identifier}  {$channel->name}");
        }
    }
}

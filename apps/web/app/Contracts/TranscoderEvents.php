<?php

namespace App\Contracts;

/**
 * Dönüştürme servisinin olay kuyruğu (Redis Streams): servis işin olaylarını
 * (başladı, ilerleme, bitti, başarısız) yazar, Laravel okur ve onaylar.
 *
 * Her olay: ['event' => 'job.completed', 'job_id' => '…', 'external_id' => '<video>', 'payload' => '{json}']
 */
interface TranscoderEvents
{
    /** Laravel'in tüketici grubunu (yoksa) oluşturur */
    public function ensureGroup(): void;

    /**
     * Yeni olayları okur; gelene kadar en fazla $blockMs bekler (0: beklemez).
     *
     * @return array<string, array<string, string>> olay kimliği => alanlar
     */
    public function read(string $consumer, int $count, int $blockMs): array;

    /**
     * Uzun süredir onaylanmamış (okuyan dinleyici çöktüğü ya da işleyemediği için
     * yarıda kalmış) olayları bu dinleyiciye alır.
     *
     * @return array<string, array<string, string>>
     */
    public function claimStale(string $consumer, int $minIdleMs, int $count): array;

    /** @param  string[]  $ids */
    public function ack(array $ids): void;
}

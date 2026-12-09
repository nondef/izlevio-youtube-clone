<?php

namespace App\Models\Site;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Sitenin (inertiajs-youtube-clone) veritabanındaki bir tablo. Şemanın sahibi site projesidir;
 * buradaki modeller yalnızca panelin ihtiyaç duyduğu alanları ve ilişkileri tanımlar.
 * Kimlikler sitedeki gibi ULID'dir.
 */
abstract class SiteModel extends Model
{
    use HasUlids;

    protected $connection = 'site';

    protected $guarded = [];
}

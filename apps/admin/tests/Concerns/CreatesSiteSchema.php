<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sitenin tabloları testte bellek içi sqlite'ta ("site" bağlantısı), panelin kullandığı sütunlarla kurulur.
 * Gerçek şemanın sahibi site projesidir (apps/web); orada moderasyon tablolarına sütun eklenirse burası da güncellenir.
 * Panelin her sayfası (menüdeki bekleyen şikayet rozeti) bu tablolara dokunduğu için sayfa açan her test kullanır.
 */
trait CreatesSiteSchema
{
    protected function createSiteSchema(): void
    {
        $schema = Schema::connection('site');

        $schema->create('users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('email');
            $table->string('password')->nullable();
            $table->timestamps();
        });
        $schema->create('user_bans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('user_id');
            $table->text('reason');
            $table->string('banned_by')->nullable();
            $table->string('lifted_by')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('lifted_at')->nullable();
            $table->timestamps();
        });
        $schema->create('channels', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('user_id');
            $table->string('name');
            $table->string('identifier');
            $table->timestamps();
        });
        $schema->create('videos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('channel_id');
            $table->string('title');
            $table->bigInteger('view_count')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamp('blocked_at')->nullable();
            $table->timestamps();
        });
        $schema->create('comments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('user_id');
            $table->ulid('video_id');
            $table->ulid('comment_id')->nullable();
            $table->text('content');
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();
        });
        $schema->create('reports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('user_id');
            $table->ulidMorphs('reportable');
            $table->string('reason', 30);
            $table->text('details')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
        $schema->create('banned_words', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('word', 100)->unique();
            $table->string('action', 10)->default('mask');
            $table->timestamps();
        });
        $schema->create('votes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulidMorphs('voteable');
            $table->string('type', 10);
            $table->ulid('user_id');
            $table->timestamps();
        });
        $schema->create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->ulidMorphs('notifiable');
            $table->ulid('actor_id')->nullable()->index();
            $table->ulid('video_id')->nullable()->index();
            $table->ulid('comment_id')->nullable()->index();
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }
}

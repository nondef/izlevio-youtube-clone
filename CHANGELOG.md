# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.0.0-beta.1] - 2026-12-23

First 2.0 beta for testing. Use a separate environment and back up existing data before testing upgrades.

There is no migration path from 1.0.0 yet: v1 databases and video files are not
converted. Start with a fresh installation.

### ⚠ BREAKING CHANGES

- The repository is now a monorepo. The Laravel application no longer lives at
  the project root; it has moved to `apps/web`. Each app has its own
  `composer.json`, `package.json`, `.env`, `vendor` and `node_modules`.
- Upgraded to Laravel 13, PHP 8.4, Inertia 3, Tailwind CSS 4 and Vite 8.
- Video processing moved out of Laravel queue jobs (`ConvertForStreaming`,
  `CreateVideoThumbnail`) into the standalone `services/transcoder` service.
- Video files are now stored in S3-compatible object storage (SeaweedFS by
  default) instead of the local disk.

### Added

#### Monorepo & tooling
- New layout: `apps/web`, `apps/admin`, `services/transcoder`, `tools/load-test`, `docs`.
- `run.sh` / `run.cmd` helper with `setup`, `dev`, `services`, `db`, `migrate`,
  `test`, `scan`, `build` and `admin:user` commands.

#### Transcoder service (`services/transcoder`)
- Node.js service that transcodes uploads to adaptive HLS with FFmpeg.
- Redis Streams job/event queues, so no jobs or results are lost when either
  side is down; crash recovery via `XACK` / `XAUTOCLAIM` with heartbeats.
- Videos are split into time chunks; each chunk × quality is processed in
  parallel and can be spread across multiple instances (horizontal scaling).
- Priority queue for audio and the lowest quality, so a video becomes playable
  as soon as its first quality is ready.
- Docker Compose setup with Redis, SeaweedFS and the transcoder.

#### Admin panel (`apps/admin`)
- Turkish and English interface with a language switcher.
- Filament-based moderation panel connected to the site database.
- Manage users, videos, reports and banned words; ban users.
- Activity / audit log and an application log viewer.
- Moderation stats dashboard widget.

#### Web app (`apps/web`)
- Turkish and English interface with a saved language preference.
- Per-channel upload quotas, daily limits and storage capacity checks.
- Resumable direct-to-storage multipart uploads with an upload manager.
- Real-time transcoding progress and video status updates via Laravel Reverb.
- HLS playback with quality selection (hls.js).
- Playlists (public/private) and Watch Later.
- Watch progress / resume playback, "Up next" and playback queue.
- Watch history with pause and per-item hide.
- Subscription feed and "You" page.
- Notifications (new video, new comment, reply, like) with per-user preferences.
- Comment pinning and creator "heart".
- Video categories and tags; search results page.
- Video reporting and banned-word filtering (with `scan` command for existing content).
- Channel studio: video analytics, comment management, playlists, avatar color.
- Embeddable player and downloads page.
- Privacy settings, log out other browser sessions, account deletion.
- Two-factor authentication via Laravel Fortify.
- Banned users are logged out automatically.

#### Deployment
- Web app and admin panel Docker images run on PHP-FPM behind nginx (separate
  `nginx` build target), replacing `php artisan serve`; containers run as `www-data`.
- Kubernetes manifests with Kustomize (`k8s/base`, `k8s/overlays/local`): MySQL,
  Redis, SeaweedFS and the admin panel as StatefulSets; web, Reverb, queue,
  transcoder events, scheduler and transcoder as Deployments; migrations in an
  init container.
- nginx gateway that routes `izlevio.localhost`, `admin.`, `ws.` and `media.`
  hostnames to the site, panel, Reverb and SeaweedFS.
- `k8s:up`, `k8s:down`, `k8s:status` and `k8s:build` commands in `run.sh`.
- `TRUSTED_PROXIES` setting for running behind a proxy.

#### Testing & docs
- Frontend unit tests with Vitest and a translation check with `npm run i18n:check`.
- Playwright load test simulating concurrent uploads from real browsers (`tools/load-test`).
- Architecture docs for the video upload and processing pipeline (`docs/`).

### Changed
- Controllers grouped by feature (`Channel`, `ChannelDashboard`, `Comment`, `Feed`,
  `Interaction`, `Playlist`, `Search`, `Settings`, `Video`).
- Authorization moved to policies (`Channel`, `Comment`, `Playlist`, `Video`,
  `VideoUpload`).
- Added missing primary keys and indexes across tables.
- README rewritten for the new project structure.

### Security

- Hidden and moderated videos could still be played by anyone who already had
  their media URL, because HLS files were served straight from the publicly
  readable `media` bucket. HLS output now goes to a private `videos` bucket
  (`S3_VIDEOS_BUCKET`, local disk: `storage/app/private/videos`). Playlists are
  served by Laravel and every segment request is checked against
  `VideoPolicy::view`. Allowed requests are redirected to a short-lived signed
  URL (`VIDEO_SEGMENT_URL_TTL`, default 300 s); everyone else gets a 404. The
  generated thumbnail is copied to `media` so lists can still show it.
- A video removed by moderation could be made public again from the studio
  edit form, which skipped the check the visibility toggle already had.
- Logging out (or deleting the account) without a page reload kept the
  WebSocket subscribed to the previous user's private notification and studio
  channels. The client now leaves private channels on logout and leaves any
  channel once its last listener stops.
- The transcoder now restricts the protocols FFmpeg may use for a source video: a
  source read from a signed URL cannot open local files, and a local one cannot
  open network addresses.

### Fixed

- Transcoder: a slot waiting for new work when shutdown began could still start
  an FFmpeg job that nothing would stop, delaying shutdown until the pod was
  killed. The message is now left in the queue for the next instance.
- Offline downloads: when one segment failed, the other parallel requests kept
  writing to the cache after cleanup. They are now aborted and awaited first.
- Changing `VITE_*` values in `apps/web/.env` now rebuilds the frontend on
  `./run.sh up`; before, Docker reused the cached build.

### Known issues

- After switching the language, some texts stay in the previous language until the
  page is reloaded.
- Saving your own private video to a playlist fails with a generic error.

### Removed
- Root-level Laravel 10 application skeleton (`app/Http/Kernel.php`,
  `app/Console/Kernel.php`, `app/Exceptions/Handler.php`, legacy middleware).
- Local FFmpeg queue jobs `ConvertForStreaming` and `CreateVideoThumbnail`.

### Upgrading an existing 2.0 development installation

Back up the database and run `php artisan migrate` from `apps/web` before restarting workers.

1. Rebuild and restart the transcoder (it now writes to `videos`). Restart the
   Laravel queue worker and `transcoder:listen`.
2. Run `php artisan videos:move-hls-to-private-storage` once. It moves existing
   HLS output from `media` to `videos` and is safe to re-run. Existing videos
   will not play until this command has run.
3. With `STORAGE_DRIVER=fs`, point the transcoder's `OUTPUT_ROOT` to
   `apps/web/storage/app/private/videos`.
4. Regenerate the k6 load-test data (`tools/load-test`): the stored video URLs
   have changed.

## [1.0.0]

- Initial release: Laravel 10 + Inertia + Vue 3 YouTube clone with video upload,
  comments, likes, subscriptions, channel dashboard and search.

[2.0.0-beta.1]: https://github.com/nondef/izlevio-youtube-clone/releases/tag/v2.0.0-beta.1
[1.0.0]: https://github.com/nondef/izlevio-youtube-clone/releases/tag/v1.0.0

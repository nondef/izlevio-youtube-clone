<div align="center">

# Izlevio

**A self-hosted video sharing platform with scalable HLS transcoding, real-time updates and a built-in moderation panel.**

*Ölçeklenebilir HLS dönüştürme, anlık güncellemeler ve yerleşik moderasyon paneli sunan, kendi sunucunuzda çalışan video paylaşım platformu.*

[English](#english) · [Türkçe](#turkce)

![Version](https://img.shields.io/badge/version-2.0.0--beta.1-orange)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![Vue](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)
![Inertia](https://img.shields.io/badge/Inertia.js-3-9553E9)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![Filament](https://img.shields.io/badge/Filament-5-FDAE4B)
![Node.js](https://img.shields.io/badge/Node.js-22-339933?logo=nodedotjs&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-ready-2496ED?logo=docker&logoColor=white)
![Kubernetes](https://img.shields.io/badge/Kubernetes-Kustomize-326CE5?logo=kubernetes&logoColor=white)
![nginx](https://img.shields.io/badge/nginx-PHP--FPM-009639?logo=nginx&logoColor=white)

</div>

---

<a id="english"></a>

# English

**English** · [Türkçe](#turkce)

> [!WARNING]
> **v2.0.0-beta.1 is a pre-release for testing.** Don't use it in production. There is no migration path from v1 yet.

## Overview

Izlevio is a YouTube-style platform where users upload, watch and discuss videos. Version 2.0 turns the project into a monorepo with three cooperating parts:

- **Web app**: the site itself, built with Laravel, Inertia.js and Vue 3.
- **Transcoder**: a standalone Node.js service that converts uploads into adaptive HLS with FFmpeg and can be scaled horizontally.
- **Admin panel**: a Filament dashboard for moderating users, videos, comments and reports.

A native **mobile app** is planned but not part of this release.

Uploads go straight from the browser to object storage, transcoding happens outside the web request, and progress is pushed back to the browser in real time. A video becomes watchable as soon as its first quality is ready.

## Background

Izlevio started in 2023 as **v1.0.0**, built with Laravel 10, Inertia.js, Vue 3 and Tailwind CSS. Laravel 10 later reached end of life and stopped receiving security fixes, and so did Laravel 11 after it. That left v1 on an unsupported stack, so **v1 is now deprecated**.

**v2.0.0-beta.1** is a full rewrite. It skips Laravel 11 and 12 and goes straight to Laravel 13 and PHP 8.4. It also turns the project into a monorepo and rebuilds video processing as a separate, scalable service. The old code is still available under the [`v1.0.0`](https://github.com/nondef/izlevio-youtube-clone/tree/v1.0.0) tag.

## Highlights

### 🎬 Upload & playback
- Resumable multipart uploads sent **directly to S3-compatible storage**, with a background upload manager
- Adaptive **HLS streaming** with quality selection (hls.js)
- Playable from the first finished quality; higher qualities are added as they complete
- Live upload and transcoding progress over **WebSockets (Laravel Reverb)**
- Embeddable player and resume-where-you-left-off
- Per-channel upload quotas, daily limits and storage capacity checks

### ⚙️ Scalable transcoding
- Jobs and results flow through **Redis Streams**, so nothing is lost if a service restarts
- Each video is split into time chunks; every chunk × quality is processed **in parallel** across instances
- Priority lane for audio and the lowest quality for a fast first play
- Crash recovery with acknowledgements, heartbeats and automatic job reclaiming
- Scale with a single command: `docker compose up -d --scale transcoder=3`

### 👥 Community
- Comments with replies, likes, pinning and creator hearts
- Subscriptions, a subscription feed and notifications with per-user preferences
- Playlists (public or private), Watch Later and watch history
- Categories, tags and search (`Ctrl + K`)
- Turkish and English interface

### 📊 Channel studio
- Manage videos, visibility and metadata
- Per-video analytics
- Comment management, playlists and channel customization

### 🛡️ Moderation & security
- Filament admin panel for users, videos, reports and banned words
- Banned-word filtering for new and existing content
- User bans with automatic sign-out
- Audit log and an application log viewer
- Two-factor authentication, session management and account deletion

## Architecture

```mermaid
flowchart LR
    Browser["Browser<br/>(Vue 3 + Inertia)"]
    Web["Web app<br/>Laravel 13"]
    Admin["Admin panel<br/>Filament"]
    DB[("MySQL")]
    Redis[("Redis Streams")]
    S3[("SeaweedFS<br/>S3 storage")]
    Transcoder["Transcoder<br/>Node.js + FFmpeg"]
    Reverb["Reverb<br/>WebSockets"]

    Browser -- "pages & API" --> Web
    Browser -- "direct multipart upload" --> S3
    Browser -- "HLS playlists (access checked)" --> Web
    Browser -- "HLS segments (short-lived signed URLs)" --> S3
    Web --> DB
    Admin --> DB
    Web -- "transcode jobs" --> Redis
    Redis -- "jobs" --> Transcoder
    Transcoder -- "progress & results" --> Redis
    Redis -- "events" --> Web
    Transcoder -- "read source / write HLS" --> S3
    Web -- "status updates" --> Reverb
    Reverb -- "live progress" --> Browser
```

Detailed design notes are in [`docs/`](docs):
[upload & processing flow](docs/video-upload-processing-flow.md#english) ·
[scalable processing plan](docs/scalable-video-processing-plan.md#english) ·
[pipeline algorithms](docs/video-pipeline-algorithms.md#english)

## Project Structure

```
.
├── apps/
│   ├── web/            Laravel + Inertia + Vue site
│   ├── admin/          Filament moderation panel (uses the site database)
│   └── mobile/         Mobile app (coming soon)
├── services/
│   ├── database/       MySQL
│   └── transcoder/     HLS transcoding service (Redis, SeaweedFS, FFmpeg)
├── tools/
│   └── load-test/      Playwright load test for concurrent uploads
├── k8s/
│   ├── base/           Kubernetes manifests (Kustomize)
│   └── overlays/local/ Local cluster: image tags, hostnames, nginx gateway
├── docs/               Architecture documents
├── docker-compose.yml  Every service in one file (profiles: app = up, dev = up:dev)
└── run.sh / run.cmd    Project command runner
```

## Getting Started

### Requirements

| Mode | You need |
|---|---|
| Everything in Docker | Docker Desktop, Git (Git Bash on Windows) |
| Local development | The above, plus PHP 8.4, Composer and Node.js 22+ |
| Kubernetes | The Docker setup, plus a local cluster (Docker Desktop Kubernetes) and `kubectl` |

FFmpeg runs inside the transcoder container; you don't need to install it.

### Run everything in Docker

```bash
git clone https://github.com/nondef/izlevio-youtube-clone.git
cd izlevio-youtube-clone
./run.sh setup
./run.sh up
```

### Local development (with hot reload)

```bash
./run.sh setup
./run.sh migrate
./run.sh serve
```

In `serve` mode the web app, admin panel, Reverb, queue workers and Vite run in your console, while MySQL, Redis, SeaweedFS and the transcoder run in Docker. Both modes share the same data, so you can switch freely.

| Service | URL |
|---|---|
| Web app | http://localhost:8000 |
| Admin panel | http://localhost:8001/admin |

Create your first admin user with `./run.sh admin:user`.

In Docker, the web app and admin panel run on **PHP-FPM behind nginx**: nginx serves the compiled assets directly and passes only PHP requests to FPM.

> **Windows:** use `.\run` instead of `./run.sh` in PowerShell or cmd. It runs the script through Git Bash.

### Kubernetes (local cluster)

Enable Kubernetes in Docker Desktop (*Settings → Kubernetes*), then:

```bash
./run.sh setup
./run.sh k8s:up
```

`k8s:up` builds the images, creates Secrets from your `.env` files, applies `k8s/overlays/local` with Kustomize, and waits for every pod. Run it again after code changes; it rebuilds the images and restarts the app pods.

An nginx **gateway** (a `LoadBalancer` Service on `localhost:8088`, since port 80 is often taken by local servers like Herd or IIS) routes by hostname. `*.localhost` names resolve to your machine automatically, so you don't need to edit your hosts file:

| Hostname | Goes to |
|---|---|
| http://izlevio.localhost:8088 | Web app (nginx + PHP-FPM in each pod) |
| http://admin.izlevio.localhost:8088/admin | Admin panel |
| ws://ws.izlevio.localhost:8088 | Reverb (WebSockets) |
| http://media.izlevio.localhost:8088 | SeaweedFS: direct uploads, HLS and images |

What runs where:

- MySQL, Redis, SeaweedFS and the admin panel are StatefulSets with persistent volumes.
- The web app, Reverb, queue, transcoder events, scheduler and transcoder are Deployments.
- Migrations run in the web pod's init container.
- Scale transcoding with `kubectl -n izlevio scale deployment/transcoder --replicas=3`.

`./run.sh k8s:down` removes everything but keeps the volumes. To wipe everything, run `kubectl delete namespace izlevio`.

Things that work differently in Kubernetes:

- **Logs:** apps log to stdout; read them with `kubectl logs`. Because of this, the admin panel's *Application logs* page stays empty.
- **Cluster type:** in Docker Desktop, choose **Kubeadm**. Its *kind* option can't see locally built images. Other local clusters: the gateway port only works out of the box on Docker Desktop. With kind, load the images with `kind load docker-image` and run `cloud-provider-kind` for the gateway. With minikube, run `minikube tunnel`.

## Request Flow & Load Balancing

nginx and load balancing work differently in Docker Compose and Kubernetes. The short version: **in Compose, nginx balances the load; in Kubernetes, the Service does.**

### Docker Compose: nginx balances

```
Browser → web-nginx (localhost:8000) ──► web (PHP-FPM, :9000) ──► PHP workers (up to 16)
```

- **nginx** serves the compiled assets (`/build/...`) itself and passes every other request to PHP-FPM.
- **PHP-FPM** spreads the requests across its own worker processes.
- With a single `web` container there is nothing to balance between.

To balance across several PHP-FPM containers, scale `web` and restart nginx. nginx only looks up the container addresses when it starts, then sends requests to them in turn (round-robin):

```bash
docker compose --profile app up -d --scale web=3
docker compose --profile app restart web-nginx
```

Limits:

- New containers are only picked up after an nginx restart.
- A stopped container stays in the list, and nginx keeps retrying it.
- Requests can reach a container before it is ready.
- Scaling is manual; there is no autoscaling.

### Kubernetes: the Service balances, nginx routes

```
Browser (izlevio.localhost:8088)
   │
   ▼
① gateway Service (LoadBalancer)  — the way into the cluster
   │
   ▼
gateway pod (nginx)                — routes by hostname: site, panel, Reverb or media
   │
   ▼
② web Service (ClusterIP)          — balances across the pods
   ├──► web pod 1 (nginx + PHP-FPM)
   ├──► web pod 2 (nginx + PHP-FPM)
   └──► web pod 3 (nginx + PHP-FPM)
```

- **① LoadBalancer Service** (`k8s/base/gateway.yaml`) opens the cluster to the outside. Docker Desktop maps it to `localhost:8088`; in the cloud, the provider creates a real load balancer with a public IP.
- **Gateway nginx** doesn't balance the load. It only picks the right Service by hostname.
- **② ClusterIP Service** (`web`, `admin`, ...) gets a stable virtual IP and keeps track of every pod with a matching label. kube-proxy spreads new connections across the pods.
- Only **ready** pods receive traffic, meaning pods whose `readinessProbe` (`/up`) passes. A pod that is starting up or failing is skipped automatically.
- The **nginx inside each pod** only serves files and passes PHP requests to the PHP-FPM container next to it (`127.0.0.1:9000`).

Scale the site and watch the Service pick up the new pods, with no restarts:

```bash
kubectl -n izlevio scale deployment/web --replicas=3
kubectl -n izlevio get endpointslices -l kubernetes.io/service-name=web
```

`mysql` and `redis` are *headless* Services (`clusterIP: None`). Each runs a single pod and apps connect to it directly, so there is no load balancing.

### Background work: the Redis queue balances

The transcoder and queue workers don't receive requests through nginx or a Service. All copies pull jobs from the same Redis queue, and whichever copy is free takes the next job. This works the same way in Compose (`--scale transcoder=3`) and Kubernetes (`kubectl -n izlevio scale deployment/transcoder --replicas=3`).

### Summary

| | Docker Compose | Kubernetes |
|---|---|---|
| Balances site requests | nginx | Service (kube-proxy) |
| Notices new or removed copies | ❌ Only after an nginx restart | ✅ Automatically |
| Sends traffic only to ready copies | ❌ | ✅ |
| Restarts a hung container | ❌ (only a crashed one) | ✅ |
| Routes by hostname | Not needed; each app has its own port | Gateway nginx |
| Balances video and background jobs | Redis queue | Redis queue |

## Commands

| Command | Description |
|---|---|
| `./run.sh setup` | Install dependencies and create missing `.env` files |
| `./run.sh up` / `down` | Start / stop everything in Docker (data is kept) |
| `./run.sh up:dev` | Everything in Docker with live code: code is read from your folders, Vite runs in Docker (hot reload) |
| `./run.sh serve` | Local mode with hot reload (`serve:web`, `serve:admin` for one app) |
| `./run.sh migrate` | Run web and admin migrations |
| `./run.sh test [web\|admin\|transcoder]` | Run tests (all if no target is given) |
| `./run.sh logs [service...]` | Follow Docker logs |
| `./run.sh status` | Show URLs and container status |
| `./run.sh services up\|down\|logs\|ps` | Manage infrastructure (MySQL, Redis, SeaweedFS, transcoder) |
| `./run.sh db up\|down\|status\|logs` | Manage MySQL only |
| `./run.sh scan` | Apply the banned-word list to existing content |
| `./run.sh build` | Build the web frontend for production |
| `./run.sh admin:user` | Create an admin panel user |
| `./run.sh k8s:up` / `k8s:down` | Deploy to / remove from the local Kubernetes cluster (volumes are kept) |
| `./run.sh k8s:status` | Show pods and addresses in the cluster |
| `./run.sh k8s:build` | Only build the Kubernetes images (tag `k8s`) |

Run `./run.sh help` for the full list. Ports can be overridden, e.g. `ADMIN_PORT=8002 ./run.sh serve`.

## Configuration

- Each app has its own `.env`, created from `.env.example` by `./run.sh setup`.
- In Docker mode, container addresses (`DB_HOST=mysql`, `REDIS_HOST=redis`, `S3_ENDPOINT=http://storage:8333`, ...) are set in `docker-compose.yml`, so you don't need to edit `.env`.
- `VITE_*` values are compiled into the frontend; run `./run.sh up` again after changing them.
- `up` copies the code into the images, so changes need another `./run.sh up`. `up:dev` starts separate `-dev` containers that read the code from your folders: PHP changes apply on the next request and Vue/CSS changes instantly. `vendor/` and `node_modules/` come from the images (reading thousands of files from a Windows folder is slow), so run `./run.sh up:dev` again after changing `composer.lock` or `package-lock.json`. While `up:dev` runs it watches for changes and restarts the queue worker, Reverb and the transcoder event listener when PHP code changes.
- MySQL credentials live in `services/database/.env` and are only read when the database is first created.
- To use Cloudflare R2, AWS S3 or Backblaze B2 instead of SeaweedFS, change only the `S3_*` settings.
- In Kubernetes, the `.env` files become Secrets. Container addresses are set in `k8s/base/kustomization.yaml`, and public URLs and hostnames in `k8s/overlays/local`. Both take precedence over `.env`.

## Testing

```bash
./run.sh test              # web, admin and transcoder
./run.sh test transcoder   # a single target
```

`./run.sh test` doesn't include the frontend unit tests; run those with `npm test` in `apps/web`.

Unit and feature tests don't need a database. For load testing concurrent uploads in real browsers, see [`tools/load-test`](tools/load-test).

### Load testing site traffic (k6)

[k6](https://k6.io) scenarios in `tools/load-test/k6` simulate guests (`guest.js`: home, channels, search, watching with HLS) and signed-in users (`member.js`: feeds, notifications, watch history, likes). If k6 isn't installed, the `grafana/k6` Docker image is used.

1. Set `LOAD_TEST=true` in `apps/web/.env`. This turns off rate limits, since every virtual user comes from the same IP. It only works when `APP_ENV=local`.
2. Run:

```bash
cd tools/load-test
npm run k6:prepare                                    # demo users, videos and channels → k6/data.json
npm run k6 -- guest.js                                # smoke: a few users for 30 s
npm run k6 -- guest.js -e PROFILE=load -e VUS=100     # load | stress | spike
npm run k6 -- member.js -e PROFILE=load -e VUS=50
```

Live charts are at http://localhost:5665 while a test runs, and an HTML report is saved to `k6/results/`. Turn `LOAD_TEST` off again when you're done.

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for release notes. **v2.0.0-beta.1** is a pre-release for testing. The Laravel app moved from the repository root to `apps/web`.

---

<a id="turkce"></a>

# Türkçe

[English](#english) · **Türkçe**

> [!WARNING]
> **v2.0.0-beta.1 test amaçlı bir ön sürümdür.** Üretimde kullanmayın. v1'den veri geçişi henüz yok.

## Genel Bakış

Izlevio, kullanıcıların video yükleyip izlediği ve yorumladığı YouTube benzeri bir platformdur. 2.0 sürümüyle proje, birlikte çalışan üç parçadan oluşan bir monorepo'ya dönüştü:

- **Web uygulaması:** Laravel, Inertia.js ve Vue 3 ile geliştirilmiş sitenin kendisi.
- **Transcoder:** Yüklenen videoları FFmpeg ile HLS'e dönüştüren, yatay ölçeklenebilen bağımsız bir Node.js servisi.
- **Yönetim paneli:** Kullanıcıları, videoları, yorumları ve şikâyetleri denetlemek için Filament tabanlı bir panel.

Yerel bir **mobil uygulama** planlanıyor, ancak bu sürümde yer almıyor.

Videolar tarayıcıdan doğrudan nesne depolamaya yüklenir. Dönüştürme işi web isteğinin dışında yapılır ve ilerleme tarayıcıya anlık olarak iletilir. Video, ilk kalitesi hazır olur olmaz izlenebilir.

## Proje Geçmişi

Izlevio, 2023'te **v1.0.0** olarak Laravel 10, Inertia.js, Vue 3 ve Tailwind CSS ile geliştirildi. Laravel 10'un desteği daha sonra sona erdi ve güvenlik güncellemeleri kesildi. Ardından Laravel 11'in desteği de sona erdi. v1 artık desteklenmeyen bir altyapı üzerinde kaldığı için **kullanımdan kaldırıldı (deprecated)**.

**v2.0.0-beta.1** için uygulama baştan yazıldı. Laravel 11 ve 12 atlanarak doğrudan Laravel 13 ve PHP 8.4'e geçildi. Proje monorepo yapısına dönüştürüldü ve video işleme ayrı, ölçeklenebilir bir servis olarak yeniden kuruldu. Eski kod [`v1.0.0`](https://github.com/nondef/izlevio-youtube-clone/tree/v1.0.0) etiketinde duruyor.

## Öne Çıkanlar

### 🎬 Yükleme ve oynatma
- Kaldığı yerden devam edebilen, **doğrudan S3 uyumlu depolamaya** parçalı yükleme ve arka planda çalışan yükleme yöneticisi
- Kalite seçenekli **HLS akışı** (hls.js)
- İlk kalite biter bitmez oynatma; diğer kaliteler hazır oldukça eklenir
- **WebSocket (Laravel Reverb)** ile anlık yükleme ve dönüştürme ilerlemesi
- Gömülebilir oynatıcı ve kaldığı yerden izleme
- Kanal başına yükleme kotaları, günlük sınırlar ve depolama doluluğu denetimi

### ⚙️ Ölçeklenebilir dönüştürme
- İşler ve sonuçlar **Redis Streams** üzerinden akar; bir servis yeniden başlasa bile hiçbir şey kaybolmaz
- Her video zaman parçalarına bölünür; her parça × kalite, örnekler arasında **paralel** işlenir
- Hızlı ilk oynatma için ses ve en düşük kaliteye öncelikli kuyruk
- Onaylama, "hâlâ çalışıyorum" sinyali ve işi otomatik devralma ile çökmeye dayanıklılık
- Tek komutla ölçekleme: `docker compose up -d --scale transcoder=3`

### 👥 Topluluk
- Yanıt, beğeni, sabitleme ve kanal sahibi kalbi destekli yorumlar
- Abonelikler, abonelik akışı ve kullanıcı bazlı tercihli bildirimler
- Oynatma listeleri (herkese açık veya gizli), Daha Sonra İzle ve izleme geçmişi
- Kategoriler, etiketler ve arama (`Ctrl + K`)
- Türkçe ve İngilizce arayüz

### 📊 Kanal stüdyosu
- Videoları, görünürlüklerini ve bilgilerini yönetme
- Video bazlı analizler
- Yorum yönetimi, oynatma listeleri ve kanal özelleştirme

### 🛡️ Moderasyon ve güvenlik
- Kullanıcılar, videolar, şikâyetler ve yasaklı kelimeler için Filament yönetim paneli
- Yeni ve mevcut içerik için yasaklı kelime filtresi
- Otomatik oturum kapatmalı kullanıcı yasaklama
- Denetim kaydı (audit log) ve uygulama log görüntüleyici
- İki adımlı doğrulama, oturum yönetimi ve hesap silme

## Mimari

```mermaid
flowchart LR
    Browser["Tarayıcı<br/>(Vue 3 + Inertia)"]
    Web["Web uygulaması<br/>Laravel 13"]
    Admin["Yönetim paneli<br/>Filament"]
    DB[("MySQL")]
    Redis[("Redis Streams")]
    S3[("SeaweedFS<br/>S3 depolama")]
    Transcoder["Transcoder<br/>Node.js + FFmpeg"]
    Reverb["Reverb<br/>WebSocket"]

    Browser -- "sayfalar ve API" --> Web
    Browser -- "doğrudan parçalı yükleme" --> S3
    Browser -- "HLS listeleri (izin denetimli)" --> Web
    Browser -- "HLS parçaları (kısa ömürlü imzalı adres)" --> S3
    Web --> DB
    Admin --> DB
    Web -- "dönüştürme işleri" --> Redis
    Redis -- "işler" --> Transcoder
    Transcoder -- "ilerleme ve sonuç" --> Redis
    Redis -- "olaylar" --> Web
    Transcoder -- "kaynağı oku / HLS yaz" --> S3
    Web -- "durum güncellemeleri" --> Reverb
    Reverb -- "anlık ilerleme" --> Browser
```

Ayrıntılı tasarım notları [`docs/`](docs) klasöründe:
[yükleme ve işleme akışı](docs/video-upload-processing-flow.md#turkce) ·
[ölçeklenebilir işleme planı](docs/scalable-video-processing-plan.md#turkce) ·
[işleme hattı algoritmaları](docs/video-pipeline-algorithms.md#turkce)

## Proje Yapısı

```
.
├── apps/
│   ├── web/            Laravel + Inertia + Vue sitesi
│   ├── admin/          Filament moderasyon paneli (sitenin veritabanını kullanır)
│   └── mobile/         Mobil uygulama (yakında)
├── services/
│   ├── database/       MySQL
│   └── transcoder/     HLS dönüştürme servisi (Redis, SeaweedFS, FFmpeg)
├── tools/
│   └── load-test/      Eşzamanlı yüklemeler için Playwright yük testi
├── k8s/
│   ├── base/           Kubernetes manifestleri (Kustomize)
│   └── overlays/local/ Yerel cluster: imaj etiketleri, alan adları, nginx gateway
├── docs/               Mimari belgeleri
├── docker-compose.yml  Tüm servisler tek dosyada (profiller: app = up, dev = up:dev)
└── run.sh / run.cmd    Proje komutları
```

## Başlarken

### Gereksinimler

| Kip | Gerekenler |
|---|---|
| Her şey Docker'da | Docker Desktop, Git (Windows'ta Git Bash) |
| Yerel geliştirme | Yukarıdakiler ve PHP 8.4, Composer, Node.js 22+ |
| Kubernetes | Docker kurulumu, yerel bir cluster (Docker Desktop Kubernetes) ve `kubectl` |

FFmpeg, transcoder konteynerinde çalışır; bilgisayarınıza kurmanız gerekmez.

### Her şeyi Docker'da çalıştırma

```bash
git clone https://github.com/nondef/izlevio-youtube-clone.git
cd izlevio-youtube-clone
./run.sh setup
./run.sh up
```

### Yerel geliştirme (canlı yenileme ile)

```bash
./run.sh setup
./run.sh migrate
./run.sh serve
```

`serve` kipinde web uygulaması, yönetim paneli, Reverb, kuyruk ve Vite konsolunuzda çalışır. MySQL, Redis, SeaweedFS ve transcoder ise Docker'da çalışır. İki kip aynı veriyi kullandığı için aralarında rahatça geçiş yapabilirsiniz.

| Servis | Adres |
|---|---|
| Web uygulaması | http://localhost:8000 |
| Yönetim paneli | http://localhost:8001/admin |

İlk yöneticiyi `./run.sh admin:user` ile oluşturun.

Docker'da web uygulaması ve yönetim paneli **nginx arkasında PHP-FPM** ile çalışır: nginx derlenmiş dosyaları kendisi verir, yalnızca PHP isteklerini FPM'e iletir.

> **Windows:** PowerShell veya cmd'de `./run.sh` yerine `.\run` yazın. Betik Git Bash üzerinden çalışır.

### Kubernetes (yerel cluster)

Docker Desktop'ta Kubernetes'i açın (*Settings → Kubernetes*), sonra:

```bash
./run.sh setup
./run.sh k8s:up
```

`k8s:up` imajları derler, `.env` dosyalarınızdan Secret'lar oluşturur, `k8s/overlays/local`'ı Kustomize ile uygular ve bütün pod'lar hazır olana kadar bekler. Kod değişince tekrar çalıştırın; imajları yeniden derler ve uygulama pod'larını yeniler.

Bir nginx **gateway** (`localhost:8088`'deki `LoadBalancer` Service; 80 portunu çoğu zaman Herd, IIS gibi yerel sunucular tutar) istekleri alan adına göre yönlendirir. `*.localhost` adresleri kendiliğinden bilgisayarınıza çözülür, hosts dosyasını değiştirmeniz gerekmez:

| Alan adı | Gittiği yer |
|---|---|
| http://izlevio.localhost:8088 | Web uygulaması (her pod'da nginx + PHP-FPM) |
| http://admin.izlevio.localhost:8088/admin | Yönetim paneli |
| ws://ws.izlevio.localhost:8088 | Reverb (WebSocket) |
| http://media.izlevio.localhost:8088 | SeaweedFS: doğrudan yüklemeler, HLS ve resimler |

Hangi parça nasıl çalışır:

- MySQL, Redis, SeaweedFS ve yönetim paneli kalıcı diskli StatefulSet'lerdir.
- Web uygulaması, Reverb, kuyruk, transcoder olayları, zamanlayıcı ve transcoder Deployment'tır.
- Migration'lar web pod'unun init container'ında çalışır.
- Dönüştürmeyi ölçeklemek için: `kubectl -n izlevio scale deployment/transcoder --replicas=3`.

`./run.sh k8s:down` her şeyi kaldırır ama diskleri tutar. Her şeyi silmek için `kubectl delete namespace izlevio` çalıştırın.

Kubernetes'te farklı çalışan şeyler:

- **Loglar:** Uygulamalar stdout'a yazar; `kubectl logs` ile okuyun. Bu yüzden paneldeki *Uygulama logları* sayfası boş kalır.
- **Cluster türü:** Docker Desktop'ta **Kubeadm**'i seçin. *kind* seçeneği yerelde derlenen imajları göremez. Diğer yerel cluster'lar: gateway portu yalnızca Docker Desktop'ta kendiliğinden çalışır. kind'da imajları `kind load docker-image` ile yükleyin ve gateway için `cloud-provider-kind` çalıştırın. minikube'de `minikube tunnel` çalıştırın.

## İstek Akışı ve Yük Dengeleme

nginx ve yük dengeleme Docker Compose'da ve Kubernetes'te farklı çalışır. Kısaca: **Compose'da yükü nginx dağıtır, Kubernetes'te Service dağıtır.**

### Docker Compose: yükü nginx dağıtır

```
Tarayıcı → web-nginx (localhost:8000) ──► web (PHP-FPM, :9000) ──► PHP işçileri (16'ya kadar)
```

- **nginx** derlenmiş dosyaları (`/build/...`) kendisi verir, diğer bütün istekleri PHP-FPM'e iletir.
- **PHP-FPM** istekleri kendi işçileri arasında paylaştırır.
- Tek bir `web` konteyneri varken dağıtılacak bir yer yoktur.

Yükü birden fazla PHP-FPM konteynerine dağıtmak için `web`'i çoğaltıp nginx'i yeniden başlatın. nginx konteyner adreslerini yalnızca açılırken öğrenir, sonra istekleri onlara sırayla (round-robin) gönderir:

```bash
docker compose --profile app up -d --scale web=3
docker compose --profile app restart web-nginx
```

Sınırları:

- Yeni konteynerler ancak nginx yeniden başlatılınca fark edilir.
- Kapanan bir konteyner listede kalır, nginx onu denemeye devam eder.
- İstekler konteyner hazır olmadan ona gidebilir.
- Ölçekleme elle yapılır, otomatik ölçekleme yoktur.

### Kubernetes: yükü Service dağıtır, nginx yönlendirir

```
Tarayıcı (izlevio.localhost:8088)
   │
   ▼
① gateway Service (LoadBalancer)  — cluster'a giriş kapısı
   │
   ▼
gateway pod'u (nginx)              — alan adına göre yön seçer: site, panel, Reverb ya da medya
   │
   ▼
② web Service (ClusterIP)          — pod'lar arasında dağıtır
   ├──► web pod 1 (nginx + PHP-FPM)
   ├──► web pod 2 (nginx + PHP-FPM)
   └──► web pod 3 (nginx + PHP-FPM)
```

- **① LoadBalancer Service** (`k8s/base/gateway.yaml`) cluster'ı dışarıya açar. Docker Desktop onu `localhost:8088`'e bağlar; bulutta sağlayıcı herkese açık IP'li gerçek bir load balancer oluşturur.
- **Gateway nginx** yük dağıtmaz. Yalnızca alan adına bakıp doğru Service'i seçer.
- **② ClusterIP Service** (`web`, `admin`...) sabit bir sanal IP alır ve etiketi eşleşen bütün pod'ları takip eder. kube-proxy yeni bağlantıları pod'lar arasında paylaştırır.
- Trafik yalnızca **hazır** pod'lara gider, yani `readinessProbe` kontrolü (`/up`) başarılı olanlara. Açılmakta olan ya da sorunlu bir pod kendiliğinden atlanır.
- **Her pod'un içindeki nginx** yalnızca dosyaları verir ve PHP isteklerini yanındaki PHP-FPM konteynerine (`127.0.0.1:9000`) iletir.

Siteyi çoğaltın ve Service'in yeni pod'ları fark ettiğini görün, hiçbir şey yeniden başlatılmadan:

```bash
kubectl -n izlevio scale deployment/web --replicas=3
kubectl -n izlevio get endpointslices -l kubernetes.io/service-name=web
```

`mysql` ve `redis` *headless* Service'lerdir (`clusterIP: None`). Her biri tek pod çalıştırır ve uygulamalar ona doğrudan bağlanır, yani yük dengeleme yoktur.

### Arka plan işleri: yükü Redis kuyruğu dağıtır

Transcoder ve kuyruk işçileri istekleri nginx ya da Service üzerinden almaz. Bütün kopyalar aynı Redis kuyruğundan iş çeker, boştaki kopya sıradaki işi alır. Bu Compose'da (`--scale transcoder=3`) ve Kubernetes'te (`kubectl -n izlevio scale deployment/transcoder --replicas=3`) aynı şekilde çalışır.

### Özet

| | Docker Compose | Kubernetes |
|---|---|---|
| Site isteklerini dağıtan | nginx | Service (kube-proxy) |
| Yeni ya da kapanan kopyaları fark etme | ❌ Ancak nginx yeniden başlatılınca | ✅ Kendiliğinden |
| Trafiği yalnızca hazır kopyalara gönderme | ❌ | ✅ |
| Takılan konteyneri yeniden başlatma | ❌ (yalnızca çökeni) | ✅ |
| Alan adına göre yönlendirme | Gerek yok, her uygulamanın kendi portu var | Gateway nginx |
| Video ve arka plan işlerini dağıtan | Redis kuyruğu | Redis kuyruğu |

## Komutlar

| Komut | Açıklama |
|---|---|
| `./run.sh setup` | Bağımlılıkları kurar, eksik `.env` dosyalarını oluşturur |
| `./run.sh up` / `down` | Docker'da her şeyi başlatır / durdurur (veriler kalır) |
| `./run.sh up:dev` | Her şey Docker'da, kod canlı: kod klasörlerinizden okunur, Vite Docker'da çalışır (anında yenileme) |
| `./run.sh serve` | Canlı yenilemeli yerel kip (tek uygulama için `serve:web`, `serve:admin`) |
| `./run.sh migrate` | Web ve panel migration'larını çalıştırır |
| `./run.sh test [web\|admin\|transcoder]` | Testleri çalıştırır (hedef verilmezse hepsi) |
| `./run.sh logs [servis...]` | Docker loglarını izler |
| `./run.sh status` | Adresleri ve konteyner durumlarını gösterir |
| `./run.sh services up\|down\|logs\|ps` | Altyapıyı yönetir (MySQL, Redis, SeaweedFS, transcoder) |
| `./run.sh db up\|down\|status\|logs` | Yalnızca MySQL'i yönetir |
| `./run.sh scan` | Yasaklı kelime listesini mevcut içeriğe uygular |
| `./run.sh build` | Web arayüzünü üretim için derler |
| `./run.sh admin:user` | Yönetim paneline kullanıcı ekler |
| `./run.sh k8s:up` / `k8s:down` | Yerel Kubernetes cluster'ına kurar / kaldırır (diskler kalır) |
| `./run.sh k8s:status` | Cluster'daki pod'ları ve adresleri gösterir |
| `./run.sh k8s:build` | Yalnızca Kubernetes imajlarını derler (`k8s` etiketi) |

Tüm liste için `./run.sh help`. Portlar değiştirilebilir, örneğin `ADMIN_PORT=8002 ./run.sh serve`.

## Yapılandırma

- Her uygulamanın kendi `.env` dosyası vardır; `./run.sh setup` bunları `.env.example`'dan oluşturur.
- Docker kipinde konteyner adresleri (`DB_HOST=mysql`, `REDIS_HOST=redis`, `S3_ENDPOINT=http://storage:8333`...) `docker-compose.yml` içinde ayarlıdır; `.env` dosyasını değiştirmeniz gerekmez.
- `VITE_*` değerleri arayüze derlenir; değiştirdikten sonra `./run.sh up` komutunu tekrar çalıştırın.
- `up` kodu imajlara kopyalar, bu yüzden değişiklikler için `./run.sh up` tekrar çalıştırılır. `up:dev` ise kodu klasörlerinizden okuyan ayrı `-dev` konteynerleri açar: PHP değişiklikleri bir sonraki istekte, Vue/CSS değişiklikleri anında yansır. `vendor/` ve `node_modules/` imajlardan gelir (Windows klasöründen binlerce dosya okumak yavaştır); `composer.lock` ya da `package-lock.json` değişince `./run.sh up:dev` tekrar çalıştırılır. `up:dev` açıkken değişiklikleri izler ve PHP kodu değişince kuyruk çalışanını, Reverb'i ve dönüştürme olayları dinleyicisini yeniden başlatır.
- MySQL kullanıcı bilgileri `services/database/.env` dosyasındadır ve yalnızca veritabanı ilk oluşturulurken okunur.
- SeaweedFS yerine Cloudflare R2, AWS S3 veya Backblaze B2 kullanmak için yalnızca `S3_*` ayarlarını değiştirmeniz yeterlidir.
- Kubernetes'te `.env` dosyaları Secret'a dönüşür. Konteyner içi adresler `k8s/base/kustomization.yaml`'da, herkese açık adresler ve alan adları `k8s/overlays/local`'da ayarlıdır. İkisi de `.env`'den önceliklidir.

## Testler

```bash
./run.sh test              # web, panel ve transcoder
./run.sh test transcoder   # tek hedef
```

`./run.sh test` arayüz birim testlerini kapsamaz; onları `apps/web` içinde `npm test` ile çalıştırın.

Birim ve özellik testleri veritabanı gerektirmez. Gerçek tarayıcılarla eşzamanlı yükleme testi için [`tools/load-test`](tools/load-test) klasörüne bakın.

### Site trafiği yük testi (k6)

`tools/load-test/k6` altındaki [k6](https://k6.io) senaryoları iki tür kullanıcıyı taklit eder. `guest.js` misafirleri (ana sayfa, kanallar, arama, HLS ile izleme), `member.js` ise giriş yapmış kullanıcıları (akışlar, bildirimler, izleme geçmişi, beğeni) canlandırır. k6 kurulu değilse `grafana/k6` Docker imajı kullanılır.

1. `apps/web/.env` içine `LOAD_TEST=true` ekleyin. Bütün sanal kullanıcılar aynı IP'den geldiği için bu ayar istek sınırlarını kapatır. Yalnızca `APP_ENV=local` iken etkilidir.
2. Çalıştırın:

```bash
cd tools/load-test
npm run k6:prepare                                    # demo kullanıcılar, videolar, kanallar → k6/data.json
npm run k6 -- guest.js                                # smoke: 30 sn boyunca birkaç kullanıcı
npm run k6 -- guest.js -e PROFILE=load -e VUS=100     # load | stress | spike
npm run k6 -- member.js -e PROFILE=load -e VUS=50
```

Test sürerken canlı grafikler http://localhost:5665 adresinde görünür. HTML rapor `k6/results/` klasörüne kaydedilir. İş bitince `LOAD_TEST` ayarını yeniden kapatın.

## Değişiklik Günlüğü

Sürüm notları için [CHANGELOG.md](CHANGELOG.md). **v2.0.0-beta.1** test amaçlı bir ön sürümdür. Laravel uygulaması depo kökünden `apps/web` klasörüne taşındı.

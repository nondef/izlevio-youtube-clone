#!/usr/bin/env bash
#
# Depo geneli komutlar: site (apps/web), panel (apps/admin), veritabanı (services/database),
# dönüştürme servisi (services/transcoder).
# Kullanım: ./run.sh <komut>   (komut listesi: ./run.sh help)
#
#   serve   Veritabanı ve servisler Docker'da; site ve panel bu konsolda (php artisan serve, Vite)
#   up      Her şey Docker'da (kökteki docker-compose.yml); kod imajlara kopyalanır
#   up:dev  Her şey Docker'da; değişen dosyalar konteynerlere kopyalanır, Vite Docker'da çalışır
#
set -euo pipefail

# Betik nereden çağrılırsa çağrılsın depo kökünde çalışır
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WEB="$ROOT/apps/web"
ADMIN="$ROOT/apps/admin"
TRANSCODER="$ROOT/services/transcoder"
DATABASE="$ROOT/services/database"

# Her şey kökteki tek docker-compose.yml'de; proje adı "izlevio"
COMPOSE_PROJECT=izlevio
# Profilsiz: yalnızca altyapı (serve)
COMPOSE=(docker compose -f "$ROOT/docker-compose.yml")
# up: kod imajlarda ("app" profili)
COMPOSE_APP=(docker compose -f "$ROOT/docker-compose.yml" --profile app)
# up:dev: kod bilgisayardaki klasörlerden, Vite Docker'da ("dev" profili)
COMPOSE_DEV=(docker compose -f "$ROOT/docker-compose.yml" --profile dev)
# Hepsi: durdurma, loglar
COMPOSE_ALL=(docker compose -f "$ROOT/docker-compose.yml" --profile app --profile dev)
# serve kipinde Docker'da çalışanlar
INFRA_SERVICES=(mysql redis storage transcoder)
# up kipinin uygulama konteynerleri (serve ve up:dev bunları durdurur; portlar ortak)
APP_SERVICES=(web-migrate web web-nginx web-reverb web-queue web-events web-scheduler admin admin-nginx)
# up:dev kipinin uygulama konteynerleri (serve ve up bunları durdurur)
DEV_SERVICES=(web-migrate-dev web-dev web-nginx-dev web-reverb-dev web-queue-dev web-events-dev
    web-scheduler-dev web-vite admin-dev admin-nginx-dev)

ADMIN_PORT="${ADMIN_PORT:-8001}"
# Adresler (özet ve hazır olma kontrolü için)
WEB_PORT="${WEB_PORT:-8000}"
VITE_PORT="${VITE_PORT:-5173}"
REVERB_PORT="${REVERB_PORT:-8080}"
# serve/up: site ve panelin açılması için en fazla bu kadar beklenir, sonra özet yazılır
READY_WAIT_SECONDS="${READY_WAIT_SECONDS:-180}"

# Kubernetes (k8s/): yerel overlay, namespace ve imaj etiketi
K8S_OVERLAY="$ROOT/k8s/overlays/local"
K8S_NAMESPACE=izlevio
K8S_TAG=k8s
# Gateway'deki alan adları (k8s/overlays/local/gateway.conf ile aynı olmalı)
K8S_DOMAIN=izlevio.localhost
# Gateway'in bilgisayardaki portu (k8s/overlays/local ile aynı olmalı; 80'i çoğu zaman Herd, IIS tutar)
K8S_PORT=8088

# Eski kurulum: depo dışındaki MySQL (C:\Users\user\mysql-docker) ve services/transcoder'ın kendi
# Compose projesi. Verileri ilk açılışta bir kez yeni volume'lara kopyalanır, eskiler silinmez.
LEGACY_MYSQL_CONTAINER="${LEGACY_MYSQL_CONTAINER:-mysql-container}"
LEGACY_VOLUMES=(
    "mysql-docker_mysql_data|izlevio_mysql-data|mysql-data"
    "transcoder_redis-data|izlevio_redis-data|redis-data"
    "transcoder_storage-data|izlevio_storage-data|storage-data"
)

bold=$'\e[1m'; dim=$'\e[2m'; red=$'\e[31m'; green=$'\e[32m'; reset=$'\e[0m'

step() { echo "${bold}==> $*${reset}"; }
fail() { echo "${red}$*${reset}" >&2; exit 1; }

require() {
    for tool in "$@"; do
        command -v "$tool" >/dev/null 2>&1 || fail "'$tool' not found. Install it and try again."
    done
}

# Laravel Herd gibi araçlar PHP'yi Windows'ta php.bat olarak sunar (içinde php.exe'nin yolu yazar).
# Git Bash .bat dosyalarını komut olarak bulmaz; bu durumda php.exe'nin klasörü PATH'e eklenir.
# composer da php'yi buradan bulur.
use_windows_php_bat() {
    command -v php >/dev/null 2>&1 && return 0
    command -v cmd.exe >/dev/null 2>&1 && command -v cygpath >/dev/null 2>&1 || return 0

    local bat exe
    bat="$(cmd.exe //c "where php.bat" 2>/dev/null | head -n 1 | tr -d '\r')"
    [ -n "$bat" ] || return 0
    exe="$(grep -oiE '"[^"]+\.exe"' "$(cygpath -u "$bat")" | head -n 1 | tr -d '"')"
    [ -n "$exe" ] && [ -f "$(cygpath -u "$exe")" ] || return 0
    PATH="$(dirname "$(cygpath -u "$exe")"):$PATH"
}
use_windows_php_bat

# concurrently Windows'ta komutları cmd.exe ile çalıştırır; Git Bash yolları (/c/Users/...) C:/Users/... olur
native() {
    if command -v cygpath >/dev/null 2>&1; then cygpath -m "$1"; else echo "$1"; fi
}

file_hash() { cksum < "$1" | cut -d' ' -f1; }

require_docker() {
    require docker
    docker info >/dev/null 2>&1 || fail "Docker is not running. Start Docker Desktop and try again."
}

# ---- Eski kurulumdan geçiş ----

# Eski konteynerler aynı portları (14327, 6379, 8333...) kullanır; açıksa durdurulur
legacy_stop() {
    local ids
    # MSYS_NO_PATHCONV: Git Bash "/mysql-container"ı Windows yoluna çevirmesin (diğer sistemlerde etkisiz)
    ids="$(MSYS_NO_PATHCONV=1 docker ps -q --filter "name=^/${LEGACY_MYSQL_CONTAINER}\$")
$(docker ps -q --filter "label=com.docker.compose.project=transcoder")"
    ids="$(echo "$ids" | sed '/^$/d')"
    if [ -n "$ids" ]; then
        step "Stopping containers of the old setup ($LEGACY_MYSQL_CONTAINER, transcoder)"
        # shellcheck disable=SC2086
        docker stop $ids >/dev/null
    fi
}

# Yeni volume yoksa ve eskisi varsa veri kopyalanır (bir kez). Eski volume'a dokunulmaz.
legacy_migrate_volumes() {
    local row from to key
    for row in "${LEGACY_VOLUMES[@]}"; do
        IFS='|' read -r from to key <<< "$row"
        docker volume inspect "$to" >/dev/null 2>&1 && continue
        docker volume inspect "$from" >/dev/null 2>&1 || continue

        legacy_stop
        step "Copying data: $from -> $to"
        docker volume create \
            --label "com.docker.compose.project=$COMPOSE_PROJECT" \
            --label "com.docker.compose.volume=$key" \
            "$to" >/dev/null
        docker run --rm -v "$from:/from:ro" -v "$to:/to" alpine sh -c 'cp -a /from/. /to/' \
            || { docker volume rm "$to" >/dev/null; fail "Copying $from failed; nothing was changed in it."; }
    done
}

# ---- Docker ----

# Veritabanı ve servisler (Redis, SeaweedFS, transcoder); sağlıklı olana kadar bekler
infra_start() {
    require_docker
    [ -f "$DATABASE/.env" ] || fail "services/database/.env is missing: ./run.sh setup"
    [ -f "$TRANSCODER/.env" ] || fail "services/transcoder/.env is missing: ./run.sh setup"
    legacy_migrate_volumes
    legacy_stop
    step "Starting database and services (Docker)"
    "${COMPOSE[@]}" up -d --build --wait "${INFRA_SERVICES[@]}"
}

# up / up:dev kipinden kalan uygulama konteynerleri portları tutmasın
docker_apps_stop() {
    if [ -n "$("${COMPOSE_ALL[@]}" ps -q "${APP_SERVICES[@]}" "${DEV_SERVICES[@]}" 2>/dev/null)" ]; then
        step "Stopping site and panel containers (switching to local)"
        "${COMPOSE_ALL[@]}" stop "${APP_SERVICES[@]}" "${DEV_SERVICES[@]}"
    fi
}

# up ile up:dev aynı portları kullanır: birine geçerken diğerinin konteynerleri silinir
switch_docker_mode() {
    local services=("$@")
    if [ -n "$("${COMPOSE_ALL[@]}" ps -aq "${services[@]}" 2>/dev/null)" ]; then
        "${COMPOSE_ALL[@]}" rm -sf "${services[@]}" >/dev/null 2>&1 || true
    fi
}

db() {
    case "${1:-}" in
        up)     infra_start_db && echo "${green}MySQL is ready.${reset}" ;;
        down)   require_docker && "${COMPOSE[@]}" stop mysql ;;
        status) require_docker && "${COMPOSE[@]}" ps -a mysql ;;
        logs)   require_docker && "${COMPOSE[@]}" logs -f --tail 100 mysql ;;
        *)      fail "Usage: ./run.sh db up|down|status|logs" ;;
    esac
}

# Yalnızca MySQL (migrate, scan gibi yerel komutlar için)
infra_start_db() {
    require_docker
    [ -f "$DATABASE/.env" ] || fail "services/database/.env is missing: ./run.sh setup"
    legacy_migrate_volumes
    legacy_stop
    "${COMPOSE[@]}" up -d --wait mysql
}

# ---- Durum özeti ----

# Port dinleniyor mu? HTTP isteği göndermez, bu yüzden sunucuların loglarına satır düşmez.
# Vite IPv6'da (::1), artisan serve IPv4'te dinler; ikisi de denenir
port_up() {
    local host
    for host in 127.0.0.1 ::1; do
        (exec 3<>"/dev/tcp/$host/$1") 2>/dev/null && return 0
    done
    return 1
}

# "  ● Site                 http://localhost:8000"  (yeşil: çalışıyor, kırmızı: kapalı)
status_line() {
    local mark="${red}○${reset}"
    [ "$3" = 1 ] && mark="${green}●${reset}"
    # printf'in genişliği bayt sayar; Türkçe harflerde (ü, ı) kaymasın diye boşluk harf sayısıyla.
    # Git Bash'te dil ayarı boş olabildiğinden ${#…} harf saysın diye UTF-8 seçilir
    local LC_ALL=C.UTF-8
    local label="$1"
    local pad=$(( 24 - ${#label} ))
    printf '  %s %s%*s %s\n' "$mark" "$1" $(( pad > 0 ? pad : 0 )) '' "$2"
}

# docker ps satırları: ad|durum|açıklama|portlar  →  "● izlevio-redis-1  Up 5 minutes (healthy)  :6379"
container_lines() {
    local name state info ports host_ports
    while IFS='|' read -r name state info ports; do
        [ -n "$name" ] || continue
        host_ports="$(grep -oE ':[0-9]+->' <<< "$ports" | tr -d '>-' | sort -u | paste -sd' ' - || true)"
        status_line "$name" "$info ${dim}${host_ports}${reset}" "$([ "$state" = running ] && echo 1 || echo 0)"
    done
}

# Özetin metni; ekrana status ve status_when_ready tek seferde yazar
status_report() {
    local row name url port

    echo "${bold}Apps${reset}"
    for row in \
        "Site|http://localhost:$WEB_PORT|$WEB_PORT" \
        "Panel|http://localhost:$ADMIN_PORT/admin|$ADMIN_PORT" \
        "Vite (assets)|http://localhost:$VITE_PORT ${dim}(serve, up:dev)${reset}|$VITE_PORT" \
        "Reverb (realtime)|ws://localhost:$REVERB_PORT|$REVERB_PORT"; do
        IFS='|' read -r name url port <<< "$row"
        if port_up "$port"; then status_line "$name" "$url" 1; else status_line "$name" "$url" 0; fi
    done

    echo
    echo "${bold}Docker${reset}"
    if ! docker info >/dev/null 2>&1; then
        echo "  ${red}Docker is not running${reset}"
    else
        docker ps -a --filter "label=com.docker.compose.project=$COMPOSE_PROJECT" \
            --format '{{.Names}}|{{.State}}|{{.Status}}|{{.Ports}}' | sort | container_lines
    fi

    echo
    echo "  ${dim}First admin for the panel: ./run.sh admin:user · Stop Docker: ./run.sh down${reset}"
}

status() {
    local report
    report="$(status_report)"
    printf '\n%s\n\n' "$report"
}

# serve/up: site ve panel açılana kadar bekler, sonra özeti bütün halinde yazar.
# Önce hepsi hazırlanıp tek printf'le basılır; böylece eşzamanlı loglar bloğun ortasına giremez
status_when_ready() {
    local report

    for ((i = 0; i < READY_WAIT_SECONDS; i++)); do
        if port_up "$WEB_PORT" && port_up "$ADMIN_PORT"; then
            # Vite ve Reverb de birkaç saniye içinde açılır
            sleep 3
            report="$(status_report)"
            printf '\n%s\n\n%s\n\n' "${green}${bold}════════════  Everything is ready  ════════════${reset}" "$report"
            return 0
        fi
        sleep 1
    done

    echo "${red}Site or panel did not start within $READY_WAIT_SECONDS seconds. Status: ./run.sh status${reset}"
    return 1
}

# ---- Komutlar ----

# Yerel kip: veritabanı ve servisler Docker'da, site ve panel bu konsolda
serve() {
    require php composer
    [ -x "$WEB/node_modules/.bin/concurrently" ] || fail "Site dependencies are not installed: ./run.sh setup"
    require_docker
    docker_apps_stop
    infra_start

    # Servisler açılınca adresleri ve Docker durumunu yazar; serve kapanınca (Ctrl+C) bekçi de kapanır
    status_when_ready &
    trap "kill $! 2>/dev/null || true" EXIT

    # Ctrl+C ile ikisi birlikte kapanır; Windows'ta alt süreçleri de concurrently kapatır
    "$WEB/node_modules/.bin/concurrently" --kill-others \
        --names web,admin --prefix-colors "#93c5fd,#fca5a5" \
        "composer --working-dir=\"$(native "$WEB")\" dev" \
        "php \"$(native "$ADMIN")/artisan\" serve --port=$ADMIN_PORT"
}

serve_web() {
    require php composer
    require_docker
    "${COMPOSE_ALL[@]}" stop web-nginx web web-reverb web-queue web-events web-scheduler \
        web-nginx-dev web-dev web-reverb-dev web-queue-dev web-events-dev web-scheduler-dev web-vite \
        2>/dev/null || true
    infra_start
    composer --working-dir="$WEB" dev
}

serve_admin() {
    require php
    require_docker
    "${COMPOSE_ALL[@]}" stop admin-nginx admin admin-nginx-dev admin-dev 2>/dev/null || true
    infra_start_db
    cd "$ADMIN" && php artisan serve --port="$ADMIN_PORT"
}

# Docker kipi: her şey konteynerde. Kod imaja kopyalanır; kod değişince tekrar "./run.sh up" (yeniden derler)
up() {
    require_docker
    for f in "$WEB/.env" "$ADMIN/.env" "$DATABASE/.env" "$TRANSCODER/.env"; do
        [ -f "$f" ] || fail "${f#"$ROOT"/} is missing: ./run.sh setup"
    done
    [ -f "$ADMIN/database/database.sqlite" ] || touch "$ADMIN/database/database.sqlite"
    # Yerel Vite'ın bıraktığı "hot" dosyası varsa site, derlenmiş dosyalar yerine Vite'a bağlanmaya çalışır
    rm -f "$WEB/public/hot"

    legacy_migrate_volumes
    legacy_stop
    switch_docker_mode "${DEV_SERVICES[@]}"
    port_up "$WEB_PORT" && fail "Port $WEB_PORT is in use (is './run.sh serve' still running?). Stop it and try again."

    step "Building and starting everything in Docker"
    # VITE_* değerleri değişince arayüz yeniden derlensin (Dockerfile'daki WEB_ENV_HASH)
    WEB_ENV_HASH="$(file_hash "$WEB/.env")" "${COMPOSE_APP[@]}" up -d --build --remove-orphans
    # Migration bitti (site konteynerleri ancak o başarıyla bitince başlar); kapanmış konteyneri
    # Docker Desktop'ta "durmuş" görünmesin diye silinir. Sonraki "up" onu yeniden oluşturur.
    "${COMPOSE_APP[@]}" rm -f web-migrate >/dev/null 2>&1 || true
    status_when_ready
}

# Docker'da canlı geliştirme: "-dev" konteynerleri kodu bilgisayardaki klasörlerden okur (vendor/
# imajdan). PHP değişiklikleri bir sonraki istekte, Vue/CSS değişiklikleri anında (Vite) yansır.
# Ardından değişiklikler izlenir: kuyruk, Reverb ve olay dinleyicisi PHP değişince yeniden başlar.
up_dev() {
    require_docker
    for f in "$WEB/.env" "$ADMIN/.env" "$DATABASE/.env" "$TRANSCODER/.env"; do
        [ -f "$f" ] || fail "${f#"$ROOT"/} is missing: ./run.sh setup"
    done
    [ -f "$ADMIN/database/database.sqlite" ] || touch "$ADMIN/database/database.sqlite"

    legacy_migrate_volumes
    legacy_stop
    switch_docker_mode "${APP_SERVICES[@]}"
    port_up "$WEB_PORT" && fail "Port $WEB_PORT is in use (is './run.sh serve' still running?). Stop it and try again."
    port_up "$VITE_PORT" && [ -z "$("${COMPOSE_DEV[@]}" ps -q web-vite 2>/dev/null)" ] \
        && fail "Port $VITE_PORT is in use (is a local Vite still running?). Stop it and try again."

    # up ile aynı değişkenler + OPcache değişen dosyaları fark etsin; watch da aynı yapılandırmayı görmeli
    local env=(env WEB_ENV_HASH="$(file_hash "$WEB/.env")" PHP_OPCACHE_VALIDATE_TIMESTAMPS=1 COMPOSER_DEV=1)

    step "Building and starting everything in Docker (dev: live code)"
    "${env[@]}" "${COMPOSE_DEV[@]}" up -d --build --remove-orphans
    "${COMPOSE_DEV[@]}" rm -f web-migrate-dev >/dev/null 2>&1 || true
    status_when_ready

    step "Watching for changes (Ctrl+C stops watching; containers keep running, ./run.sh down stops them)"
    echo "  ${dim}After changing composer.lock, package-lock.json or a Dockerfile: ./run.sh up:dev again${reset}"
    "${env[@]}" "${COMPOSE_DEV[@]}" watch --no-up
}

down() {
    require_docker
    step "Stopping all Docker containers (data is kept)"
    "${COMPOSE_ALL[@]}" stop
}

logs() {
    require_docker
    "${COMPOSE_ALL[@]}" logs -f --tail 100 "$@"
}

# Docker'daki altyapı: MySQL + dönüştürme servisleri (Redis, SeaweedFS, transcoder)
services() {
    require_docker
    case "${1:-}" in
        up)   infra_start ;;
        down) "${COMPOSE[@]}" stop "${INFRA_SERVICES[@]}" ;;
        logs) "${COMPOSE[@]}" logs -f "${INFRA_SERVICES[@]}" ;;
        ps)   "${COMPOSE_ALL[@]}" ps -a ;;
        *)    fail "Usage: ./run.sh services up|down|logs|ps" ;;
    esac
}

setup() {
    require php composer npm

    step "Database (services/database)"
    [ -f "$DATABASE/.env" ] || { cp "$DATABASE/.env.example" "$DATABASE/.env" \
        && echo "  Created services/database/.env — set MYSQL_ROOT_PASSWORD and MYSQL_PASSWORD"; }

    step "Site (apps/web)"
    (cd "$WEB" && composer install && npm install)
    [ -f "$WEB/.env" ] || { cp "$WEB/.env.example" "$WEB/.env" && (cd "$WEB" && php artisan key:generate); }

    step "Panel (apps/admin)"
    (cd "$ADMIN" && composer install)
    [ -f "$ADMIN/.env" ] || { cp "$ADMIN/.env.example" "$ADMIN/.env" && (cd "$ADMIN" && php artisan key:generate); }
    [ -f "$ADMIN/database/database.sqlite" ] || touch "$ADMIN/database/database.sqlite"

    step "Transcoder (services/transcoder)"
    (cd "$TRANSCODER" && npm install)
    [ -f "$TRANSCODER/.env" ] || cp "$TRANSCODER/.env.example" "$TRANSCODER/.env"

    echo "${green}Setup complete.${reset} The database user in services/database/.env must match apps/web/.env (DB_*) and apps/admin/.env (SITE_DB_*). Then: ./run.sh migrate"
}

migrate() {
    require php
    infra_start_db
    step "Site"
    (cd "$WEB" && php artisan migrate)
    step "Panel (its own sqlite database only)"
    (cd "$ADMIN" && php artisan migrate)
}

test_all() {
    local target="${1:-all}"
    case "$target" in
        web)        (cd "$WEB" && php artisan test) ;;
        admin)      (cd "$ADMIN" && php artisan test) ;;
        transcoder) (cd "$TRANSCODER" && npm test) ;;
        all)
            step "Site";                test_all web
            step "Panel";               test_all admin
            step "Transcoder";          test_all transcoder
            echo "${green}All tests passed.${reset}"
            ;;
        *) fail "Usage: ./run.sh test [web|admin|transcoder]" ;;
    esac
}

# Yasaklı kelime listesini eski içeriğe uygular (zamanlanmış görev bunu liste değişince kendisi yapar)
scan() {
    require php
    infra_start_db
    (cd "$WEB" && php artisan moderation:scan)
}

build() {
    require npm
    (cd "$WEB" && npm run build)
}

admin_user() {
    # Panel Docker'da çalışıyorsa (up ya da up:dev) orada çalışır (aynı sqlite dosyası)
    local service
    for service in admin admin-dev; do
        if docker info >/dev/null 2>&1 && [ -n "$("${COMPOSE_ALL[@]}" ps -q --status running "$service" 2>/dev/null)" ]; then
            "${COMPOSE_ALL[@]}" exec "$service" php artisan make:filament-user
            return
        fi
    done
    require php
    cd "$ADMIN" && php artisan make:filament-user
}

# ---- Kubernetes ----

require_kube() {
    require kubectl
    kubectl cluster-info --request-timeout=5s >/dev/null 2>&1 \
        || fail "No Kubernetes cluster is reachable. Enable it in Docker Desktop (Settings → Kubernetes) and try again."
}

kube() { kubectl -n "$K8S_NAMESPACE" "$@"; }

# Yerel imajlar ("k8s" etiketi). Sitenin arayüzüne Reverb'in cluster'daki adresi gömülür
# (ws.<alan adı>:<port>); bunun dışında apps/web/.env aynen kullanılır.
k8s_build() {
    require_docker
    [ -f "$WEB/.env" ] || fail "apps/web/.env is missing: ./run.sh setup"

    local web_env
    web_env="$(mktemp)"
    grep -vE '^VITE_REVERB_(HOST|PORT|SCHEME)=' "$WEB/.env" > "$web_env"
    printf 'VITE_REVERB_HOST=ws.%s\nVITE_REVERB_PORT=%s\nVITE_REVERB_SCHEME=http\n' "$K8S_DOMAIN" "$K8S_PORT" >> "$web_env"

    step "Building images (tag: $K8S_TAG)"
    local web_args=(--secret "id=web_env,src=$(native "$web_env")" --build-arg "WEB_ENV_HASH=$(file_hash "$web_env")")
    docker build --target app   "${web_args[@]}" -t "izlevio/web:$K8S_TAG" "$(native "$WEB")" \
        && docker build --target nginx "${web_args[@]}" -t "izlevio/web-nginx:$K8S_TAG" "$(native "$WEB")" \
        && docker build --target app   -t "izlevio/admin:$K8S_TAG" "$(native "$ADMIN")" \
        && docker build --target nginx -t "izlevio/admin-nginx:$K8S_TAG" "$(native "$ADMIN")" \
        && docker build -t "izlevio/transcoder:$K8S_TAG" "$(native "$TRANSCODER")" \
        || { rm -f "$web_env"; fail "Image build failed."; }
    rm -f "$web_env"
}

# .env dosyalarından Secret'lar ve MySQL ayarı (k8s/base/kustomization.yaml'daki liste)
k8s_secrets() {
    local f
    for f in "$WEB/.env" "$ADMIN/.env" "$DATABASE/.env" "$TRANSCODER/.env"; do
        [ -f "$f" ] || fail "${f#"$ROOT"/} is missing: ./run.sh setup"
    done

    step "Secrets from the .env files"
    kubectl create namespace "$K8S_NAMESPACE" --dry-run=client -o yaml | kubectl apply -f - >/dev/null
    kube create secret generic web-dotenv --from-file=.env="$(native "$WEB/.env")" --dry-run=client -o yaml | kubectl apply -f -
    kube create secret generic admin-dotenv --from-file=.env="$(native "$ADMIN/.env")" --dry-run=client -o yaml | kubectl apply -f -
    kube create secret generic transcoder-env --from-env-file="$(native "$TRANSCODER/.env")" --dry-run=client -o yaml | kubectl apply -f -
    kube create secret generic mysql-env --from-env-file="$(native "$DATABASE/.env")" --dry-run=client -o yaml | kubectl apply -f -
    kube create configmap mysql-conf --from-file=custom.cnf="$(native "$DATABASE/conf/my.cnf")" --dry-run=client -o yaml | kubectl apply -f -
}

# Her şey cluster'da. Kod değişince tekrar çalıştırılır: imajlar yeniden derlenir ve uygulama pod'ları
# yenilenir (etiket aynı kaldığı için Kubernetes değişikliği kendiliğinden fark etmez)
k8s_up() {
    require_kube
    k8s_build
    k8s_secrets

    step "Applying manifests (k8s/overlays/local)"
    kubectl apply -k "$(native "$K8S_OVERLAY")"

    step "Restarting app pods with the new images and settings"
    kube rollout restart deployment/web deployment/web-reverb deployment/web-queue deployment/web-events \
        deployment/web-scheduler deployment/transcoder statefulset/admin >/dev/null

    step "Waiting for the pods"
    local resource
    for resource in statefulset/mysql statefulset/redis statefulset/storage deployment/transcoder \
        deployment/web deployment/web-reverb deployment/web-queue deployment/web-events \
        deployment/web-scheduler statefulset/admin deployment/gateway; do
        kube rollout status "$resource" --timeout=300s >/dev/null \
            || fail "$resource did not become ready. Details: kubectl -n $K8S_NAMESPACE get pods"
        echo "  ${green}●${reset} $resource"
    done

    k8s_status
}

# Uygulama ve servisler silinir; veritabanı, Redis, dosyalar ve panelin kalıcı diskleri (PVC) kalır.
# Hepsini silmek için: kubectl delete namespace izlevio
k8s_down() {
    require_kube
    step "Removing Izlevio from the cluster (volumes and secrets are kept)"
    kubectl delete -k "$(native "$K8S_OVERLAY")" --ignore-not-found
}

k8s_status() {
    require_kube
    echo
    echo "${bold}Pods${reset}"
    kube get pods
    echo
    echo "${bold}Addresses${reset}"
    status_line "Site" "http://$K8S_DOMAIN:$K8S_PORT" 1
    status_line "Panel" "http://admin.$K8S_DOMAIN:$K8S_PORT/admin" 1
    status_line "Reverb (realtime)" "ws://ws.$K8S_DOMAIN:$K8S_PORT" 1
    status_line "Media (S3)" "http://media.$K8S_DOMAIN:$K8S_PORT" 1
    echo
    echo "  ${dim}First admin for the panel: kubectl -n $K8S_NAMESPACE exec -it admin-0 -c php-fpm -- php artisan make:filament-user${reset}"
}

help() {
    cat <<EOF
${bold}Usage:${reset} ./run.sh <command>      ${dim}(PowerShell and cmd: .\\run <command>)${reset}

  ${bold}serve${reset}                  Local: database + services in Docker; site (:$WEB_PORT), panel (:$ADMIN_PORT), Reverb, queue, Vite in this console
  ${bold}serve:web${reset}              Local: site and Docker services only
  ${bold}serve:admin${reset}            Local: panel and database only
  ${bold}up${reset}                     Everything in Docker: database, services, site (:$WEB_PORT), panel (:$ADMIN_PORT) — rebuilds images
  ${bold}up:dev${reset}                 Everything in Docker with live code: code is read from your folders, Vite runs in Docker
  ${bold}down${reset}                   Stop all Docker containers (data is kept)
  ${bold}logs${reset} [service...]       Follow Docker logs (e.g. ./run.sh logs web admin)
  ${bold}services${reset} up|down|logs|ps  Database + Redis, SeaweedFS, transcoder in Docker
  ${bold}db${reset} up|down|status|logs     MySQL container only
  ${bold}setup${reset}                  Install dependencies, create missing .env files
  ${bold}migrate${reset}                Run site and panel migrations (local)
  ${bold}test${reset} [web|admin|transcoder]  Run tests (all if no target given)
  ${bold}scan${reset}                   Apply banned words to existing content (runs automatically while the site is up)
  ${bold}status${reset}                 Show app URLs and Docker container status
  ${bold}build${reset}                  Build the site's frontend for production
  ${bold}admin:user${reset}             Create a new panel admin

  ${bold}k8s:up${reset}                 Everything in Kubernetes (http://$K8S_DOMAIN:$K8S_PORT) — rebuilds images, applies k8s/overlays/local
  ${bold}k8s:down${reset}               Remove it from the cluster (volumes and secrets are kept)
  ${bold}k8s:status${reset}             Show pods and addresses
  ${bold}k8s:build${reset}              Only build the images (tag: $K8S_TAG)

${dim}Settings (environment variables): WEB_PORT=$WEB_PORT, ADMIN_PORT=$ADMIN_PORT, REVERB_PORT=$REVERB_PORT${reset}
EOF
}

case "${1:-help}" in
    serve|dev)          serve ;;
    serve:web|dev:web)  serve_web ;;
    serve:admin|dev:admin) serve_admin ;;
    up)                 up ;;
    up:dev)             up_dev ;;
    down)               down ;;
    logs)               shift; logs "$@" ;;
    services)           services "${2:-}" ;;
    db)                 db "${2:-}" ;;
    setup)              setup ;;
    migrate)            migrate ;;
    test)               test_all "${2:-all}" ;;
    build)              build ;;
    admin:user)         admin_user ;;
    scan)               scan ;;
    status)             status ;;
    k8s:up)             k8s_up ;;
    k8s:down)           k8s_down ;;
    k8s:status)         k8s_status ;;
    k8s:build)          k8s_build ;;
    help|-h|--help)     help ;;
    *)                  echo "${red}Unknown command: $1${reset}" >&2; help; exit 1 ;;
esac

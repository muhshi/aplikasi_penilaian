#!/bin/bash
# ==========================================================
#  deploy.sh - Smart Deploy Script untuk Aplikasi Penilaian
#
#  Penggunaan:
#    bash deploy.sh            (Smart deploy: hanya build yang berubah)
#    bash deploy.sh --build    (Paksa rebuild Docker + Composer + Assets)
#    bash deploy.sh --assets   (Paksa rebuild Vite assets)
#    bash deploy.sh --composer (Paksa composer install)
#    bash deploy.sh --sync     (Sekalian jalankan sync:users --full)
# ==========================================================

set -euo pipefail

APP_DIR=~/apps/aplikasi_penilaian
CONTAINER_NAME=aplikasi-penilaian-franken
WORKER_NAME=aplikasi-penilaian-worker
BRANCH=master

FORCE_BUILD=false
FORCE_ASSETS=false
FORCE_COMPOSER=false
RUN_SYNC=false

for arg in "$@"; do
    case "$arg" in
        --build|-b)
            FORCE_BUILD=true
            FORCE_ASSETS=true
            FORCE_COMPOSER=true
            ;;
        --assets|-a)
            FORCE_ASSETS=true
            ;;
        --composer|-c)
            FORCE_COMPOSER=true
            ;;
        --sync|-s)
            RUN_SYNC=true
            ;;
        *)
            echo "Argumen tidak dikenal: $arg"
            echo "Opsi: --build (-b), --assets (-a), --composer (-c), --sync (-s)"
            exit 1
            ;;
    esac
done

echo ""
echo "=========================================="
echo "  Smart Deploy Aplikasi Penilaian"
echo "=========================================="
echo ""

cd "$APP_DIR"
echo "Direktori: $(pwd)"

OLD_COMMIT=$(git rev-parse HEAD 2>/dev/null || echo "")

# ----------------------------------------------------------
# 1. Fetch & Pull dari GitHub
# ----------------------------------------------------------
echo ""
echo "[1/7] Mengambil kode terbaru dari GitHub ($BRANCH)..."
git config core.fileMode false
git fetch origin "$BRANCH"
if ! git pull --no-rebase --ff-only origin "$BRANCH" 2>/dev/null; then
    git reset --hard "origin/$BRANCH"
fi
NEW_COMMIT=$(git rev-parse HEAD)
echo "   OK: Commit aktif ${NEW_COMMIT:0:7}"

CHANGED_FILES=""
if [ -n "$OLD_COMMIT" ] && [ "$OLD_COMMIT" != "$NEW_COMMIT" ]; then
    CHANGED_FILES=$(git diff --name-only "$OLD_COMMIT" "$NEW_COMMIT")
fi

# ----------------------------------------------------------
# Helper: Hash state files disimpan di .git/ agar tahan retry
# ----------------------------------------------------------
DOCKER_HASH_FILE=".git/deploy-docker.hash"
VENDOR_HASH_FILE=".git/deploy-vendor.hash"
NODE_HASH_FILE=".git/deploy-node.hash"
ASSETS_HASH_FILE=".git/deploy-assets.hash"

CURRENT_DOCKER_HASH=$(cat Dockerfile docker-compose.yml Caddyfile 2>/dev/null | sha256sum | awk '{print $1}')
SAVED_DOCKER_HASH=$(cat "$DOCKER_HASH_FILE" 2>/dev/null || echo "")

CURRENT_VENDOR_HASH=$(sha256sum composer.lock 2>/dev/null | awk '{print $1}')
SAVED_VENDOR_HASH=$(cat "$VENDOR_HASH_FILE" 2>/dev/null || echo "")

CURRENT_NODE_HASH=$(sha256sum package-lock.json package.json 2>/dev/null | sha256sum | awk '{print $1}')
SAVED_NODE_HASH=$(cat "$NODE_HASH_FILE" 2>/dev/null || echo "")

CURRENT_ASSETS_HASH=$(
    {
        cat package.json vite.config.js 2>/dev/null || true
        find resources/css resources/js resources/views app/Filament -type f 2>/dev/null | sort | xargs sha256sum 2>/dev/null || true
    } | sha256sum | awk '{print $1}'
)
SAVED_ASSETS_HASH=$(cat "$ASSETS_HASH_FILE" 2>/dev/null || echo "")

# ----------------------------------------------------------
# 2. Smart Docker Build
# ----------------------------------------------------------
NEED_DOCKER_BUILD=false
IMAGE_EXISTS=$(docker compose images -q "$CONTAINER_NAME" 2>/dev/null || docker ps -aq --filter "name=^/${CONTAINER_NAME}$" || echo "")

if [ "$FORCE_BUILD" = true ]; then
    echo "   Info: Rebuild Docker dipicu manual (--build)."
    NEED_DOCKER_BUILD=true
elif [ -z "$IMAGE_EXISTS" ]; then
    echo "   Info: Image/container belum tersedia. Build pertama diperlukan."
    NEED_DOCKER_BUILD=true
elif echo "$CHANGED_FILES" | grep -qE "^(Dockerfile|docker-compose\.yml|Caddyfile|docker/)"; then
    echo "   Info: Terdeteksi perubahan Dockerfile/Compose/Caddy."
    NEED_DOCKER_BUILD=true
elif [ -n "$SAVED_DOCKER_HASH" ] && [ "$SAVED_DOCKER_HASH" != "$CURRENT_DOCKER_HASH" ]; then
    echo "   Info: Hash konfigurasi Docker berubah."
    NEED_DOCKER_BUILD=true
fi

echo ""
if [ "$NEED_DOCKER_BUILD" = true ]; then
    echo "[2/7] Rebuild Docker image & restart stack..."
    docker compose build
    docker compose down
    docker compose up -d
    echo "$CURRENT_DOCKER_HASH" > "$DOCKER_HASH_FILE"
    echo "   OK: Image di-build dan container dinyalakan."
else
    echo "[2/7] Lewati rebuild Docker (tidak ada perubahan konfigurasi)..."
    docker compose up -d --no-build
    echo "$CURRENT_DOCKER_HASH" > "$DOCKER_HASH_FILE"
    echo "   OK: Container aktif."
fi

# ----------------------------------------------------------
# 3. Smart Composer Install
# ----------------------------------------------------------
NEED_COMPOSER=false
if [ "$FORCE_COMPOSER" = true ]; then
    NEED_COMPOSER=true
elif [ ! -d "vendor" ]; then
    echo "   Info: Direktori vendor/ belum ada."
    NEED_COMPOSER=true
elif echo "$CHANGED_FILES" | grep -qE "^composer\.(json|lock)$"; then
    echo "   Info: Terdeteksi perubahan composer.json/composer.lock."
    NEED_COMPOSER=true
elif [ -n "$SAVED_VENDOR_HASH" ] && [ "$SAVED_VENDOR_HASH" != "$CURRENT_VENDOR_HASH" ]; then
    echo "   Info: Hash composer.lock berubah."
    NEED_COMPOSER=true
fi

echo ""
if [ "$NEED_COMPOSER" = true ]; then
    echo "[3/7] Install PHP dependencies (Composer)..."
    docker exec "$CONTAINER_NAME" composer install --no-dev --optimize-autoloader --no-interaction
    echo "$CURRENT_VENDOR_HASH" > "$VENDOR_HASH_FILE"
    echo "   OK: Composer dependencies diperbarui."
else
    echo "[3/7] Lewati Composer install (composer.lock tidak berubah)."
    echo "$CURRENT_VENDOR_HASH" > "$VENDOR_HASH_FILE"
fi

# ----------------------------------------------------------
# 4. Smart Frontend Assets Build (Vite)
# ----------------------------------------------------------
NEED_ASSETS=false
NEED_NPM_INSTALL=false

if [ "$FORCE_ASSETS" = true ]; then
    NEED_ASSETS=true
elif [ ! -f "public/build/manifest.json" ]; then
    echo "   Info: public/build/manifest.json belum ada."
    NEED_ASSETS=true
elif echo "$CHANGED_FILES" | grep -qE "^(package(-lock)?\.json|vite\.config\.|resources/(css|js|views)/|app/Filament/)"; then
    echo "   Info: Terdeteksi perubahan file frontend/view/Filament."
    NEED_ASSETS=true
elif [ -n "$SAVED_ASSETS_HASH" ] && [ "$SAVED_ASSETS_HASH" != "$CURRENT_ASSETS_HASH" ]; then
    echo "   Info: Hash aset frontend berubah."
    NEED_ASSETS=true
fi

if [ "$NEED_ASSETS" = true ]; then
    if [ ! -d "node_modules" ] || [ "$FORCE_BUILD" = true ] || echo "$CHANGED_FILES" | grep -qE "^package(-lock)?\.json$" || { [ -n "$SAVED_NODE_HASH" ] && [ "$SAVED_NODE_HASH" != "$CURRENT_NODE_HASH" ]; }; then
        NEED_NPM_INSTALL=true
    fi
fi

echo ""
if [ "$NEED_ASSETS" = true ]; then
    if [ "$NEED_NPM_INSTALL" = true ]; then
        echo "[4/7] Install npm dependencies & build frontend assets (Vite)..."
        docker run --rm -v "$(pwd):/app" -w /app node:20-alpine sh -c "npm install && npm run build && chmod -R 755 public/build"
        echo "$CURRENT_NODE_HASH" > "$NODE_HASH_FILE"
    else
        echo "[4/7] Build frontend assets (Vite, tanpa npm install)..."
        docker run --rm -v "$(pwd):/app" -w /app node:20-alpine sh -c "npm run build && chmod -R 755 public/build"
    fi
    echo "$CURRENT_ASSETS_HASH" > "$ASSETS_HASH_FILE"
    echo "   OK: Assets berhasil di-build."
else
    echo "[4/7] Lewati build Vite assets (tidak ada perubahan frontend)."
    echo "$CURRENT_ASSETS_HASH" > "$ASSETS_HASH_FILE"
    [ -d "node_modules" ] && echo "$CURRENT_NODE_HASH" > "$NODE_HASH_FILE"
fi

# ----------------------------------------------------------
# 5. Migrasi Database & Permissions
# ----------------------------------------------------------
echo ""
echo "[5/7] Migrasi database, publish assets & verifikasi permissions..."
docker exec "$CONTAINER_NAME" php artisan migrate --force
docker exec "$CONTAINER_NAME" php artisan permission:cache-reset
docker exec "$CONTAINER_NAME" php artisan vendor:publish --force --tag=livewire:assets
docker exec "$CONTAINER_NAME" php artisan filament:assets || true
docker exec "$CONTAINER_NAME" php artisan storage:link >/dev/null 2>&1 || true
docker exec "$CONTAINER_NAME" chown -R www-data:www-data storage bootstrap/cache
docker exec "$CONTAINER_NAME" chmod -R 775 storage bootstrap/cache
echo "   OK: Migrasi & permissions selesai."

# ----------------------------------------------------------
# 6. Optimasi Laravel & Reload Worker
# ----------------------------------------------------------
echo ""
echo "[6/7] Optimasi cache Laravel & reload container..."
docker exec "$CONTAINER_NAME" php artisan optimize:clear
docker exec "$CONTAINER_NAME" php artisan config:cache
docker exec "$CONTAINER_NAME" php artisan route:cache
docker exec "$CONTAINER_NAME" php artisan view:cache
docker exec "$CONTAINER_NAME" php artisan event:cache
docker restart "$CONTAINER_NAME" >/dev/null
docker restart "$WORKER_NAME" >/dev/null
echo "   OK: Cache diperbarui, web server & worker di-reload."

# ----------------------------------------------------------
# 7. Cleanup & Opsional Sync SIPETRA
# ----------------------------------------------------------
echo ""
if [ "$NEED_DOCKER_BUILD" = true ]; then
    echo "[7/7] Membersihkan image Docker lama..."
    docker image prune -f
    echo "   OK: Image lama dibersihkan."
else
    echo "[7/7] Lewati pembersihan image Docker."
fi

if [ "$RUN_SYNC" = true ]; then
    echo ""
    echo "[Sync] Menjalankan sinkronisasi pegawai dari SIPETRA..."
    docker exec "$CONTAINER_NAME" php artisan sync:users --full
fi

echo ""
echo "=========================================="
echo "  Deploy Selesai!"
echo "=========================================="
echo ""
docker ps --filter "name=aplikasi-penilaian" --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"
echo ""

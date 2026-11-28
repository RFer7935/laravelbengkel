#!/usr/bin/env bash
# Merakit paket untuk PC Windows klien. Jalankan dari laptop Linux: bash deploy/windows/build-paket.sh
# Kode = commit saat ini (git archive); vendor & public/build diambil dari checkout utama.
set -euo pipefail

BASE="/run/media/faujixx/72968FBF968F8279/file praktik web (2)/file praktik web"
MAIN="$BASE/laravelbengkel"
DEST="$BASE/deploy-koko"
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
NAME="bengkel-pro-$(date +%Y%m%d)"
OUT="$DEST/$NAME"
SRC="$REPO/deploy/windows"

[ -d "$MAIN/vendor" ] && [ -d "$MAIN/public/build" ] || { echo "vendor/ atau public/build tidak ada di $MAIN"; exit 1; }
rm -rf "$OUT" "$DEST/$NAME.zip"; mkdir -p "$OUT"

echo "[1/5] kode dari git ($(git -C "$REPO" rev-parse --short HEAD))"
git -C "$REPO" archive HEAD | tar -x --anchored --no-wildcards-match-slash -C "$OUT" \
  --exclude=tests --exclude=docs --exclude=tools --exclude=deploy --exclude=compose.yaml \
  --exclude=README.md --exclude=AGENT-GUIDE.md --exclude='SETUP*.md' --exclude=walkthrough.md \
  --exclude=phpunit.xml --exclude=vite.config.js --exclude='package*.json' --exclude='*.html' --exclude='*.mjs'

echo "[2/5] vendor (tanpa dev) dan public/build"
cp -a "$MAIN/vendor" "$OUT/vendor"
cp -a "$MAIN/public/build" "$OUT/public/build"
# composer hanya jalan di SALINAN, tidak pernah di checkout utama
docker run --rm -v "$OUT:/app" -w /app composer:2 \
  install --no-dev --optimize-autoloader --ignore-platform-reqs --no-scripts --no-interaction --quiet
docker rmi composer:2 >/dev/null 2>&1 || true
rm -f "$OUT/bootstrap/cache/"*.php   # cache paket dev (mis. pail/sail) tidak boleh ikut

echo "[3/5] berkas deploy"
cp "$SRC"/Dockerfile "$SRC"/.dockerignore "$SRC"/docker-compose.yml "$SRC"/.env.production.example \
   "$SRC"/PANDUAN-PASANG.md "$SRC"/*.bat "$OUT/"
cp -a "$SRC/docker" "$OUT/docker"
mkdir -p "$OUT/init" "$OUT/backup"
[ -d "$SRC/init" ] && cp -a "$SRC/init/." "$OUT/init/" || echo "  (init/ belum ada: DB awal kosong)"
sed -i 's/\r$//; s/$/\r/' "$OUT"/*.bat   # Windows: CRLF
sed -i 's/\r$//' "$OUT/docker/entrypoint.sh" "$OUT/docker-compose.yml" "$OUT/Dockerfile"

echo "[4/5] zip"
(cd "$DEST" && zip -qr "$NAME.zip" "$NAME")

echo "[5/5] selesai"
du -sh "$OUT" "$DEST/$NAME.zip"
ls -A "$OUT"

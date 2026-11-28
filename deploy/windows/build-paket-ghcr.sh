#!/usr/bin/env bash
# Paket KECIL untuk PC klien (image diunduh dari GHCR): hanya compose + skrip + panduan. Tanpa kode, tanpa vendor, tanpa .env.
# Jalankan: bash deploy/windows/build-paket-ghcr.sh [folder-keluaran]
set -euo pipefail

BASE="/run/media/faujixx/72968FBF968F8279/file praktik web (2)/file praktik web"
DEST="${1:-$BASE/deploy-koko}"
SRC="$(cd "$(dirname "$0")" && pwd)"
NAME="bengkel-pro-ghcr-$(date +%Y%m%d)"
OUT="$DEST/$NAME"

[ -e "$OUT" ] || [ -e "$DEST/$NAME.zip" ] && { echo "$NAME sudah ada di $DEST; pindahkan dulu (skrip tidak menimpa)."; exit 1; }
mkdir -p "$OUT/init" "$OUT/backup"

cp "$SRC"/docker-compose.yml "$SRC"/.env.production.example "$SRC"/PANDUAN-PASANG.md "$SRC"/PANDUAN-GHCR.md "$SRC"/*.bat "$OUT/"
# DB awal hanya bila ada (init/.gitkeep tidak ikut)
for f in "$SRC"/init/*.sql "$SRC"/init/*.sql.gz; do [ -f "$f" ] && cp "$f" "$OUT/init/"; done || true
sed -i 's/\r$//; s/$/\r/' "$OUT"/*.bat
sed -i 's/\r$//' "$OUT/docker-compose.yml"
[ -e "$OUT/.env" ] && { echo "BUG: .env ikut paket"; exit 1; }

(cd "$DEST" && zip -qr "$NAME.zip" "$NAME")
du -sh "$OUT" "$DEST/$NAME.zip"
(cd "$OUT" && find . -type f | sort)

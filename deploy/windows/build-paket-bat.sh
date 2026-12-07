#!/usr/bin/env bash
# Merakit zip INSTALER (arsip serah-terima, disimpan klien di Drive pribadi): isinya SATU berkas PASANG-BENGKEL-PRO.bat (isi paket di-embed base64) + token GHCR + APP_KEY.
# HASILNYA RAHASIA (token + APP_KEY). Tidak pernah ditulis ke repo. Jalankan: bash deploy/windows/build-paket-bat.sh [--skip-token-check] [folder-keluaran]
# --skip-token-check HANYA untuk uji mandiri dengan token dummy.
set -euo pipefail
set +x

SRC="$(cd "$(dirname "$0")" && pwd)"
BASE="/run/media/faujixx/72968FBF968F8279/file praktik web (2)/file praktik web/deploy-koko"
TOKEN_FILE="${GHCR_TOKEN_FILE:-$HOME/.ao/data/secrets/ghcr-token.txt}"
KEY_ENV="${APPKEY_ENV_FILE:-$BASE/bengkel-pro-20261128-PASANG/.env}"
SKIP=0; [ "${1:-}" = "--skip-token-check" ] && { SKIP=1; shift; }
OUTDIR="${1:-$BASE}"
ZIP="$OUTDIR/bengkel-pro-INSTALER-$(date +%Y%m%d).zip"

[ -f "$TOKEN_FILE" ] || { echo "Token GHCR tidak ditemukan: $TOKEN_FILE (taruh token read:packages di sana, 1 baris)."; exit 1; }
[ -f "$KEY_ENV" ] || { echo "File .env sumber APP_KEY tidak ada: $KEY_ENV"; exit 1; }
TOKEN="$(tr -d ' \t\r\n' < "$TOKEN_FILE")"
KEY="$(grep -m1 '^APP_KEY=' "$KEY_ENV" | cut -d= -f2- | tr -d '\r"'"'")"
[[ "$TOKEN" =~ ^[A-Za-z0-9_]+$ ]] || { echo "Isi token tidak valid (harus huruf/angka/_ saja)."; exit 1; }
[[ "$KEY" =~ ^base64:[A-Za-z0-9+/=]+$ ]] || { echo "APP_KEY di $KEY_ENV bukan format base64:..."; exit 1; }

# cek token ke GitHub tanpa menampilkannya: header lewat file (tidak terlihat di ps)
if [ "$SKIP" = 0 ]; then
  HDR="$(mktemp)"; RESP="$(mktemp)"; 
  printf 'Authorization: token %s\n' "$TOKEN" > "$HDR"
  STATUS="$(curl -sS -o /dev/null -D "$RESP" -w '%{http_code}' -H @"$HDR" https://api.github.com/user || true)"
  rm -f "$HDR"
  SCOPES="$(tr -d '\r' < "$RESP" | grep -i '^x-oauth-scopes:' | cut -d' ' -f2- || true)"
  EXPIRY="$(tr -d '\r' < "$RESP" | grep -i '^github-authentication-token-expiration:' | cut -d' ' -f2- || true)"
  rm -f "$RESP"
  echo "Cek token GitHub: HTTP $STATUS | scopes: ${SCOPES:-(kosong)} | kedaluwarsa: ${EXPIRY:-tidak ada kedaluwarsa}"
  [ "$STATUS" = 200 ] || { echo "GAGAL: token ditolak GitHub (status $STATUS). Paket tidak dibuat."; exit 1; }
  [ -z "${SCOPES//[ ,]/}" ] || [ "${SCOPES// /}" = "read:packages" ] || echo "PERINGATAN: scope token lebih dari read:packages. Pakai token khusus read:packages."
  [ -z "$EXPIRY" ] || echo "PERINGATAN: token punya tanggal kedaluwarsa ($EXPIRY). Kit arsip sebaiknya memakai token tanpa kedaluwarsa."
fi

mkdir -p "$OUTDIR"
STAGE="$(mktemp -d "$OUTDIR/.staging-pcbaru.XXXXXX")"   # RAHASIA; dihapus saat selesai
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/payload" "$STAGE/out"
P="$STAGE/payload"

# isi paket: compose, .env contoh, skrip PowerShell, skrip operasional 2..9 (1-PASANG diganti pemasang ini)
cp "$SRC/docker-compose.yml" "$P/"
sed 's/1-PASANG\.bat/PASANG-BENGKEL-PRO.bat/' "$SRC/.env.production.example" > "$P/.env.template"
cp "$SRC/pasang-pcbaru.ps1" "$P/"
for f in "$SRC"/[2-9]-*.bat; do cp "$f" "$P/"; done
sed -i 's/\r$//' "$P/docker-compose.yml" "$P/.env.template" "$P/pasang-pcbaru.ps1"
sed -i 's/\r$//; s/$/\r/' "$P"/*.bat "$P/pasang-pcbaru.ps1"
grep -q '__ISI_DARI_PM__' "$P/.env.template" || { echo "BUG: placeholder APP_KEY hilang di template"; exit 1; }

# zip payload (zip bila ada, kalau tidak python3 -I)
mkzip() { # $1=zip $2=dir
  if command -v zip >/dev/null; then (cd "$2" && zip -qr "$1" .)
  else python3 -I -c 'import sys,os,zipfile
z=zipfile.ZipFile(sys.argv[1],"w",zipfile.ZIP_DEFLATED)
for r,_,fs in os.walk(sys.argv[2]):
  for f in fs: p=os.path.join(r,f); z.write(p,os.path.relpath(p,sys.argv[2]))' "$1" "$2"; fi
}
mkzip "$STAGE/payload.zip" "$P"

# rakit bat (CRLF): templat + penanda rahasia + payload base64
BAT="$STAGE/out/PASANG-BENGKEL-PRO.bat"
{
  sed 's/\r$//; s/$/\r/' "$SRC/PASANG-BENGKEL-PRO.bat.tpl"
  printf '::GHT:%s\r\n' "$TOKEN"
  printf '::KEY:%s\r\n' "$KEY"
  base64 -w 76 "$STAGE/payload.zip" | sed 's/^/::ZIP:/; s/$/\r/'
} > "$BAT"

# self-check: decode payload dari bat, bandingkan dengan sumber
mkdir "$STAGE/chk"
grep '^::ZIP:' "$BAT" | tr -d '\r' | sed 's/^::ZIP://' | base64 -d > "$STAGE/chk.zip"
python3 -I -c 'import sys,zipfile; zipfile.ZipFile(sys.argv[1]).extractall(sys.argv[2])' "$STAGE/chk.zip" "$STAGE/chk"
diff -r "$P" "$STAGE/chk" >/dev/null || { echo "BUG: payload hasil decode beda dengan sumber"; exit 1; }
[ "$(grep -c '^::GHT:' "$BAT")" = 1 ] && [ "$(grep -c '^::KEY:' "$BAT")" = 1 ] || { echo "BUG: penanda rahasia tidak tepat 1x"; exit 1; }
awk '{ if (length($0) > 8000) { print "BUG: baris terlalu panjang"; exit 1 } }' "$BAT"

rm -f "$ZIP"
mkzip "$ZIP" "$STAGE/out"
chmod 600 "$ZIP"
echo "Selesai: $ZIP ($(du -h "$ZIP" | cut -f1)) - RAHASIA (berisi token + APP_KEY)."
python3 -I -c 'import sys,zipfile
for i in zipfile.ZipFile(sys.argv[1]).infolist(): print(i.file_size, i.filename)' "$ZIP"

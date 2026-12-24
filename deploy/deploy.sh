#!/bin/bash
# Dijalankan di server dari dalam clone yang sudah di-checkout ke commit yang akan tayang.
# Menyalin file yang berubah sejak deploy terakhir, menjalankan migrasi BARU saja, lalu cek situs.
# Batas: tidak menjalankan composer atau build aset (public/build tidak ada di git).
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/vhosts/dimensisuara.id/httpdocs}"
PHP_BIN="${PHP_BIN:-/opt/plesk/php/8.4/bin/php}"
OWNER="${APP_OWNER-dimensisuara.id_g51xb40ajsb:psacln}"
STATE_FILE="${STATE_FILE:-/root/.sf-deployed-sha}"
SITE_URL="${SITE_URL-https://dimensisuara.id}"
FIRST_BASE="${FIRST_BASE:-75684cf}"

SRC=$(pwd)
NEW=$(git rev-parse HEAD)
FIRST=0
if [ -s "$STATE_FILE" ]; then BASE=$(cat "$STATE_FILE"); else BASE="$FIRST_BASE"; FIRST=1; fi
git cat-file -e "$BASE^{commit}" || { echo "Commit dasar $BASE tidak ditemukan, deploy dibatalkan"; exit 1; }
echo "Deploy $BASE -> $NEW"

# Paket PHP tidak diperbarui oleh skrip ini, jadi hentikan sebelum menyentuh apa pun.
if git diff --name-only "$BASE" "$NEW" | grep -qE '^composer\.(json|lock)$'; then
  echo "composer.json/lock berubah: jalankan composer manual, lalu deploy ulang. Tidak ada yang disalin."
  exit 1
fi

git diff --name-only --diff-filter=AM "$BASE" "$NEW" | grep -vE '^(tests|\.github|deploy)/' | while read -r f; do
  mkdir -p "$APP_DIR/$(dirname "$f")"
  cp "$f" "$APP_DIR/$f"
  if [ -n "$OWNER" ]; then chown "$OWNER" "$APP_DIR/$f"; fi
done
git diff --name-only --diff-filter=D "$BASE" "$NEW" | while read -r f; do rm -f "$APP_DIR/$f"; done

cd "$APP_DIR"
# Jangan pernah `artisan migrate` polos di server ini: tabel migrations kosong. Hanya file baru, per file.
if [ "$FIRST" = 1 ]; then
  echo "Deploy pertama lewat skrip: migrasi dilewati, periksa manual bila ada migrasi baru."
else
  for m in $(git -C "$SRC" diff --name-only --diff-filter=A "$BASE" "$NEW" -- database/migrations); do
    echo "Migrasi: $m"
    "$PHP_BIN" artisan migrate --path="$m" --force
  done
fi

echo "$NEW" > "$STATE_FILE"
"$PHP_BIN" artisan view:clear
"$PHP_BIN" artisan config:cache

if [ -n "$SITE_URL" ]; then
  for u in "" login; do
    code=$(curl -s -o /dev/null -w '%{http_code}' "$SITE_URL/$u")
    echo "/$u -> $code"
    [ "$code" = 200 ] || { echo "Cek situs gagal"; exit 1; }
  done
fi
echo "Selesai: $NEW"

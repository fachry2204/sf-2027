#!/bin/bash
# Uji deploy.sh di folder sementara: salin, hapus, migrasi baru, tests/ dilewati, composer menghentikan.
set -euo pipefail
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
S="$(cd "$(dirname "$0")" && pwd)/deploy.sh"
git init -q "$T/src"; cd "$T/src"; git config user.email t@t; git config user.name t
mkdir -p app database/migrations tests; echo a > app/a.php; echo gone > app/gone.php; echo c > composer.lock
git add -A; git commit -q -m c1; BASE=$(git rev-parse HEAD)
echo b > app/a.php; echo n > app/new.php; rm app/gone.php; echo m > database/migrations/2030_01_01_000000_x.php; echo t > tests/t.php
git add -A; git commit -q -m c2
mkdir -p "$T/app/app"; echo old > "$T/app/app/a.php"; echo gone > "$T/app/app/gone.php"
printf '#!/bin/bash\necho "$@" >> %s/php.log\n' "$T" > "$T/php"; chmod +x "$T/php"
export APP_DIR="$T/app" PHP_BIN="$T/php" APP_OWNER= STATE_FILE="$T/state" SITE_URL=
echo "$BASE" > "$T/state"
bash "$S" >/dev/null
[ "$(cat "$T/app/app/a.php")" = b ] && [ -f "$T/app/app/new.php" ] && [ ! -e "$T/app/app/gone.php" ] && [ ! -e "$T/app/tests/t.php" ]
grep -q -- "migrate --path=database/migrations/2030_01_01_000000_x.php --force" "$T/php.log"
! grep -q "migrate --force" "$T/php.log"
[ "$(cat "$T/state")" = "$(git rev-parse HEAD)" ]
echo y >> composer.lock; git commit -qam c3
if bash "$S" >/dev/null 2>&1; then echo "GAGAL: composer.lock berubah tapi deploy lanjut"; exit 1; fi
[ "$(cat "$T/state")" != "$(git rev-parse HEAD)" ]
echo "deploy.sh: semua cek lolos"

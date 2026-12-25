#!/usr/bin/env bash
set -euo pipefail

APP_DIR=/var/www/flareweber/app
MODULE_SRC=/var/www/flareweber/module/flareweber
MODULE_DEST="$APP_DIR/userfiles/modules/flareweber"
# Pinned release; the module and compiler are verified against this version.
MICROWEBER_VERSION="${MICROWEBER_VERSION:-v2.0.23}"

mkdir -p "$APP_DIR"

# Serialise first boot: any other container sharing app/ (scaled replicas,
# one-off artisan runs) waits here instead of racing the composer install
# and the migrations. Locking the directory itself keeps create-project's
# "directory must be empty" check happy.
exec 9<"$APP_DIR"
flock 9

fetch_microweber() {
  composer create-project microweber/microweber "$1" "$MICROWEBER_VERSION" \
    --no-interaction --prefer-dist --no-progress
}

# True when app/version.txt is an older release than the pin. Pins that are
# not plain releases (branches) and newer installs are left alone.
upgrade_needed() {
  local installed wanted="${MICROWEBER_VERSION#v}" re='^[0-9]+\.[0-9]+\.[0-9]+$'
  installed="$(tr -d '[:space:]' < "$APP_DIR/version.txt" 2>/dev/null || true)"
  [[ "$wanted" =~ $re && "$installed" =~ $re && "$installed" != "$wanted" ]] || return 1
  [ "$(printf '%s\n%s\n' "$installed" "$wanted" | sort -V | head -n 1)" = "$installed" ]
}

# Never replaced by an upgrade: user data and the files the installer wrote
# (config/app.php can hold the key that encrypts the stored credentials).
# Everything else that exists only in app/ (own modules, the flareweber module
# link) is not touched either. Same semantics as desktop/src/copy-rules.js.
UPGRADE_KEEP=(.env userfiles/media userfiles/modules/flareweber storage
  config/app.php config/database.php config/microweber.php)

# Directories that only hold shipped code or caches compiled from it. Wiped so
# files removed upstream do not linger.
UPGRADE_REFRESH=(vendor src app resources routes database/migrations
  bootstrap/cache storage/framework/cache storage/framework/views)

upgrade_microweber() {
  local tmp rel
  tmp="$(mktemp -d)"
  echo "Upgrading Microweber $(cat "$APP_DIR/version.txt") to $MICROWEBER_VERSION..."
  # Nothing in app/ has changed yet, so an offline start keeps the site up.
  if ! fetch_microweber "$tmp/app" || [ ! -f "$tmp/app/version.txt" ]; then
    echo "WARNING: could not download Microweber $MICROWEBER_VERSION. Still running the old," >&2
    echo "WARNING: possibly vulnerable release. The upgrade is retried on the next start." >&2
    rm -rf "$tmp"
    return 0
  fi

  for rel in "${UPGRADE_KEEP[@]}"; do
    rm -rf "${tmp:?}/app/$rel"
  done
  # Copied last: until then a restart sees the old version and starts over.
  mv "$tmp/app/version.txt" "$tmp/version.txt"

  for rel in "${UPGRADE_REFRESH[@]}"; do
    rm -rf "${APP_DIR:?}/$rel"
  done
  cp -a "$tmp/app/." "$APP_DIR/"
  mkdir -p "$APP_DIR"/storage/framework/{cache/data,views,sessions} "$APP_DIR/bootstrap/cache"
  cp "$tmp/version.txt" "$APP_DIR/version.txt"
  rm -rf "$tmp"
  UPGRADED=1
}

UPGRADED=0
if [ ! -f "$APP_DIR/artisan" ]; then
  echo "Installing Microweber $MICROWEBER_VERSION into $APP_DIR (first run only)..."
  fetch_microweber "$APP_DIR"
elif upgrade_needed; then
  upgrade_microweber
fi

if [ ! -f "$APP_DIR/.env" ]; then
  cp /var/www/flareweber/.env.example "$APP_DIR/.env"
fi

if [ -d "$APP_DIR/userfiles/modules" ] && [ ! -e "$MODULE_DEST" ]; then
  ln -s "$MODULE_SRC" "$MODULE_DEST"
fi

cd "$APP_DIR"

# key:generate only rewrites an existing APP_KEY= line, so make sure one is
# there (the example env leaves it out on purpose: a blank APP_KEY in the
# compose environment would shadow the generated one).
if ! grep -q '^APP_KEY=' .env; then
  printf '\nAPP_KEY=\n' >> .env
fi
if ! grep -q '^APP_KEY=.\+' .env; then
  php artisan key:generate --force --no-interaction || true
fi

php artisan migrate --force --no-interaction || true
if [ "$UPGRADED" = 1 ] && grep -qs "'is_installed' => 1" config/microweber.php; then
  # Microweber's own post-update: schema sync, module rescan, cache reset. The
  # command only exists once the web installer ran. Microweber repeats it on
  # the first request when it did not complete here.
  php artisan microweber:reload-database --no-interaction || true
  # Modules only register their migrations after that rescan.
  php artisan migrate --force --no-interaction || true
fi
php artisan storage:link --no-interaction || true

# config/ too: the web installer writes app.php, database.php and
# microweber.php there and fails with HTTP 500 when it cannot.
mkdir -p storage bootstrap/cache userfiles
chown -R www-data:www-data config storage bootstrap/cache userfiles || true

# Release the boot lock before handing over to the server process.
exec 9<&-

exec "$@"

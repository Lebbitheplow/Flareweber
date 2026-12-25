'use strict';

/**
 * Pure rules for copying the bundled Microweber app into the writable app
 * directory. Kept free of fs/electron so they can be unit tested.
 *
 * Paths are relative to the app root and use forward slashes.
 */

// Never copied from the bundle: these belong to the user's install.
const ALWAYS_SKIP = ['.env', '.flareweber-install.json'];

// On an upgrade (re-copy over an existing install) user data and the files
// the Microweber installer rewrote must survive too. config/app.php holds
// the APP_KEY, config/database.php the SQLite path and config/microweber.php
// the is_installed flag; overwriting them would make the app look
// uninstalled.
const UPGRADE_SKIP = [
  'userfiles/media',
  'storage/database.sqlite',
  'storage/app',
  'storage/logs',
  'storage/framework/sessions',
  'storage/oauth-private.key',
  'storage/oauth-public.key',
  'config/app.php',
  'config/database.php',
  'config/microweber.php',
];

// Wiped before an upgrade copy: directories that only ever hold shipped code,
// so files removed upstream do not linger, and caches compiled from the old
// code. Nothing here may contain user data (see UPGRADE_SKIP).
// docker/entrypoint.sh keeps the same lists for the container install.
const UPGRADE_REFRESH = [
  'userfiles/modules/flareweber',
  'vendor',
  'src',
  'app',
  'resources',
  'routes',
  'database/migrations',
  'bootstrap/cache',
  'storage/framework/cache',
  'storage/framework/views',
];

// Laravel needs these to exist, but electron-builder drops empty directories
// from the bundle and an upgrade wipes some of them.
const REQUIRED_DIRS = [
  'bootstrap/cache',
  'storage/framework/cache/data',
  'storage/framework/sessions',
  'storage/framework/views',
];

function skipListFor({ firstCopy }) {
  return firstCopy ? [...ALWAYS_SKIP] : [...ALWAYS_SKIP, ...UPGRADE_SKIP];
}

function normalizeRelative(relPath) {
  return String(relPath || '')
    .split('\\')
    .join('/')
    .replace(/^\.\/+/, '')
    .replace(/^\/+|\/+$/g, '');
}

/** True when relPath is a skip entry or lives underneath one. */
function shouldSkip(relPath, skipList) {
  const rel = normalizeRelative(relPath);
  if (!rel) return false;
  return skipList.some((entry) => rel === entry || rel.startsWith(`${entry}/`));
}

/**
 * Decide whether the bundle has to be copied. `marker` is the parsed
 * .flareweber-install.json (or null), `bundleId` identifies the shipped
 * payload (desktop version + Microweber version + fingerprint) and
 * `appExists` tells whether a previous copy is present.
 */
function copyPlan(marker, bundleId, appExists) {
  const upToDate = Boolean(appExists && marker && marker.copied === bundleId);
  if (upToDate) return { copy: false, firstCopy: false };
  // Without a marker an existing directory is a first copy that never
  // finished. Treating it as an upgrade would skip the config files it still
  // lacks.
  return { copy: true, firstCopy: !appExists || !marker };
}

module.exports = {
  ALWAYS_SKIP,
  UPGRADE_SKIP,
  UPGRADE_REFRESH,
  REQUIRED_DIRS,
  skipListFor,
  shouldSkip,
  copyPlan,
  normalizeRelative,
};

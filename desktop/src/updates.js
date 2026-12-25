'use strict';

const fs = require('fs');

const RELEASES_API = 'https://api.github.com/repos/Lebbitheplow/Flareweber/releases/latest';
// Always this fixed page, never a URL taken from the API response.
const RELEASES_PAGE = 'https://github.com/Lebbitheplow/Flareweber/releases/latest';
const CHECK_INTERVAL_MS = 24 * 60 * 60 * 1000;
const VERSION_RE = /^v?(\d+)\.(\d+)\.(\d+)(?:-([0-9a-z.-]+))?(?:\+[0-9a-z.-]+)?$/i;

function parseVersion(version) {
  const match = VERSION_RE.exec(String(version ?? '').trim());
  if (!match) return null;
  return {
    numbers: [Number(match[1]), Number(match[2]), Number(match[3])],
    pre: match[4] ? match[4].split('.') : [],
  };
}

function comparePrerelease(a, b) {
  // A release outranks its own pre-releases.
  if (!a.length || !b.length) return Math.sign(b.length - a.length);
  for (let i = 0; i < Math.max(a.length, b.length); i += 1) {
    if (a[i] === undefined) return -1;
    if (b[i] === undefined) return 1;
    const aNumeric = /^\d+$/.test(a[i]);
    const bNumeric = /^\d+$/.test(b[i]);
    if (aNumeric && bNumeric) {
      if (Number(a[i]) !== Number(b[i])) return Number(a[i]) < Number(b[i]) ? -1 : 1;
    } else if (aNumeric !== bNumeric) {
      return aNumeric ? -1 : 1;
    } else if (a[i] !== b[i]) {
      return a[i] < b[i] ? -1 : 1;
    }
  }
  return 0;
}

/** Semver order: -1, 0 or 1; null when either side is not a version. */
function compareVersions(left, right) {
  const a = parseVersion(left);
  const b = parseVersion(right);
  if (!a || !b) return null;
  for (let i = 0; i < 3; i += 1) {
    if (a.numbers[i] !== b.numbers[i]) return a.numbers[i] < b.numbers[i] ? -1 : 1;
  }
  return comparePrerelease(a.pre, b.pre);
}

function isNewer(candidate, current) {
  return compareVersions(candidate, current) === 1;
}

/** At most one request a day; a clock set back does not block checks forever. */
function isCheckDue(checkedAt, now) {
  const last = Number(checkedAt);
  return !Number.isFinite(last) || last <= 0 || last > now || now - last >= CHECK_INTERVAL_MS;
}

function readState(file) {
  try {
    return JSON.parse(fs.readFileSync(file, 'utf8')) || {};
  } catch {
    return {};
  }
}

/**
 * Returns { version, fresh } when a newer release is known, else null. `fresh`
 * is true when this call asked GitHub, false when the answer is remembered
 * from an earlier check. Never throws: a failed check is simply no news.
 */
async function checkForUpdate({ currentVersion, stateFile, now = Date.now(), fetchImpl = fetch }) {
  const state = readState(stateFile);
  const due = isCheckDue(state.checkedAt, now);
  let latest = state.latest;

  try {
    if (due) {
      // Recorded before the request so a failing network is not retried on
      // every launch either.
      fs.writeFileSync(stateFile, JSON.stringify({ checkedAt: now, latest }));
      const res = await fetchImpl(RELEASES_API, {
        headers: { Accept: 'application/vnd.github+json', 'User-Agent': 'update-check' },
        signal: AbortSignal.timeout(10000),
      });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const tag = String((await res.json()).tag_name || '');
      if (parseVersion(tag)) {
        latest = tag.replace(/^v/i, '');
        fs.writeFileSync(stateFile, JSON.stringify({ checkedAt: now, latest }));
      }
    }
  } catch {
    // offline, rate limited or no release yet
  }

  return isNewer(latest, currentVersion) ? { version: latest, fresh: due } : null;
}

module.exports = {
  RELEASES_API,
  RELEASES_PAGE,
  CHECK_INTERVAL_MS,
  checkForUpdate,
  compareVersions,
  isCheckDue,
  isNewer,
};

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('fs');
const os = require('os');
const path = require('path');
const updates = require('../src/updates');

const DAY = updates.CHECK_INTERVAL_MS;

function tempState(t, content) {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'fw-updates-'));
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  const file = path.join(dir, 'state.json');
  if (content) fs.writeFileSync(file, JSON.stringify(content));
  return file;
}

function release(tag, calls = []) {
  return async (url, options) => {
    calls.push({ url, options });
    return { ok: true, json: async () => ({ tag_name: tag, html_url: 'https://evil.example/' }) };
  };
}

test('compareVersions follows semver order', () => {
  const ordered = ['0.1.0', '0.2.0-alpha', '0.2.0-alpha.2', '0.2.0-alpha.10', '0.2.0-beta', '0.2.0', '0.10.0', '1.0.0'];
  for (let i = 0; i < ordered.length; i += 1) {
    for (let j = 0; j < ordered.length; j += 1) {
      assert.equal(updates.compareVersions(ordered[i], ordered[j]), Math.sign(i - j), `${ordered[i]} ${ordered[j]}`);
    }
  }
});

test('a leading v and build metadata do not matter', () => {
  assert.equal(updates.compareVersions('v1.2.3', '1.2.3+build.5'), 0);
});

test('values that are not versions are never newer', () => {
  for (const bad of ['', null, undefined, 'latest', '1.2', '1.2.3.4', 'v1.2.3 beta']) {
    assert.equal(updates.compareVersions(bad, '1.0.0'), null);
    assert.equal(updates.isNewer(bad, '1.0.0'), false);
  }
});

test('checks at most once a day', () => {
  const now = 10 * DAY;
  assert.equal(updates.isCheckDue(undefined, now), true);
  assert.equal(updates.isCheckDue(now - DAY + 1, now), false);
  assert.equal(updates.isCheckDue(now - DAY, now), true);
  assert.equal(updates.isCheckDue(now + 1000, now), true);
});

test('a newer release is reported once as fresh, then remembered without a request', async (t) => {
  const stateFile = tempState(t);
  const calls = [];
  const options = { currentVersion: '0.1.0', stateFile, now: 5 * DAY, fetchImpl: release('v0.2.0', calls) };

  assert.deepEqual(await updates.checkForUpdate(options), { version: '0.2.0', fresh: true });
  assert.deepEqual(await updates.checkForUpdate({ ...options, now: 5 * DAY + 1 }), { version: '0.2.0', fresh: false });
  assert.equal(calls.length, 1);
  assert.equal(calls[0].url, updates.RELEASES_API);
  assert.deepEqual(Object.keys(calls[0].options.headers).sort(), ['Accept', 'User-Agent']);
  assert.doesNotMatch(calls[0].options.headers['User-Agent'], /\d/);
});

test('the same or an older release is no news', async (t) => {
  const stateFile = tempState(t);
  assert.equal(await updates.checkForUpdate({ currentVersion: '0.2.0', stateFile, fetchImpl: release('v0.2.0') }), null);
});

test('failures are silent and also count as the daily check', async (t) => {
  const stateFile = tempState(t);
  let calls = 0;
  const fail = async () => {
    calls += 1;
    throw new Error('offline');
  };
  const options = { currentVersion: '0.1.0', stateFile, now: 5 * DAY, fetchImpl: fail };
  assert.equal(await updates.checkForUpdate(options), null);
  assert.equal(await updates.checkForUpdate(options), null);
  assert.equal(calls, 1);

  const notFound = { ...options, now: 7 * DAY, fetchImpl: async () => ({ ok: false, status: 404 }) };
  assert.equal(await updates.checkForUpdate(notFound), null);
});

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { FirstRun } = require('../src/first-run');

function put(root, files) {
  for (const [rel, content] of Object.entries(files)) {
    const file = path.join(root, rel);
    fs.mkdirSync(path.dirname(file), { recursive: true });
    fs.writeFileSync(file, content);
  }
}

function setup(t) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'fw-first-run-'));
  t.after(() => fs.rmSync(root, { recursive: true, force: true }));
  const dataDir = path.join(root, 'data');
  const paths = {
    appDir: path.join(root, 'app'),
    bundledAppDir: path.join(root, 'bundle'),
    dataDir,
    databaseFile: path.join(dataDir, 'database.sqlite'),
    logFile: path.join(dataDir, 'logs', 'php-server.log'),
    credentialsFile: path.join(dataDir, 'admin-credentials.json'),
    phpBinary: 'php',
  };
  put(paths.bundledAppDir, {
    artisan: 'new',
    'version.txt': '2.0.23',
    'vendor/autoload.php': 'new',
    'config/app.php': 'shipped',
  });
  const run = new FirstRun(paths, { bundleVersion: '0.2.0' });
  const commands = [];
  run.runArtisan = async (args) => commands.push(args[0]);
  const read = (rel) => fs.readFileSync(path.join(paths.appDir, rel), 'utf8');
  return { run, paths, commands, read };
}

function putOldInstall(paths) {
  put(paths.appDir, {
    artisan: 'old',
    'version.txt': '2.0.20',
    '.flareweber-install.json': JSON.stringify({ copied: '0.1.0:2.0.20:x', installedAt: 'then' }),
    'config/app.php': 'APP_KEY of the user',
    'vendor/autoload.php': 'old',
    'vendor/removed/upstream.php': 'old',
    'bootstrap/cache/services.php': 'stale',
    'storage/framework/views/compiled.php': 'stale',
    'storage/framework/sessions/abc': 'session',
    'userfiles/media/photo.jpg': 'photo',
    'userfiles/modules/own/index.php': 'own module',
  });
  put(paths.dataDir, { 'database.sqlite': 'old database' });
}

test('a first launch copies, installs and creates the module tables', async (t) => {
  const { run, commands, read } = setup(t);
  assert.equal(await run.ensureAppCopied(), true);
  assert.equal(read('config/app.php'), 'shipped');
  assert.equal(await run.ensureMigrated(), false);

  assert.equal(await run.ensureInstalled(), true);
  assert.equal(await run.ensureMigrated(), true);
  assert.deepEqual(commands, ['microweber:install', 'migrate', 'microweber:reload-database', 'migrate']);

  // The next launch has nothing left to do.
  assert.equal(await run.ensureAppCopied(), false);
  assert.equal(await run.ensureInstalled(), false);
  assert.equal(await run.ensureMigrated(), false);
});

test('an upgrade refreshes code, keeps user data, then migrates once', async (t) => {
  const { run, paths, commands, read } = setup(t);
  putOldInstall(paths);

  assert.equal(await run.ensureAppCopied(), true);
  const exists = (rel) => fs.existsSync(path.join(paths.appDir, rel));

  assert.equal(read('version.txt'), '2.0.23');
  assert.equal(read('vendor/autoload.php'), 'new');
  assert.equal(exists('vendor/removed'), false);
  assert.equal(exists('bootstrap/cache/services.php'), false);
  assert.equal(exists('storage/framework/views/compiled.php'), false);
  assert.equal(exists('storage/framework/views'), true);

  assert.equal(read('config/app.php'), 'APP_KEY of the user');
  assert.equal(read('storage/framework/sessions/abc'), 'session');
  assert.equal(read('userfiles/media/photo.jpg'), 'photo');
  assert.equal(read('userfiles/modules/own/index.php'), 'own module');

  assert.equal(await run.ensureMigrated(), true);
  assert.deepEqual(commands, ['migrate', 'microweber:reload-database', 'migrate']);
  assert.equal(await run.ensureMigrated(), false);
});

test('a failed migration is retried and the first database backup is kept', async (t) => {
  const { run, paths } = setup(t);
  putOldInstall(paths);
  await run.ensureAppCopied();

  const backups = path.join(paths.dataDir, 'backups');
  const [backup] = fs.readdirSync(backups);
  assert.match(backup, /^database-before-0\.2\.0_2\.0\.23_[\w.-]+\.sqlite$/);

  run.runArtisan = async () => {
    fs.writeFileSync(paths.databaseFile, 'half migrated');
    throw new Error('Database update failed');
  };
  await assert.rejects(run.ensureMigrated(), /Database update failed/);
  assert.equal(run.readMarker().migrationPending, true);

  await run.backupDatabase(run.bundleId());
  assert.deepEqual(fs.readdirSync(backups), [backup]);
  assert.equal(fs.readFileSync(path.join(backups, backup), 'utf8'), 'old database');
});

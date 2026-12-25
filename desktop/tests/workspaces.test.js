'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('fs');
const os = require('os');
const path = require('path');
const ws = require('../src/workspaces');

function tempStore(t) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'fw-workspaces-'));
  t.after(() => fs.rmSync(root, { recursive: true, force: true }));
  return new ws.WorkspaceStore(root);
}

const BAD_SLUGS = [
  '', '.', '..', '../x', 'a/b', 'a\\b', '/etc', 'C:', 'a.b', 'A', 'a b', '-a', 'a-', 'a\0', 'a\n', 'nul', 'com1',
  'a'.repeat(41), null, undefined, 5, ['a'],
];

test('only plain lowercase slugs are valid', () => {
  for (const good of ['a', 'default', 'my-shop', 'shop-2', 'a'.repeat(40)]) assert.equal(ws.isValidSlug(good), true, good);
  for (const bad of BAD_SLUGS) assert.equal(ws.isValidSlug(bad), false, String(bad));
});

test('invalid slugs never become a path or a partition', () => {
  for (const bad of BAD_SLUGS) {
    assert.throws(() => ws.workspaceDirs('/data', bad), /Invalid workspace/);
    assert.throws(() => ws.partitionFor(bad), /Invalid workspace/);
  }
});

test('the default workspace stays in the original directories and session', () => {
  assert.deepEqual(ws.workspaceDirs('/data', 'default'), {
    appDir: path.join('/data', 'app'),
    dataDir: path.join('/data', 'data'),
  });
  assert.equal(ws.partitionFor('default'), undefined);
});

test('other workspaces get their own directories and session partition', () => {
  assert.deepEqual(ws.workspaceDirs('/data', 'shop'), {
    appDir: path.join('/data', 'workspaces', 'shop', 'app'),
    dataDir: path.join('/data', 'workspaces', 'shop', 'data'),
  });
  assert.equal(ws.partitionFor('shop'), 'persist:workspace-shop');
});

test('slugFor turns any name into a free, valid slug', () => {
  assert.equal(ws.slugFor('My Shop!'), 'my-shop');
  assert.equal(ws.slugFor('Café Übergröße'), 'cafe-ubergro-e');
  assert.equal(ws.slugFor('../../etc/passwd'), 'etc-passwd');
  assert.equal(ws.slugFor('网站'), 'workspace');
  assert.equal(ws.slugFor('Default'), 'default-2');
  assert.equal(ws.slugFor('NUL'), 'nul-2');
  assert.equal(ws.slugFor('shop', ['shop', 'shop-2']), 'shop-3');
  assert.equal(ws.slugFor('x'.repeat(80), ['x'.repeat(40)]), `${'x'.repeat(38)}-2`);
});

test('cleanName trims, drops control characters and limits the length', () => {
  assert.equal(ws.cleanName('  My\n\tshop \u202e'), 'My shop');
  assert.equal(ws.cleanName(' \n '), null);
  assert.equal(ws.cleanName(null), null);
  assert.equal([...ws.cleanName('😀'.repeat(90))].length, 60);
});

test('a fresh install has just the default workspace and writes nothing', (t) => {
  const store = tempStore(t);
  assert.equal(store.current(), 'default');
  assert.deepEqual(store.list(), [{ slug: 'default', name: 'Default' }]);
  assert.deepEqual(fs.readdirSync(store.root), []);
});

test('create registers a workspace without switching to it, select switches', (t) => {
  const store = tempStore(t);
  assert.deepEqual(store.create('My Shop'), { slug: 'my-shop', name: 'My Shop' });
  assert.equal(store.current(), 'default');

  store.select('my-shop');
  const reopened = new ws.WorkspaceStore(store.root);
  assert.equal(reopened.current(), 'my-shop');
  assert.deepEqual(reopened.list(), [
    { slug: 'default', name: 'Default' },
    { slug: 'my-shop', name: 'My Shop' },
  ]);

  store.select('default');
  assert.equal(reopened.current(), 'default');
});

test('create refuses empty and duplicate names', (t) => {
  const store = tempStore(t);
  store.create('Shop');
  assert.throws(() => store.create('  '), /Enter a name/);
  assert.throws(() => store.create('shop'), /already exists/);
  assert.throws(() => store.create('Default'), /already exists/);
});

test('select refuses unknown and invalid slugs', (t) => {
  const store = tempStore(t);
  assert.throws(() => store.select('nope'), /Unknown workspace/);
  assert.throws(() => store.select('../../x'), /Unknown workspace/);
});

test('a tampered or damaged workspaces.json falls back safely', (t) => {
  const store = tempStore(t);
  store.create('Shop');

  fs.writeFileSync(store.file, JSON.stringify({ current: '../../x', list: [{ slug: '../../x', name: 'x' }, null] }));
  assert.equal(store.current(), 'default');
  assert.deepEqual(store.list().map((entry) => entry.slug), ['default', 'shop']);

  fs.writeFileSync(store.file, '{broken');
  assert.deepEqual(store.list(), [{ slug: 'default', name: 'Default' }, { slug: 'shop', name: 'shop' }]);
});

test('a deleted workspace folder disappears and is no longer current', (t) => {
  const store = tempStore(t);
  store.create('Shop');
  store.select('shop');
  fs.rmSync(path.join(store.folder, 'shop'), { recursive: true });
  assert.equal(store.current(), 'default');
  assert.equal(store.list().length, 1);
});

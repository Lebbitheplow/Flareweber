'use strict';

const fs = require('fs');
const path = require('path');

/**
 * Workspaces keep separate websites apart: every workspace has its own copy
 * of the Microweber app plus its own data directory (database, credentials,
 * port, logs). The original userData/app + userData/data pair is the
 * "default" workspace and stays exactly where it always was; the others live
 * under userData/workspaces/<slug>/. Free of electron so it can be tested.
 */

const DEFAULT_SLUG = 'default';
const DEFAULT_NAME = 'Default';
const MAX_SLUG = 40;
const MAX_NAME = 60;
const SLUG_RE = /^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?$/;
// Device names Windows refuses as directory names.
const RESERVED = /^(con|prn|aux|nul|com\d|lpt\d)$/;

/** The only gate between a slug and the file system. */
function isValidSlug(slug) {
  return typeof slug === 'string' && SLUG_RE.test(slug) && !RESERVED.test(slug);
}

/** Collapse whitespace and control characters; null when nothing is left. */
function cleanName(name) {
  const text = String(name ?? '')
    .replace(/[\s\p{C}]+/gu, ' ')
    .trim();
  return [...text].slice(0, MAX_NAME).join('').trim() || null;
}

/** Derive a free slug from a display name. */
function slugFor(name, taken = []) {
  const base =
    String(name ?? '')
      .normalize('NFKD')
      .replace(/\p{M}+/gu, '')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .slice(0, MAX_SLUG)
      .replace(/^-+|-+$/g, '') || 'workspace';

  const used = new Set([...taken, DEFAULT_SLUG]);
  for (let n = 1; ; n += 1) {
    const suffix = n === 1 ? '' : `-${n}`;
    const slug = `${base.slice(0, MAX_SLUG - suffix.length).replace(/-+$/, '')}${suffix}`;
    if (isValidSlug(slug) && !used.has(slug)) return slug;
  }
}

/** App and data directories of a workspace below the storage root. */
function workspaceDirs(root, slug) {
  if (!isValidSlug(slug)) throw new Error('Invalid workspace name.');
  const base = slug === DEFAULT_SLUG ? root : path.join(root, 'workspaces', slug);
  return { appDir: path.join(base, 'app'), dataDir: path.join(base, 'data') };
}

/**
 * Electron session partition. All workspaces are served from the same
 * loopback origin, so without this the login cookie of one would be sent to
 * the next. The default workspace keeps the default session.
 */
function partitionFor(slug) {
  if (!isValidSlug(slug)) throw new Error('Invalid workspace name.');
  return slug === DEFAULT_SLUG ? undefined : `persist:workspace-${slug}`;
}

class WorkspaceStore {
  constructor(root) {
    this.root = root;
    this.file = path.join(root, 'workspaces.json');
    this.folder = path.join(root, 'workspaces');
  }

  read() {
    try {
      const data = JSON.parse(fs.readFileSync(this.file, 'utf8'));
      return data && typeof data === 'object' ? data : {};
    } catch {
      return {};
    }
  }

  write(data) {
    fs.mkdirSync(this.root, { recursive: true });
    const tmp = `${this.file}.tmp`;
    fs.writeFileSync(tmp, JSON.stringify(data, null, 2));
    fs.renameSync(tmp, this.file);
  }

  /**
   * The directories are the source of truth, workspaces.json only adds the
   * display names: a lost or damaged file never hides a website, and a
   * folder the user deleted disappears from the menu.
   */
  list() {
    const stored = this.read().list;
    const names = new Map(
      (Array.isArray(stored) ? stored : []).map((entry) => [entry?.slug, cleanName(entry?.name)])
    );

    let slugs = [];
    try {
      slugs = fs
        .readdirSync(this.folder, { withFileTypes: true })
        .filter((entry) => entry.isDirectory() && isValidSlug(entry.name) && entry.name !== DEFAULT_SLUG)
        .map((entry) => entry.name);
    } catch {
      // no extra workspaces yet
    }

    return [
      { slug: DEFAULT_SLUG, name: names.get(DEFAULT_SLUG) || DEFAULT_NAME },
      ...slugs
        .map((slug) => ({ slug, name: names.get(slug) || slug }))
        .sort((a, b) => a.name.localeCompare(b.name) || a.slug.localeCompare(b.slug)),
    ];
  }

  has(slug) {
    return isValidSlug(slug) && this.list().some((entry) => entry.slug === slug);
  }

  current() {
    const slug = this.read().current;
    return this.has(slug) ? slug : DEFAULT_SLUG;
  }

  select(slug) {
    if (!this.has(slug)) throw new Error('Unknown workspace.');
    this.write({ current: slug, list: this.list() });
  }

  /** Registers an empty workspace; the app is copied into it on next launch. */
  create(name) {
    const display = cleanName(name);
    if (!display) throw new Error('Enter a name for the workspace.');

    const list = this.list();
    if (list.some((entry) => entry.name.toLowerCase() === display.toLowerCase())) {
      throw new Error('A workspace with this name already exists.');
    }

    const current = this.current();
    const slug = slugFor(display, list.map((entry) => entry.slug));
    fs.mkdirSync(path.join(this.folder, slug), { recursive: true });
    this.write({ current, list: [...list, { slug, name: display }] });
    return { slug, name: display };
  }
}

module.exports = {
  DEFAULT_SLUG,
  WorkspaceStore,
  cleanName,
  isValidSlug,
  partitionFor,
  slugFor,
  workspaceDirs,
};

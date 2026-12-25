'use strict';

const { app, ipcMain } = require('electron');
const deepLink = require('./deep-link');
const nav = require('./navigation');
const { openDialogWindow } = require('./dialog-window');

/**
 * Electron side of the workspaces: the "New Workspace" prompt, switching
 * (persist the choice, relaunch) and the calls the admin page may make.
 */
class WorkspaceControl {
  constructor({ store, current, getWindow, getLocalUrl }) {
    this.store = store;
    this.current = current;
    this.getWindow = getWindow;
    this.getLocalUrl = getLocalUrl;
    this.prompt = null;
  }

  /** Returns false when `slug` is already open. */
  switchTo(slug) {
    if (slug === this.current) return false;
    this.store.select(slug);
    this.relaunch();
    return true;
  }

  relaunch() {
    app.relaunch({
      // Inside an AppImage execPath points into a mount that disappears when
      // this process exits.
      ...(process.env.APPIMAGE ? { execPath: process.env.APPIMAGE } : {}),
      // An OAuth callback this instance was started with is not replayed.
      args: process.argv.slice(1).filter((arg) => !deepLink.isDeepLink(arg)),
    });
    app.quit();
  }

  /** Asks for a name, creates the workspace and opens it; null when cancelled. */
  promptNew() {
    if (!this.prompt) {
      this.prompt = this.askAndCreate().finally(() => {
        this.prompt = null;
      });
    }
    return this.prompt;
  }

  async askAndCreate() {
    let created = null;
    await openDialogWindow({
      parent: this.getWindow(),
      title: 'New Workspace',
      message: 'Name the new workspace',
      detail: 'It gets its own pages, media, shop and connections. FlareWeber restarts to set it up.',
      input: { placeholder: 'My second website' },
      confirmLabel: 'Create',
      submit: (name) => {
        created = this.store.create(name);
      },
    });
    if (created) this.switchTo(created.slug);
    return created;
  }

  menu(openFolder) {
    return {
      label: 'Workspaces',
      submenu: [
        ...this.store.list().map(({ slug, name }) => ({
          label: name.replace(/&/g, '&&'),
          type: 'radio',
          checked: slug === this.current,
          click: () => this.switchTo(slug),
        })),
        { type: 'separator' },
        { label: 'New Workspace...', click: () => this.promptNew() },
        { label: 'Open Workspaces Folder', click: openFolder },
      ],
    };
  }

  registerIpc() {
    // Only the top frame of the local site may list, create or switch.
    const handle = (channel, handler) =>
      ipcMain.handle(channel, (event, ...args) => {
        if (!nav.isTrustedFrame(event.senderFrame, this.getLocalUrl())) {
          throw new Error('Not allowed from this page.');
        }
        return handler(...args);
      });

    handle('flareweber:workspaces', () => ({ current: this.current, list: this.store.list() }));
    handle('flareweber:new-workspace', () => this.promptNew());
    handle('flareweber:switch-workspace', (slug) => this.switchTo(slug));
  }
}

module.exports = { WorkspaceControl };

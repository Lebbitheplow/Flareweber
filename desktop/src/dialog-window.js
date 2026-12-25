'use strict';

const path = require('path');
const { BrowserWindow } = require('electron');

/**
 * Small native-looking window with a message, an optional text field and two
 * buttons. Electron has no prompt(), and its message boxes block the app on
 * macOS when they have no parent window.
 *
 * Resolves with { confirmed, value }. `submit(value)` may throw to keep the
 * window open and show the message below the field.
 */
function openDialogWindow({
  parent = null,
  title,
  message,
  detail = '',
  input = null,
  confirmLabel = 'OK',
  cancelLabel = 'Cancel',
  submit = () => {},
}) {
  return new Promise((resolve) => {
    const win = new BrowserWindow({
      width: 440,
      height: input ? 250 : 210,
      useContentSize: true,
      resizable: false,
      minimizable: false,
      maximizable: false,
      fullscreenable: false,
      title,
      show: false,
      backgroundColor: '#0d1117',
      ...(parent && !parent.isDestroyed() ? { parent, modal: true } : {}),
      webPreferences: {
        preload: path.join(__dirname, 'dialog-preload.js'),
        partition: 'dialog',
        sandbox: true,
        contextIsolation: true,
        nodeIntegration: false,
      },
    });
    win.removeMenu();

    let result = { confirmed: false, value: null };
    const contents = win.webContents;
    contents.setWindowOpenHandler(() => ({ action: 'deny' }));
    contents.on('will-navigate', (event) => event.preventDefault());

    // Scoped to this window's webContents, so no other page can reach them.
    contents.ipc.handle('dialog:config', () => ({
      title,
      message,
      detail,
      input,
      confirmLabel,
      cancelLabel,
    }));
    contents.ipc.handle('dialog:confirm', (_event, raw) => {
      const value = input ? String(raw ?? '').slice(0, 200) : null;
      try {
        submit(value);
      } catch (err) {
        return { error: err.message };
      }
      result = { confirmed: true, value };
      setImmediate(() => win.destroy());
      return {};
    });
    contents.ipc.on('dialog:cancel', () => win.destroy());

    win.once('ready-to-show', () => win.show());
    win.once('closed', () => resolve(result));
    win.loadFile(path.join(__dirname, 'dialog.html'));
  });
}

module.exports = { openDialogWindow };

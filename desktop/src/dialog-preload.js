'use strict';

const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('dialogHost', {
  config: () => ipcRenderer.invoke('dialog:config'),
  confirm: (value) => ipcRenderer.invoke('dialog:confirm', value),
  cancel: () => ipcRenderer.send('dialog:cancel'),
});

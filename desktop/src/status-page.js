'use strict';

// Shared by loading.html and error.html. It has to be a separate file: their
// Content-Security-Policy (script-src 'self') blocks inline scripts.
const messageEl = document.getElementById('message');
const noticeEl = document.getElementById('notice');

function render(status) {
  if (status.message) messageEl.textContent = status.message;
  if (noticeEl) noticeEl.textContent = status.notice || '';
}

window.flareweber.getStatus().then(render);
window.flareweber.onStatus(render);

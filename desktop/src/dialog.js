'use strict';

const byId = (id) => document.getElementById(id);

window.dialogHost.config().then((config) => {
  document.title = config.title;
  byId('message').textContent = config.message;
  byId('detail').textContent = config.detail;
  byId('confirm').textContent = config.confirmLabel;
  byId('cancel').textContent = config.cancelLabel;

  const field = byId('value');
  if (config.input) {
    field.hidden = false;
    field.placeholder = config.input.placeholder || '';
    field.setAttribute('aria-label', config.message);
    field.focus();
  } else {
    byId('confirm').focus();
  }
});

byId('form').addEventListener('submit', async (event) => {
  event.preventDefault();
  byId('confirm').disabled = true;
  const { error } = await window.dialogHost.confirm(byId('value').value);
  byId('error').textContent = error || '';
  byId('confirm').disabled = false;
});

byId('cancel').addEventListener('click', () => window.dialogHost.cancel());
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape') window.dialogHost.cancel();
});

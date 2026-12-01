const ERROR_MESSAGES = {
  ad: 'Access denied.',
  as: 'The game has already started.',
  aS: 'The game has already stopped.',
  bo: 'That operation is not supported.',
  br: 'The request was invalid.',
  'B&': 'Banned.',
  cjag: 'You cannot join another game.',
  CL: 'Turn off caps lock and try again.',
  cscf: 'The custom card set could not be found.',
  dnhc: 'You do not have that card.',
  gf: 'That game is full.',
  ic: 'Invalid card.',
  ig: 'That game no longer exists.',
  iid: 'ID code must be 8–100 characters.',
  in: 'Nickname must be 3–30 letters, digits, or underscores and cannot start with a digit.',
  mtl: 'Message cannot exceed 200 characters.',
  niu: 'That nickname is already in use.',
  nec: 'The selected card sets do not contain enough cards.',
  nep: 'At least three players are required to start.',
  ngh: 'Only the host can do that.',
  nitg: 'You are not in that game.',
  nj: 'Only the judge can choose a winner.',
  nr: 'Register before using this feature.',
  nyt: 'It is not your turn.',
  pac: 'You already played all required cards.',
  rm: 'Do not repeat the same message.',
  se: 'Your session expired. Refresh the page.',
  tf: 'You are sending messages too quickly.',
  tmg: 'The server has reached its game limit.',
  tmu: 'The server has reached its user limit.',
  wp: 'Incorrect game password.'
};

export function errorMessage(error) {
  if (error && typeof error === 'object') {
    error = error.error ?? error.message ?? error.code;
  }
  return ERROR_MESSAGES[error] ?? (typeof error === 'string' ? error : 'Something went wrong.');
}

export function qs(selector, root = document) {
  return root.querySelector(selector);
}

export function element(tag, options = {}) {
  const node = document.createElement(tag);
  if (options.className) node.className = options.className;
  if (options.text !== undefined) node.textContent = String(options.text);
  if (options.id) node.id = options.id;
  if (options.attributes) {
    for (const [name, value] of Object.entries(options.attributes)) {
      if (value === false || value === null || value === undefined) continue;
      node.setAttribute(name, value === true ? '' : String(value));
    }
  }
  return node;
}

export function setBusy(form, busy) {
  if (!form) return;
  form.setAttribute('aria-busy', String(busy));
  const controls = form.querySelectorAll('button, input, select, textarea');
  for (const control of controls) control.disabled = busy;
}

export function announce(message, type = 'info') {
  const region = qs('#live-region');
  if (!region) return;
  region.textContent = '';
  window.setTimeout(() => {
    region.className = `visually-hidden text-${type === 'danger' ? 'danger' : 'body'}`;
    region.textContent = message;
  }, 10);
}

export function showAlert(container, message, type = 'danger') {
  if (!container) {
    announce(message, type);
    return;
  }
  container.replaceChildren();
  const alert = element('div', {
    className: `alert alert-${type} py-2 mb-2`,
    text: message,
    attributes: { role: type === 'danger' ? 'alert' : 'status' }
  });
  container.append(alert);
}

export function bindPresetDeck(form, alert) {
  const button = form?.querySelector('[data-preset-deck-load]');
  const select = form?.querySelector('[data-preset-deck-select]');
  if (!form || !button || !select) return;

  button.addEventListener('click', () => {
    if (!select.value) {
      showAlert(alert, 'Select a preset card set.', 'warning');
      return;
    }
    form.elements.url.value = select.value;
    if (form.elements.json) form.elements.json.value = '';
    form.requestSubmit();
  });
}

export function showToast(message, type = 'primary') {
  const host = qs('#toast-host');
  if (!host) return announce(message, type);
  const toast = element('div', {
    className: `toast align-items-center text-bg-${type} border-0`,
    attributes: { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true' }
  });
  const wrapper = element('div', { className: 'd-flex' });
  wrapper.append(element('div', { className: 'toast-body', text: message }));
  const close = element('button', {
    className: 'btn-close btn-close-white me-2 m-auto',
    attributes: { type: 'button', 'data-bs-dismiss': 'toast', 'aria-label': 'Close' }
  });
  wrapper.append(close);
  toast.append(wrapper);
  host.append(toast);
  const instance = bootstrap.Toast.getOrCreateInstance(toast, { delay: 4000 });
  toast.addEventListener('hidden.bs.toast', () => toast.remove(), { once: true });
  instance.show();
}

export function formatState(state) {
  return ({ l: 'Not Started', p: 'Playing', j: 'Judging', ro: 'Round Over' })[state] ?? state ?? 'Unknown';
}

export function formatNumber(value) {
  return new Intl.NumberFormat().format(Number(value) || 0);
}

export function getGameId(path = location.pathname) {
  const match = path.match(/\/game\/(\d+)\/?$/);
  return match ? Number(match[1]) : null;
}

export function createChat(socket, { formId, logId, event = 'chat', payload = () => ({}) }) {
  const form = qs(formId);
  const log = qs(logId);
  if (!form || !log) return { append() {}, clear() {} };

  const append = (data) => {
    const line = element('div', { className: 'chat-line px-2 py-2 small' });
    if (data.wall) line.dataset.wall = 'true';
    if (data.emote) {
      line.append(element('span', { className: 'fst-italic', text: `${data.from ?? 'Someone'} ${data.message ?? ''}` }));
    } else {
      const who = element('strong', { text: `${data.sigil ?? ''}${data.from ?? 'Server'}` });
      line.append(who, document.createTextNode(': '), document.createTextNode(String(data.message ?? '')));
    }
    log.append(line);
    while (log.children.length > 150) log.firstElementChild.remove();
    log.scrollTop = log.scrollHeight;
  };

  socket.on(event, append);
  form.addEventListener('submit', async (submitEvent) => {
    submitEvent.preventDefault();
    if (!form.reportValidity()) return;
    const message = form.elements.message.value.trim();
    if (!message) return;
    setBusy(form, true);
    try {
      await socket.request(event, { ...payload(), message, emote: Boolean(form.elements.emote?.checked), wall: Boolean(form.elements.wall?.checked) });
      form.reset();
      form.elements.message.focus();
    } catch (error) {
      showToast(errorMessage(error), 'danger');
    } finally {
      setBusy(form, false);
    }
  });
  return { append, clear: () => log.replaceChildren() };
}

export function renderCard(card, { black = false, back = false, interactive = false, backText = 'Pretend You’re Xyzzy' } = {}) {
  const node = element(interactive ? 'button' : 'div', {
    className: `playing-card${black ? ' black' : ''}${back ? ' back' : ''}`,
    attributes: interactive ? { type: 'button' } : {}
  });
  node.append(element('span', { text: back ? backText : String(card?.T ?? '') }));
  if (!back) {
    const meta = [];
    if (black) {
      if (card?.PK) meta.push(`PICK ${card.PK}`);
      if (card?.D) meta.push(`DRAW ${card.D}`);
    }
    if (meta.length) node.append(element('span', { className: 'small mt-3', text: meta.join(' · ') }));
    node.append(element('span', { className: 'card-watermark mt-3', text: card?.W ?? '' }));
  }
  return node;
}

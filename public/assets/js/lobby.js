import { bindPresetDeck, createChat, element, errorMessage, formatNumber, qs, setBusy, showAlert, showToast } from './ui.js';

function gameStateLabel(state) {
  return state === 'l' ? 'Not Started' : 'In Progress';
}

function gameOptionsFromForm(form) {
  const selectedDecks = [...form.querySelectorAll('[name="cardSetIds"]:checked')].map((input) => Number(input.value));
  return {
    playerLimit: Number(form.elements.playerLimit.value),
    spectatorLimit: Number(form.elements.spectatorLimit.value),
    scoreGoal: Number(form.elements.scoreGoal.value),
    blanksInDeck: Number(form.elements.blanksInDeck.value),
    timerMultiplier: form.elements.timerMultiplier.value,
    password: form.elements.password.value,
    cardSetIds: selectedDecks
  };
}

export async function initLobby({ socket }) {
  let decks = [];
  let users = [];
  let customDeckTokens = [];
  let pendingJoin = null;
  const gamesBody = qs('#games-body');
  const gameCount = qs('#game-count');
  const deckSearch = qs('#deck-search');
  const deckList = qs('#deck-selector');
  const createForm = qs('#create-game-form');

  createChat(socket, { formId: '#global-chat-form', logId: '#global-chat-log' });

  function renderDecks(filter = '') {
    if (!deckList) return;
    deckList.replaceChildren();
    const query = filter.trim().toLocaleLowerCase();
    const filtered = decks.filter((deck) => String(deck.name ?? '').toLocaleLowerCase().includes(query));
    if (!filtered.length) {
      deckList.append(element('p', { className: 'text-body-secondary small mb-0', text: 'No card sets match.' }));
      return;
    }
    for (const deck of filtered) {
      const label = element('label', { className: 'list-group-item d-flex gap-2 align-items-start' });
      const input = element('input', {
        className: 'form-check-input flex-shrink-0',
        attributes: { type: 'checkbox', name: 'cardSetIds', value: deck.id, checked: Boolean(deck.isBaseDeck) }
      });
      const content = element('span');
      content.append(
        element('strong', { className: 'd-block', text: deck.name }),
        element('small', { className: 'text-body-secondary', text: `${formatNumber(deck.blackCardsInDeck)} black · ${formatNumber(deck.whiteCardsInDeck)} white` })
      );
      label.append(input, content);
      deckList.append(label);
    }
  }

  async function loadDecks() {
    try {
      decks = await socket.request('deck:list');
      renderDecks(deckSearch?.value ?? '');
    } catch (error) {
      showAlert(qs('#create-game-alert'), errorMessage(error), 'warning');
    }
  }

  async function refreshUsers() {
    try {
      users = await socket.request('users:list');
      qs('#users-count').textContent = String(users.length);
      const list = qs('#users-list');
      list.replaceChildren();
      for (const nickname of users) list.append(element('li', { className: 'list-group-item', text: nickname }));
    } catch (error) {
      showToast(errorMessage(error), 'danger');
    }
  }

  async function joinGame(gameId, password = '', spectator = false) {
    try {
      await socket.request(spectator ? 'game:spectate' : 'game:join', { gameId, password });
      location.assign(`/game/${encodeURIComponent(gameId)}`);
    } catch (error) {
      if (error?.error === 'wp') {
        pendingJoin = { gameId, spectator };
        qs('#join-password-game').value = String(gameId);
        bootstrap.Modal.getOrCreateInstance(qs('#join-password-modal')).show();
        return;
      }
      showToast(errorMessage(error), 'danger');
    }
  }

  qs('#join-password-form')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!pendingJoin || !form.reportValidity()) return;
    setBusy(form, true);
    try {
      await socket.request(pendingJoin.spectator ? 'game:spectate' : 'game:join', {
        gameId: pendingJoin.gameId,
        password: form.elements.password.value
      });
      location.assign(`/game/${encodeURIComponent(pendingJoin.gameId)}`);
    } catch (error) {
      showAlert(qs('#join-password-alert'), errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  });

  async function refreshGames() {
    if (!gamesBody) return;
    try {
      const games = await socket.request('game:list');
      gamesBody.replaceChildren();
      gameCount.textContent = String(games.length);
      if (!games.length) {
        const row = element('tr');
        const cell = element('td', { className: 'text-center text-body-secondary py-4', text: 'No games yet. Create the first one.', attributes: { colspan: '8' } });
        row.append(cell);
        gamesBody.append(row);
        return;
      }
      for (const game of games) {
        const row = element('tr');
        const playerCount = game.playerCount ?? game.P?.length ?? 0;
        const playerLimit = game.playerLimit ?? game.go?.pL ?? 0;
        const state = game.state ?? game.S;
        const joinable = state === 'l' && playerCount < playerLimit;
        if (joinable) row.classList.add('game-table-row-joinable');
        const values = [
          `#${game.gameId ?? game.gid}`,
          game.host ?? game.H ?? '—',
          gameStateLabel(state),
          `${playerCount}/${playerLimit}`,
          `${game.spectatorCount ?? game.V?.length ?? 0}/${game.spectatorLimit ?? game.go?.vL ?? 0}`,
          game.hasPassword ?? game.hp ? 'Yes' : 'No',
          (game.cardSetNames ?? []).join(', ') || 'Default'
        ];
        for (const value of values) row.append(element('td', { text: value }));
        const actions = element('td', { className: 'text-end text-nowrap' });
        const join = element('button', { className: 'btn btn-sm btn-primary me-1', text: 'Join', attributes: { type: 'button', disabled: !joinable } });
        join.addEventListener('click', () => joinGame(Number(game.gameId ?? game.gid), '', false));
        const spectate = element('button', { className: 'btn btn-sm btn-outline-secondary', text: 'Watch', attributes: { type: 'button' } });
        spectate.addEventListener('click', () => joinGame(Number(game.gameId ?? game.gid), '', true));
        actions.append(join, spectate);
        row.append(actions);
        gamesBody.append(row);
      }
    } catch (error) {
      showAlert(qs('#lobby-alert'), errorMessage(error));
    }
  }

  createForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!createForm.reportValidity()) return;
    setBusy(createForm, true);
    showAlert(qs('#create-game-alert'), '', 'secondary');
    try {
      const result = await socket.request('game:create', { options: gameOptionsFromForm(createForm) });
      const gameId = result?.gameId ?? result?.gid;
      if (!gameId) throw new Error('The server did not return a game ID.');
      for (const deckToken of customDeckTokens) {
        await socket.request('deck:add', { gameId, deckToken });
      }
      location.assign(`/game/${encodeURIComponent(gameId)}`);
    } catch (error) {
      showAlert(qs('#create-game-alert'), errorMessage(error));
    } finally {
      setBusy(createForm, false);
    }
  });

  qs('#custom-deck-form')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const url = form.elements.url.value.trim();
    const json = form.elements.json.value.trim();
    if (!url && !json) return showAlert(qs('#custom-deck-alert'), 'Enter a URL or paste deck JSON.', 'warning');
    setBusy(form, true);
    try {
      const response = await fetch('/api/decks.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(url ? { url } : { json })
      });
      const body = await response.json();
      if (!response.ok || body.ok === false) throw body;
      customDeckTokens.push(body.deckToken);
      showAlert(qs('#custom-deck-alert'), `${body.deckInfo?.name ?? 'Custom deck'} validated and ready to add.`, 'success');
      form.reset();
    } catch (error) {
      showAlert(qs('#custom-deck-alert'), errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  });

  bindPresetDeck(qs('#custom-deck-form'), qs('#custom-deck-alert'));
  deckSearch?.addEventListener('input', () => renderDecks(deckSearch.value));
  qs('#refresh-games')?.addEventListener('click', refreshGames);
  qs('#refresh-users')?.addEventListener('click', refreshUsers);
  qs('#users-modal')?.addEventListener('show.bs.modal', refreshUsers);
  socket.on('gameListRefresh', refreshGames);
  socket.on('newPlayer', refreshUsers);
  socket.on('playerLeave', refreshUsers);

  socket.on('registered', async () => {
    await Promise.all([refreshGames(), refreshUsers(), loadDecks()]);
  });
}

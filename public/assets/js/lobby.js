import { bindPresetDeck, createChat, customDeckPayload, element, errorMessage, formatNumber, qs, setBusy, showAlert, showToast } from 'pyx/ui';
import { localizedUrl, t } from 'pyx/i18n';

function gameStateLabel(state) {
  return state === 'l' ? t('notStarted') : t('inProgress');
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
    allowMidGameJoin: form.elements.allowMidGameJoin.checked,
    cardSetIds: selectedDecks
  };
}

export async function initLobby({ socket }) {
  let decks = [];
  let users = [];
  const customDecks = [];
  const selectedBuiltInDecks = new Set();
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
    const filtered = [
      ...decks.map((deck) => ({ ...deck, custom: false })),
      ...customDecks.map((deck) => ({ ...deck, custom: true }))
    ].filter((deck) => String(deck.name ?? '').toLocaleLowerCase().includes(query));
    if (!filtered.length) {
      deckList.append(element('p', { className: 'text-body-secondary small mb-0', text: t('noCardSetsMatch') }));
      return;
    }
    for (const deck of filtered) {
      const label = element('label', { className: 'list-group-item d-flex gap-2 align-items-start' });
      const input = element('input', {
        className: 'form-check-input flex-shrink-0',
        attributes: {
          type: 'checkbox',
          name: deck.custom ? 'customDeckToken' : 'cardSetIds',
          value: deck.custom ? deck.token : deck.id,
          checked: deck.custom ? deck.selected : selectedBuiltInDecks.has(deck.id)
        }
      });
      const content = element('span');
      const heading = element('strong', { className: 'd-block', text: deck.name });
      if (deck.custom) heading.append(element('span', { className: 'badge text-bg-secondary custom-deck-badge', text: t('customDeck') }));
      content.append(
        heading,
        element('small', { className: 'text-body-secondary', text: `${formatNumber(deck.blackCardsInDeck)} ${t('blackCards')} · ${formatNumber(deck.whiteCardsInDeck)} ${t('whiteCards')}` })
      );
      input.addEventListener('change', () => {
        if (deck.custom) {
          const customDeck = customDecks.find((item) => item.token === deck.token);
          if (customDeck) customDeck.selected = input.checked;
        } else if (input.checked) {
          selectedBuiltInDecks.add(deck.id);
        } else {
          selectedBuiltInDecks.delete(deck.id);
        }
      });
      label.append(input, content);
      deckList.append(label);
    }
  }

  async function loadDecks() {
    try {
      decks = await socket.request('deck:list');
      if (!selectedBuiltInDecks.size) {
        for (const deck of decks) if (deck.isBaseDeck) selectedBuiltInDecks.add(deck.id);
      }
      renderDecks(deckSearch?.value ?? '');
    } catch (error) {
      showAlert(qs('#create-game-alert'), errorMessage(error), 'warning');
    }
  }

  async function refreshUsers() {
    try {
      users = await socket.request('users:list');
      qs('#users-count').textContent = t('online', { count: formatNumber(users.length) });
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
      location.assign(localizedUrl(`/game/${encodeURIComponent(gameId)}`));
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
      location.assign(localizedUrl(`/game/${encodeURIComponent(pendingJoin.gameId)}`));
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
      gameCount.textContent = t('gamesAvailable', { count: formatNumber(games.length) });
      if (!games.length) {
        const row = element('tr');
        const cell = element('td', { className: 'text-center text-body-secondary py-4 game-table-empty', text: t('noGamesYet'), attributes: { colspan: '8' } });
        row.append(cell);
        gamesBody.append(row);
        return;
      }
      for (const game of games) {
        const row = element('tr');
        const playerCount = game.playerCount ?? game.P?.length ?? 0;
        const playerLimit = game.playerLimit ?? game.go?.pL ?? 0;
        const state = game.state ?? game.S;
        const allowMidGameJoin = game.go?.aj ?? game.go?.allowMidGameJoin ?? game.options?.allowMidGameJoin ?? true;
        const joinable = playerCount < playerLimit && (state === 'l' || allowMidGameJoin);
        if (joinable) row.classList.add('game-table-row-joinable');
        const values = [
          { value: `#${game.gameId ?? game.gid}`, label: t('id'), isRowHeader: true },
          { value: game.host ?? game.H ?? '—', label: t('host') },
          { value: gameStateLabel(state), label: t('status') },
          { value: `${playerCount}/${playerLimit}`, label: t('players') },
          { value: `${game.spectatorCount ?? game.V?.length ?? 0}/${game.spectatorLimit ?? game.go?.vL ?? 0}`, label: t('spectators') },
          { value: game.hasPassword ?? game.hp ? t('yes') : t('no'), label: t('password') },
          { value: (game.cardSetNames ?? []).join(', ') || t('default'), label: t('cardSetsTable') }
        ];
        for (const { value, label, isRowHeader } of values) {
          const attributes = {
            'data-label': label,
            'aria-label': isRowHeader ? undefined : `${label}: ${value}`
          };
          if (isRowHeader) attributes.scope = 'row';
          row.append(element(isRowHeader ? 'th' : 'td', {
            className: isRowHeader ? 'game-table-id' : undefined,
            text: value,
            attributes
          }));
        }
        const actions = element('td', { className: 'text-nowrap game-table-actions', attributes: { 'data-label': t('actions') } });
        const actionButtons = element('div', { className: 'game-table-action-buttons' });
        const join = element('button', { className: 'btn btn-sm btn-primary', text: t('join'), attributes: { type: 'button', disabled: !joinable } });
        join.addEventListener('click', () => joinGame(Number(game.gameId ?? game.gid), '', false));
        const spectate = element('button', { className: 'btn btn-sm btn-outline-secondary', text: t('watch'), attributes: { type: 'button' } });
        spectate.addEventListener('click', () => joinGame(Number(game.gameId ?? game.gid), '', true));
        actionButtons.append(join, spectate);
        actions.append(actionButtons);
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
      if (!gameId) throw new Error('missing_game_id');
      await Promise.all(customDecks
        .filter((customDeck) => customDeck.selected)
        .map((customDeck) => socket.request('deck:add', { gameId, deckToken: customDeck.token })));
      location.assign(localizedUrl(`/game/${encodeURIComponent(gameId)}`));
    } catch (error) {
      showAlert(qs('#create-game-alert'), errorMessage(error));
    } finally {
      setBusy(createForm, false);
    }
  });

  qs('#custom-deck-form')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const payload = customDeckPayload(form);
    if (!payload) return showAlert(qs('#custom-deck-alert'), errorMessage({ error: 'missing_deck_source' }), 'warning');
    setBusy(form, true);
    try {
      const response = await fetch('/api/decks.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload)
      });
      const body = await response.json();
      if (!response.ok || body.ok === false) throw body;
      const existing = customDecks.find((deck) => deck.token === body.deckToken);
      if (existing) {
        existing.selected = true;
      } else {
        customDecks.push({ ...body.deckInfo, token: body.deckToken, selected: true });
      }
      if (deckSearch) deckSearch.value = '';
      renderDecks(deckSearch?.value ?? '');
      showAlert(qs('#custom-deck-alert'), t('customDeckValidated', { name: body.deckInfo?.name ?? t('customDeck') }), 'success');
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
  window.addEventListener('localechange', () => {
    refreshGames();
    refreshUsers();
    renderDecks(deckSearch?.value ?? '');
  });

  socket.on('registered', async () => {
    await Promise.all([refreshGames(), refreshUsers(), loadDecks()]);
  });
}

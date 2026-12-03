import {
  announce,
  bindPresetDeck,
  createChat,
  customDeckPayload,
  element,
  errorMessage,
  externalLinkIcon,
  getGameId,
  qs,
  renderCard,
  setBusy,
  showAlert,
  showToast,
  syncPresetDeckOptions,
} from "pyx/ui";
import { localizedUrl, t } from "pyx/i18n";
import { savedSession } from "pyx/session";

const STATUS_LABELS = {
  sh: "host",
  si: "waiting",
  sj: "judge",
  sjj: "judging",
  sp: "playing",
  sw: "winner",
  sv: "spectator",
};

export async function initGame({ socket, state: appState }) {
  const gameId = getGameId();
  if (!gameId) {
    showAlert(qs("#game-alert"), t("invalidGameUrl"));
    return;
  }

  let info = {};
  let cards = {};
  let scores = [];
  let selected = [];
  let submitting = false;
  let timerInterval = null;
  let timerEndsAt = 0;
  let blankQueue = [];
  let blankTexts = {};
  let coreDecks = [];
  let savedOptions = null;
  let optionSaves = Promise.resolve();
  let pendingOptionSaves = 0;
  let startingGame = false;
  const dirtyOptions = new Map();
  const deckList = qs("#game-decks");
  const gameShell = qs(".game-shell");
  const gameStage = qs("#game-stage");
  const sidePanel = qs("#game-side-panel");
  const sidePanelToggle = qs("#game-panel-toggle");
  const sidePanelClose = qs("#game-panel-close");
  const mobilePanel = window.matchMedia("(max-width: 767.98px)");
  const modalBackground = [qs(".skip-link"), qs("nav.navbar"), gameStage];

  createChat(socket, {
    formId: "#game-chat-form",
    logId: "#game-chat-log",
    event: "game:chat",
    payload: () => ({ gameId }),
  });

  function syncSidePanelMode() {
    const isModal = !sidePanel.hidden && mobilePanel.matches;
    modalBackground.forEach((node) => {
      node.inert = isModal;
    });
    document.body.classList.toggle("game-panel-modal-open", isModal);
    if (isModal) {
      sidePanel.setAttribute("role", "dialog");
      sidePanel.setAttribute("aria-modal", "true");
      if (!sidePanel.contains(document.activeElement))
        sidePanelClose.focus({ preventScroll: true });
    } else {
      sidePanel.removeAttribute("role");
      sidePanel.removeAttribute("aria-modal");
    }
  }

  function openSidePanel({ restoreFocus = true } = {}) {
    sidePanel.hidden = false;
    gameShell.classList.add("game-panel-open");
    sidePanelToggle.setAttribute("aria-expanded", "true");
    syncSidePanelMode();
    if (restoreFocus) sidePanelClose.focus({ preventScroll: true });
  }

  function closeSidePanel({ restoreFocus = true } = {}) {
    sidePanel.hidden = true;
    gameShell.classList.remove("game-panel-open");
    sidePanelToggle.setAttribute("aria-expanded", "false");
    syncSidePanelMode();
    if (restoreFocus) sidePanelToggle.focus({ preventScroll: true });
  }

  sidePanelToggle.addEventListener("click", () => {
    if (sidePanel.hidden) openSidePanel();
    else closeSidePanel();
  });
  if (window.matchMedia("(min-width: 1400px)").matches)
    openSidePanel({ restoreFocus: false });
  sidePanelClose.addEventListener("click", () => closeSidePanel());
  mobilePanel.addEventListener("change", syncSidePanelMode);
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && mobilePanel.matches && !sidePanel.hidden) {
      event.preventDefault();
      closeSidePanel();
      return;
    }
    if (event.key === "Tab" && mobilePanel.matches && !sidePanel.hidden) {
      const focusable = [
        ...sidePanel.querySelectorAll(
          'button, input, select, textarea, a[href], summary, [tabindex]:not([tabindex="-1"])',
        ),
      ].filter(
        (node) =>
          !node.disabled && !node.hidden && node.getClientRects().length,
      );
      const first = focusable[0];
      const last = focusable.at(-1);
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last?.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first?.focus();
      }
    }
  });

  function nickname() {
    return appState.registered?.nickname ?? savedSession()?.nickname ?? "";
  }

  function spectator() {
    return (
      info.V?.includes(nickname()) ||
      (info.spectators ?? []).some(
        (item) => item === nickname() || item?.N === nickname(),
      )
    );
  }

  function isHost() {
    return (info.H ?? info.host) === nickname();
  }

  function currentPlayer() {
    return scores.find((player) => player.N === nickname());
  }

  function winnerCrown() {
    const namespace = "http://www.w3.org/2000/svg";
    const crown = document.createElementNS(namespace, "svg");
    crown.classList.add("winner-crown");
    crown.setAttribute("viewBox", "0 0 24 24");
    crown.setAttribute("aria-hidden", "true");
    crown.setAttribute("focusable", "false");
    const path = document.createElementNS(namespace, "path");
    path.setAttribute("fill-rule", "evenodd");
    path.setAttribute("clip-rule", "evenodd");
    path.setAttribute(
      "d",
      "M2.5 6.09143L7.21997 10.8114L12.0005 6.03088L16.7811 10.8114L21.5 6.09245V14.9691C21.5 16.626 20.1569 17.9691 18.5 17.9691H5.5C3.84314 17.9691 2.5 16.626 2.5 14.9691V6.09143ZM19.5 10.9087V14.9691C19.5 15.5214 19.0523 15.9691 18.5 15.9691H5.5C4.94771 15.9691 4.5 15.5214 4.5 14.9691V10.9077L7.21997 13.6277L12.0005 8.84717L16.7811 13.6277L19.5 10.9087Z",
    );
    crown.append(path);
    return crown;
  }

  function isJudge() {
    const status = currentPlayer()?.st;
    return status === "sj" || status === "sjj";
  }

  function judgePlayer() {
    return scores.find((player) => player.st === "sj" || player.st === "sjj");
  }

  function waitingForRoundMessage(state) {
    return cards.waitingForNextRound && state !== "l"
      ? t("waitingForRoundToFinish")
      : null;
  }

  function renderActivity() {
    const state = info.S ?? info.state;
    const banner = qs("#game-activity-banner");
    const target = qs("#game-activity");
    const player = currentPlayer();
    const judge = judgePlayer();
    const winner = scores.find((item) => item.st === "sw");
    const options = info.go ?? info.options ?? {};
    const scoreGoal = Number(options.sl ?? options.scoreGoal);
    const gameWon =
      winner?.N && Number.isFinite(scoreGoal) && Number(winner.sc) >= scoreGoal;
    let tone = "waiting";
    let message = t("loadingGameStatus");

    if (state && state !== "l" && !scores.length) {
      message = t("loadingGameStatus");
    } else if (state === "l") {
      tone = isHost() ? "action" : "waiting";
      message = isHost()
        ? t("activityStartWhenReady")
        : t("activityWaitingForHost", {
            nickname: info.H ?? info.host ?? t("host"),
          });
    } else if (state === "p") {
      if (isJudge()) {
        message = t("activityJudgeWaitingForPlayers");
      } else if (spectator()) {
        message = t("activityPlayersChoosing");
      } else if (hasPlayed()) {
        message = t("activityWaitingForOtherPlayers");
      } else if (player?.st === "sp") {
        tone = "action";
        message = t("activityChooseCards");
      } else {
        message = t("activityWaitingForNextRound");
      }
    } else if (state === "j") {
      if (isJudge()) {
        tone = "action";
        message = t("activityYouJudging");
      } else if (judge?.N) {
        message = t("activityJudgeJudging", { nickname: judge.N });
      } else {
        message = t("activityWaitingForJudge");
      }
    } else if (state === "ro") {
      tone = "complete";
      if (gameWon) {
        message = t("activityPlayerWonGame", { nickname: winner.N });
      } else if (winner?.N === nickname()) {
        message = t("activityYouWonWaiting");
      } else if (winner?.N) {
        message = t("activityPlayerWonWaiting", { nickname: winner.N });
      } else {
        message = t("activityRoundOverWaiting");
      }
    }

    const displayedMessage = waitingForRoundMessage(state) ?? message;
    target.textContent = displayedMessage;
    banner.dataset.tone = tone;
    qs("#game-panel-activity").textContent = displayedMessage;
    qs("#game-panel-activity-banner").dataset.tone = tone;
  }

  function renderHeader() {
    qs("#game-id").textContent = String(gameId);
    qs("#game-host").textContent = info.H ?? info.host ?? "—";
    qs("#round-label").textContent = info.round
      ? t("round", { round: info.round })
      : "";
    const state = info.S ?? info.state;
    const lobby = state === "l";
    const stateKnown = ["l", "p", "j", "ro"].includes(state);
    qs("#prompt-section").hidden = lobby;
    qs("#played-section").hidden = lobby;
    qs("#host-controls").hidden = !(isHost() && !spectator() && stateKnown);
    qs("#start-game").hidden = !stateKnown || !lobby;
    qs("#stop-game").hidden = !stateKnown || lobby;
    qs("#game-options-section").hidden = !lobby;
    qs("#deck-management").hidden = !lobby;
    qs("#game-options-readonly-note").hidden = isHost();
    qs("#game-decks-readonly-note").hidden = isHost();
    qs("#deck-management-controls").hidden = !isHost();
    const optionsForm = qs("#game-options-form");
    if (isHost()) optionsForm.removeAttribute("aria-describedby");
    else
      optionsForm.setAttribute(
        "aria-describedby",
        "game-options-readonly-note",
      );
    renderActivity();
  }

  function renderScores() {
    const body = qs("#score-body");
    body.replaceChildren();
    const players = scores.length
      ? scores.filter((player) => player.st !== "sv")
      : (info.P ?? []).map((name) => ({ N: name, sc: 0, st: "si" }));
    const state = info.S ?? info.state;
    const options = info.go ?? info.options ?? {};
    const scoreGoal = Number(options.sl ?? options.scoreGoal);
    for (const player of players) {
      const row = element("tr");
      if (player.N === nickname()) row.classList.add("table-active");
      const name = element("th", {
        attributes: { scope: "row" },
        text: player.N,
      });
      const wonGame =
        player.st === "sw" &&
        (state === "l" || (state === "ro" && Number(player.sc) >= scoreGoal));
      if (wonGame) {
        name.append(winnerCrown());
      }
      row.append(name);
      row.append(
        element("td", { className: "text-center", text: player.sc ?? 0 }),
      );
      const status = element("td");
      status.append(
        element("span", {
          className: `badge text-bg-secondary status-badge-${player.st}`,
          text: t(STATUS_LABELS[player.st] ?? "waiting"),
        }),
      );
      row.append(status);
      body.append(row);
    }
    const spectatorNames = info.V ?? info.spectators ?? [];
    qs("#spectator-list").replaceChildren(
      ...spectatorNames.map((name) =>
        element("li", {
          className: "list-inline-item badge text-bg-light",
          text: typeof name === "string" ? name : name.N,
        }),
      ),
    );
    qs("#spectator-count").textContent = String(spectatorNames.length);
  }

  function renderBlackCard() {
    const target = qs("#black-card-area");
    target.replaceChildren();
    const black = cards.blackCard ?? cards.black;
    if (!black) {
      target.append(
        element("p", {
          className: "text-body-secondary",
          text: t("waitingForRound"),
        }),
      );
      return;
    }
    target.append(renderCard(black, { black: true }));
  }

  function playedSets() {
    const state = info.S ?? info.state;
    let raw =
      state === "j" || state === "ro"
        ? (cards.revealedCardSets ??
          cards.playedCards ??
          cards.whiteCards ??
          [])
        : (cards.playedCards ?? cards.whiteCards ?? []);
    if (raw && !Array.isArray(raw) && typeof raw === "object")
      raw = Object.values(raw);
    return (raw ?? []).map((item) =>
      Array.isArray(item) ? item : (item?.cards ?? [item]),
    );
  }

  function ownSubmissionIs(card) {
    const own = cards.myPlayedCards ?? cards.playedCards?.[nickname()] ?? [];
    return own.some(
      (item) => (item?.cid ?? item?.id) === (card?.cid ?? card?.id),
    );
  }

  function renderPlayed() {
    const target = qs("#played-area");
    target.replaceChildren();
    const state = info.S ?? info.state;
    const judging = isJudge() && state === "j";
    qs("#played-section").classList.toggle("judging-played-section", judging);
    qs("#judge-instruction").hidden = !judging;
    const sets = playedSets();
    if (!sets.length) {
      target.append(
        element("p", {
          className: "text-body-secondary",
          text: t("noAnswersSubmitted"),
        }),
      );
      return;
    }
    for (const cardSet of sets) {
      const wrapper = element("div", { className: "answer-set" });
      wrapper.classList.toggle("multiple-answer-set", cardSet.length > 1);
      wrapper.classList.toggle("judging-answer-set", judging);
      if (cardSet.length > 1)
        wrapper.style.setProperty("--answer-count", cardSet.length);
      const winningCardIds = new Set(
        (cards.winningCardIds ?? [cards.winningCardId])
          .filter((id) => id !== null && id !== undefined)
          .map(Number),
      );
      const isWinningSet =
        state === "ro" &&
        cardSet.some((card) =>
          winningCardIds.has(Number(card?.cid ?? card?.id)),
        );
      if (isWinningSet && cardSet.length > 1) {
        wrapper.append(
          element("span", {
            className: "winning-answer-label",
            text: t("winningAnswer"),
          }),
        );
      }
      const revealed =
        state === "j" || state === "ro" || ownSubmissionIs(cardSet[0]);
      for (const card of cardSet) {
        const interactive = isJudge() && state === "j" && revealed;
        const node = renderCard(card, {
          back: !revealed,
          interactive,
          backText: nickname() || undefined,
        });
        if (isWinningSet) {
          node.classList.add("winning-card");
          if (cardSet.length === 1) {
            node.prepend(
              element("span", {
                className: "winning-answer-label",
                text: t("winningAnswer"),
              }),
            );
          }
        }
        if (interactive) {
          node.setAttribute("aria-describedby", "judge-instruction");
          node.addEventListener("click", () => judge(card.cid ?? card.id));
        }
        wrapper.append(node);
      }
      target.append(wrapper);
    }
  }

  function requiredPick() {
    return Math.max(1, Number(cards.blackCard?.PK ?? cards.black?.PK ?? 1));
  }

  function hasPlayed() {
    const own = cards.myPlayedCards ?? cards.playedCards?.[nickname()] ?? [];
    return own.length >= requiredPick();
  }

  function renderHand() {
    const target = qs("#hand-area");
    const section = qs("#hand-section");
    section.hidden = spectator() || isJudge() || (info.S ?? info.state) !== "p";
    target.replaceChildren();
    const played = hasPlayed();
    if (played) selected = [];
    selected = selected.filter((card) =>
      (cards.hand ?? []).some(
        (item) => (item.cid ?? item.id) === (card.cid ?? card.id),
      ),
    );
    for (const card of cards.hand ?? []) {
      const button = renderCard(card, { interactive: !played });
      const id = card.cid ?? card.id;
      button.dataset.cardId = id;
      const selectionIndex = selected.findIndex(
        (item) => (item.cid ?? item.id) === id,
      );
      if (selectionIndex >= 0) {
        button.classList.add("selected");
        button.setAttribute("aria-pressed", "true");
        if (requiredPick() > 1) {
          button.append(
            element("span", {
              className: "selected-card-status",
              text: `#${selectionIndex + 1}`,
            }),
          );
        }
      } else if (!played) {
        button.setAttribute("aria-pressed", "false");
      }
      if (!played) button.addEventListener("click", () => toggleCard(card));
      target.append(button);
    }
    qs("#play-selected").disabled =
      submitting || played || selected.length !== requiredPick();
    let instruction = t("chooseCardsInOrder", { count: requiredPick() });
    if (requiredPick() === 1) instruction = t("chooseOneCard");
    if (played) instruction = t("playedWaiting");
    qs("#pick-instruction").textContent = instruction;
  }

  function toggleCard(card) {
    if (submitting || hasPlayed()) return;
    const id = card.cid ?? card.id;
    const index = selected.findIndex((item) => (item.cid ?? item.id) === id);
    if (index >= 0) selected.splice(index, 1);
    else if (requiredPick() === 1) selected = [card];
    else if (selected.length < requiredPick()) selected.push(card);
    else showToast(t("selectCardLimit", { count: requiredPick() }), "warning");
    renderHand();
  }

  function playSelected() {
    if (submitting || hasPlayed() || selected.length !== requiredPick()) return;
    blankQueue = selected.filter((card) => card.wi);
    blankTexts = {};
    askForNextBlank();
  }

  function askForNextBlank() {
    const card = blankQueue[0];
    if (!card) {
      submitCards(blankTexts);
      return;
    }
    qs("#blank-card-id").value = card.cid ?? card.id;
    qs("#blank-card-text").value = "";
    const modal = bootstrap.Modal.getOrCreateInstance(qs("#blank-card-modal"));
    modal.show();
    window.setTimeout(() => qs("#blank-card-text").focus(), 0);
  }

  async function submitCards(blankTexts) {
    if (submitting) return;
    submitting = true;
    const button = qs("#play-selected");
    button.disabled = true;
    try {
      for (const card of [...selected]) {
        await socket.request("game:play", {
          gameId,
          cardId: card.cid ?? card.id,
          ...(card.wi ? { cardText: blankTexts[card.cid ?? card.id] } : {}),
        });
        // Drop each accepted card so a mid-submit failure never resubmits it.
        selected = selected.filter(
          (item) => (item.cid ?? item.id) !== (card.cid ?? card.id),
        );
      }
      await refreshCards();
    } catch (error) {
      showToast(errorMessage(error), "danger");
      await refreshCards();
    } finally {
      submitting = false;
      renderHand();
    }
  }

  async function judge(cardId) {
    try {
      await socket.request("game:judge", { gameId, cardId });
      await refresh();
    } catch (error) {
      showToast(errorMessage(error), "danger");
    }
  }

  function renderOptions() {
    const form = qs("#game-options-form");
    if (!form) return;
    const options = info.go ?? info.options ?? {};
    const values = {
      playerLimit: options.pL ?? options.playerLimit ?? 10,
      spectatorLimit: options.vL ?? options.spectatorLimit ?? 10,
      scoreGoal: options.sl ?? options.scoreGoal ?? 8,
      blanksInDeck: options.bl ?? options.blanksInDeck ?? 0,
      timerMultiplier: options.tm ?? options.timerMultiplier ?? "1x",
      password: options.pw ?? options.password ?? "",
      allowMidGameJoin: options.aj ?? options.allowMidGameJoin ?? true,
    };
    if (!pendingOptionSaves && !dirtyOptions.size) savedOptions = values;
    for (const [name, value] of Object.entries(values)) {
      const control = form.elements[name];
      if (dirtyOptions.has(name) || control === document.activeElement)
        continue;
      if (control.type === "checkbox") control.checked = value;
      else control.value = value;
    }
    const readOnly = !isHost();
    // mark all elements as read-only and disabled
    for (const control of form.querySelectorAll("input")) {
      control.readOnly = readOnly;
      control.disabled = readOnly;
    }
    form.elements.timerMultiplier.disabled = readOnly;
  }

  function renderDecks() {
    deckList.replaceChildren();
    const names = info.cardSets ?? info.ccs ?? [];
    syncPresetDeckOptions(qs("#add-custom-deck-form"), names);
    renderCoreDeckOptions(names);
    if (!names.length) {
      deckList.append(
        element("li", {
          className: "list-group-item text-body-secondary",
          text: t("noCardSetsSelected"),
        }),
      );
      return;
    }
    for (const deck of names) {
      const item = element("li", {
        className:
          "list-group-item d-flex justify-content-between align-items-center gap-2",
      });
      const title = element("span", {
        className: "d-flex align-items-center gap-2",
      });
      title.append(element("span", { text: deck.name ?? String(deck) }));
      const token = typeof deck?.deckToken === "string" ? deck.deckToken : "";
      const id = deck.id ?? deck;
      const link = element("a", {
        className:
          "btn btn-sm border-0 p-1 d-inline-flex align-items-center justify-content-center",
        attributes: {
          href: token
            ? `/api/deck.php?deckToken=${encodeURIComponent(token)}`
            : localizedUrl(`/viewcards?cardSetId=${encodeURIComponent(id)}`),
          target: "_blank",
          rel: "noopener noreferrer",
          "aria-label": token ? t("openCustomDeckJson") : t("openCardSet"),
          title: token ? t("openCustomDeckJson") : t("openCardSet"),
        },
      });
      link.append(externalLinkIcon());
      title.append(link);
      item.append(title);
      if (
        isHost() &&
        (info.S ?? info.state) === "l" &&
        Number.isFinite(Number(id))
      ) {
        const remove = element("button", {
          className: "btn btn-sm btn-outline-danger",
          text: t("remove"),
          attributes: { type: "button" },
        });
        remove.addEventListener("click", async () => {
          try {
            await socket.request("deck:remove", { gameId, deckId: Number(id) });
            await refreshInfo();
          } catch (error) {
            showToast(errorMessage(error), "danger");
          }
        });
        item.append(remove);
      }
      deckList.append(item);
    }
  }

  function renderCoreDeckOptions(selectedDecks) {
    const select = qs("#add-core-deck");
    if (!select) return;
    const selectedIds = new Set(
      selectedDecks.map((deck) => Number(deck.id ?? deck)),
    );
    const previousValue = select.value;
    const availableDecks = coreDecks.filter(
      (deck) => !selectedIds.has(Number(deck.id)),
    );
    select.replaceChildren(
      element("option", {
        text: t(
          availableDecks.length
            ? "selectCoreCardSet"
            : "noCoreCardSetsAvailable",
        ),
        attributes: { value: "", disabled: "", selected: "" },
      }),
      ...availableDecks.map((deck) =>
        element("option", {
          text: deck.name,
          attributes: { value: deck.id },
        }),
      ),
    );
    if (availableDecks.some((deck) => String(deck.id) === previousValue))
      select.value = previousValue;
    select.disabled = !availableDecks.length || !isHost();
    const submit = select.form?.querySelector('button[type="submit"]');
    if (submit) submit.disabled = select.disabled;
  }

  function startTimer(milliseconds) {
    window.clearInterval(timerInterval);
    const display = qs("#round-timer");
    if (!milliseconds) {
      display.textContent = "";
      return;
    }
    timerEndsAt = Date.now() + Number(milliseconds);
    const update = () => {
      const remaining = Math.max(
        0,
        Math.ceil((timerEndsAt - Date.now()) / 1000),
      );
      display.textContent = remaining
        ? t("secondsShort", { count: remaining })
        : "";
      if (!remaining) window.clearInterval(timerInterval);
    };
    update();
    timerInterval = window.setInterval(update, 250);
  }

  async function refreshInfo() {
    const result = await socket.request("game:info", { gameId });
    info = result?.gameInfo ?? result?.game ?? result ?? {};
    renderHeader();
    renderOptions();
    renderDecks();
  }

  async function loadCoreDecks() {
    coreDecks = await socket.request("deck:list");
    renderDecks();
  }

  async function refreshCards() {
    cards = await socket.request("game:cards", { gameId });
    renderBlackCard();
    renderHand();
    renderPlayed();
    renderActivity();
  }

  async function refreshScores() {
    const result = await socket.request("game:scores", { gameId });
    scores = Array.isArray(result)
      ? result
      : (result?.scores ?? result?.players ?? []);
    renderScores();
    renderHeader();
    renderHand();
    renderPlayed();
  }

  async function refresh() {
    try {
      await Promise.all([
        refreshInfo(),
        refreshCards(),
        refreshScores(),
        loadCoreDecks(),
      ]);
      renderHeader();
      renderScores();
      renderBlackCard();
      renderHand();
      renderPlayed();
      renderActivity();
    } catch (error) {
      if (error?.error === "nitg" || error?.error === "ig")
        location.assign(localizedUrl("/"));
      else showAlert(qs("#game-alert"), errorMessage(error));
    }
  }

  qs("#play-selected")?.addEventListener("click", playSelected);
  qs("#leave-game")?.addEventListener("click", async () => {
    try {
      await socket.request("game:leave", { gameId });
    } finally {
      location.assign(localizedUrl("/"));
    }
  });
  qs("#start-game")?.addEventListener("click", async () => {
    if (startingGame) return;
    startingGame = true;
    try {
      while (pendingOptionSaves) await optionSaves;
      const form = qs("#game-options-form");
      if (!form.reportValidity() || dirtyOptions.size) return;
      await socket.request("game:start", { gameId });
      await refresh();
    } catch (error) {
      showToast(errorMessage(error), "danger");
    } finally {
      startingGame = false;
    }
  });
  qs("#stop-game")?.addEventListener("click", async () => {
    try {
      await socket.request("game:stop", { gameId });
      await refresh();
    } catch (error) {
      showToast(errorMessage(error), "danger");
    }
  });

  const optionsForm = qs("#game-options-form");
  function markOptionDirty(control) {
    dirtyOptions.set(control.name, (dirtyOptions.get(control.name) ?? 0) + 1);
  }

  function saveOption(control) {
    if (!isHost() || !savedOptions || !control.reportValidity()) return;
    const name = control.name;
    const revision = dirtyOptions.get(name);
    const value =
      control.type === "checkbox"
        ? control.checked
        : control.type === "number"
          ? Number(control.value)
          : control.value;
    pendingOptionSaves++;
    optionSaves = optionSaves.then(async () => {
      try {
        const options = { ...savedOptions, [name]: value };
        await socket.request("game:options", { gameId, options });
        savedOptions = options;
        if (dirtyOptions.get(name) === revision) dirtyOptions.delete(name);
        if (!dirtyOptions.size) {
          qs("#game-options-alert").replaceChildren();
          announce(t("gameOptionsUpdated"));
        }
      } catch (error) {
        showAlert(qs("#game-options-alert"), errorMessage(error));
      } finally {
        pendingOptionSaves--;
      }
    });
  }

  optionsForm?.addEventListener("submit", (event) => event.preventDefault());
  optionsForm?.addEventListener("input", (event) => {
    const control = event.target;
    if (control.matches('input:not([type="checkbox"])'))
      markOptionDirty(control);
  });
  optionsForm?.addEventListener("change", (event) => {
    const control = event.target;
    if (control.matches('select, input[type="checkbox"]')) {
      markOptionDirty(control);
      saveOption(control);
    } else if (control.matches("input") && !dirtyOptions.has(control.name)) {
      markOptionDirty(control);
    }
  });
  optionsForm?.addEventListener("focusout", (event) => {
    const control = event.target;
    const nextTarget = event.relatedTarget;
    if (
      nextTarget instanceof Element &&
      nextTarget.closest(".setting-hint, [data-password-toggle]")
    )
      return;
    if (
      control.matches('input:not([type="checkbox"])') &&
      dirtyOptions.has(control.name)
    )
      saveOption(control);
  });

  qs("#add-deck-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!isHost()) return;
    const form = event.currentTarget;
    setBusy(form, true);
    try {
      const deck = await socket.request("deck:add", {
        gameId,
        deckId: Number(form.elements.deckId.value),
      });
      await refreshInfo();
      showAlert(
        qs("#deck-alert"),
        t("deckAdded", { name: deck.name }),
        "success",
      );
    } catch (error) {
      showAlert(qs("#deck-alert"), errorMessage(error));
    } finally {
      setBusy(form, false);
      renderDecks();
    }
  });

  qs("#add-custom-deck-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!isHost()) return;
    const form = event.currentTarget;
    const payload = customDeckPayload(form);
    if (!payload) {
      showAlert(qs("#deck-alert"), t("enterDeckSource"), "warning");
      return;
    }
    setBusy(form, true);
    try {
      const response = await fetch("/api/decks.php", {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify(payload),
      });
      const body = await response.json();
      if (!response.ok || body.ok === false) throw body;
      await socket.request("deck:add", { gameId, deckToken: body.deckToken });
      await refreshInfo();
      form.reset();
      showAlert(
        qs("#deck-alert"),
        t("deckAdded", { name: body.deckInfo?.name ?? t("customDeck") }),
        "success",
      );
    } catch (error) {
      showAlert(qs("#deck-alert"), errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  });

  bindPresetDeck(qs("#add-custom-deck-form"), qs("#deck-alert"));
  qs("#blank-card-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const text = event.currentTarget.elements.cardText.value.trim();
    const id = event.currentTarget.elements.cardId.value;
    if (!text) return;
    blankTexts[id] = text;
    blankQueue.shift();
    bootstrap.Modal.getOrCreateInstance(qs("#blank-card-modal")).hide();
    window.setTimeout(askForNextBlank, 150);
  });

  socket.on("registered", refresh);
  socket.on("game:stateChange", (data) => {
    if (data?.gameId !== gameId) return;
    info.S = data.state;
    startTimer(data.playTimer);
    refresh();
  });
  for (const event of [
    "game:playerJoin",
    "game:playerLeave",
    "game:spectatorJoin",
    "game:spectatorLeave",
    "game:playerInfoChange",
  ]) {
    socket.on(event, (data) => {
      if (data?.gameId === gameId) refresh();
    });
  }
  socket.on("game:optionsChanged", (data) => {
    if (data?.gameId === gameId) {
      info = data.gameInfo ?? info;
      refreshInfo();
    }
  });
  socket.on("game:cardDealt", (data) => {
    if (data?.gameId !== gameId) return;
    if (Array.isArray(data.hand))
      cards.hand = [...(cards.hand ?? []), ...data.hand];
    else refreshCards();
    renderHand();
  });
  socket.on("game:playerPlayed", (data) => {
    if (data?.gameId === gameId) refresh();
  });
  socket.on("game:roundComplete", (data) => {
    if (data?.gameId !== gameId) return;
    refresh();
  });
  for (const event of ["deck:added", "deck:removed"])
    socket.on(event, (data) => {
      if (data?.gameId === gameId) refreshInfo();
    });
  socket.on("hurryUp", (data) => {
    if (data?.gameId === gameId) showToast(t("hurryUp"), "warning");
  });
  socket.on("kickedFromGame", (data) => {
    if (data?.gameId === gameId) {
      showToast(t("removedForInactivity"), "danger");
      window.setTimeout(() => location.assign(localizedUrl("/")), 1200);
    }
  });
  for (const event of [
    "game:judgeLeft",
    "game:judgeSkipped",
    "game:playerSkipped",
    "game:playerKickedIdle",
    "game:whiteReshuffle",
    "game:blackReshuffle",
  ]) {
    socket.on(event, (data) => {
      if (data?.gameId === gameId) {
        const messages = {
          "game:judgeLeft": t("judgeLeft"),
          "game:judgeSkipped": t("judgeSkipped"),
          "game:playerSkipped": t("playerSkipped", {
            nickname: data.nickname ?? t("aPlayer"),
          }),
          "game:playerKickedIdle": t("playerRemovedIdle", {
            nickname: data.nickname ?? t("aPlayer"),
          }),
          "game:whiteReshuffle": t("whiteDeckReshuffled"),
          "game:blackReshuffle": t("blackDeckReshuffled"),
        };
        showToast(messages[event], "info");
        refresh();
      }
    });
  }
  window.addEventListener("localechange", () => {
    renderHeader();
    renderScores();
    renderBlackCard();
    renderHand();
    renderPlayed();
    renderDecks();
    renderActivity();
  });
}

import {
  bindPresetDeck,
  createChat,
  customDeckPayload,
  element,
  errorMessage,
  externalLinkIcon,
  formatNumber,
  qs,
  setBusy,
  showAlert,
  showToast,
  syncPresetDeckOptions,
} from "pyx/ui";
import { localizedUrl, t } from "pyx/i18n";

function gameStateLabel(state) {
  return state === "l" ? t("notStarted") : t("inProgress");
}

function gameOptionsFromForm(form) {
  const selectedDecks = [
    ...form.querySelectorAll('[name="cardSetIds"]:checked'),
  ].map((input) => Number(input.value));
  return {
    playerLimit: Number(form.elements.playerLimit.value),
    spectatorLimit: Number(form.elements.spectatorLimit.value),
    scoreGoal: Number(form.elements.scoreGoal.value),
    blanksInDeck: Number(form.elements.blanksInDeck.value),
    timerMultiplier: form.elements.timerMultiplier.value,
    password: form.elements.password.value,
    allowMidGameJoin: form.elements.allowMidGameJoin.checked,
    cardSetIds: selectedDecks,
  };
}

function buttonIcon(viewBox, pathData, directional = false) {
  const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
  svg.setAttribute("viewBox", viewBox);
  svg.setAttribute("aria-hidden", "true");
  svg.setAttribute("focusable", "false");
  svg.setAttribute("height", "1em");
  svg.setAttribute("width", "1em");
  svg.setAttribute("fill", "currentColor");
  if (directional) svg.classList.add("icon-directional");
  const path = document.createElementNS("http://www.w3.org/2000/svg", "path");
  path.setAttribute("d", pathData);
  svg.append(path);
  return svg;
}

export async function initLobby({ socket }) {
  let decks = [];
  let users = [];
  const customDecks = [];
  const selectedBuiltInDecks = new Set();
  let pendingJoin = null;
  const gamesBody = qs("#games-body");
  const gameCount = qs("#game-count");
  const deckSearch = qs("#deck-search");
  const deckList = qs("#deck-selector");
  const createForm = qs("#create-game-form");
  const customDeckForm = qs("#custom-deck-form");

  createChat(socket, {
    formId: "#global-chat-form",
    logId: "#global-chat-log",
  });

  function selectedDecks() {
    return [
      ...decks.filter((deck) => selectedBuiltInDecks.has(deck.id)),
      ...customDecks.filter((deck) => deck.selected),
    ];
  }

  function renderDecks(filter = "") {
    if (!deckList) return;
    syncPresetDeckOptions(customDeckForm, selectedDecks());
    deckList.replaceChildren();
    const query = filter.trim().toLocaleLowerCase();
    const filtered = [
      ...decks.map((deck) => ({ ...deck, custom: false })),
      ...customDecks.map((deck) => ({ ...deck, custom: true })),
    ].filter((deck) =>
      String(deck.name ?? "")
        .toLocaleLowerCase()
        .includes(query),
    );
    if (!filtered.length) {
      deckList.append(
        element("p", {
          className: "text-body-secondary small mb-0",
          text: t("noCardSetsMatch"),
        }),
      );
      return;
    }
    for (const deck of filtered) {
      const label = element("label", {
        className: "list-group-item d-flex gap-2 align-items-start",
      });
      const input = element("input", {
        className: "form-check-input flex-shrink-0",
        attributes: {
          type: "checkbox",
          name: deck.custom ? "customDeckToken" : "cardSetIds",
          value: deck.custom ? deck.token : deck.id,
          checked: deck.custom
            ? deck.selected
            : selectedBuiltInDecks.has(deck.id),
        },
      });
      const content = element("span");
      const heading = element("span", {
        className: "d-flex align-items-center gap-2",
      });
      const title = element("strong", { text: deck.name });
      heading.append(title);
      if (deck.custom) {
        heading.append(
          element("span", {
            className: "badge text-bg-secondary custom-deck-badge",
            text: t("customDeck"),
          }),
        );
      }
      const link = element("a", {
        className:
          "btn btn-sm border-0 p-1 d-inline-flex align-items-center justify-content-center",
        attributes: {
          href: deck.custom
            ? `/api/deck.php?deckToken=${encodeURIComponent(deck.token)}`
            : localizedUrl(
                `/viewcards?cardSetId=${encodeURIComponent(deck.id)}`,
              ),
          target: "_blank",
          rel: "noopener noreferrer",
          "aria-label": deck.custom
            ? t("openCustomDeckJson")
            : t("openCardSet"),
          title: deck.custom ? t("openCustomDeckJson") : t("openCardSet"),
        },
      });
      link.append(externalLinkIcon());
      link.addEventListener("click", (event) => event.stopPropagation());
      heading.append(link);
      content.append(
        heading,
        element("small", {
          className: "text-body-secondary",
          text: `${formatNumber(deck.blackCardsInDeck)} ${t("blackCards")} · ${formatNumber(deck.whiteCardsInDeck)} ${t("whiteCards")}`,
        }),
      );
      input.addEventListener("change", () => {
        if (deck.custom) {
          const customDeck = customDecks.find(
            (item) => item.token === deck.token,
          );
          if (customDeck) customDeck.selected = input.checked;
        } else if (input.checked) {
          selectedBuiltInDecks.add(deck.id);
        } else {
          selectedBuiltInDecks.delete(deck.id);
        }
        syncPresetDeckOptions(customDeckForm, selectedDecks());
      });
      label.append(input, content);
      deckList.append(label);
    }
  }

  async function loadDecks() {
    try {
      decks = await socket.request("deck:list");
      if (!selectedBuiltInDecks.size) {
        for (const deck of decks)
          if (deck.isBaseDeck) selectedBuiltInDecks.add(deck.id);
      }
      renderDecks(deckSearch?.value ?? "");
    } catch (error) {
      showAlert(qs("#create-game-alert"), errorMessage(error), "warning");
    }
  }

  async function refreshUsers() {
    try {
      users = await socket.request("users:list");
      qs("[data-users-count-text]").textContent = t("online", {
        count: formatNumber(users.length),
      });
      const list = qs("#users-list");
      list.replaceChildren();
      for (const nickname of users)
        list.append(
          element("li", { className: "list-group-item", text: nickname }),
        );
    } catch (error) {
      showToast(errorMessage(error), "danger");
    }
  }

  async function joinGame(gameId, password = "", spectator = false) {
    try {
      await socket.request(spectator ? "game:spectate" : "game:join", {
        gameId,
        password,
      });
      location.assign(localizedUrl(`/game/${encodeURIComponent(gameId)}`));
    } catch (error) {
      if (error?.error === "wp") {
        pendingJoin = { gameId, spectator };
        qs("#join-password-game").value = String(gameId);
        bootstrap.Modal.getOrCreateInstance(qs("#join-password-modal")).show();
        return;
      }
      showToast(errorMessage(error), "danger");
    }
  }

  qs("#join-password-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!pendingJoin || !form.reportValidity()) return;
    setBusy(form, true);
    try {
      await socket.request(
        pendingJoin.spectator ? "game:spectate" : "game:join",
        {
          gameId: pendingJoin.gameId,
          password: form.elements.password.value,
        },
      );
      location.assign(
        localizedUrl(`/game/${encodeURIComponent(pendingJoin.gameId)}`),
      );
    } catch (error) {
      showAlert(qs("#join-password-alert"), errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  });

  async function refreshGames() {
    if (!gamesBody) return;
    try {
      const games = await socket.request("game:list");
      gamesBody.replaceChildren();
      gameCount.textContent = t("gamesAvailable", {
        count: formatNumber(games.length),
      });
      if (!games.length) {
        const row = element("tr");
        const cell = element("td", {
          className: "text-center text-body-secondary py-4 game-table-empty",
          text: t("noGamesYet"),
          attributes: { colspan: "8" },
        });
        row.append(cell);
        gamesBody.append(row);
        return;
      }
      for (const game of games) {
        const row = element("tr");
        const playerCount = game.playerCount ?? game.P?.length ?? 0;
        const playerLimit = game.playerLimit ?? game.go?.pL ?? 0;
        const state = game.state ?? game.S;
        const allowMidGameJoin =
          game.go?.aj ??
          game.go?.allowMidGameJoin ??
          game.options?.allowMidGameJoin ??
          true;
        const joinable =
          playerCount < playerLimit && (state === "l" || allowMidGameJoin);
        if (joinable) row.classList.add("game-table-row-joinable");
        const values = [
          {
            value: `#${game.gameId ?? game.gid}`,
            label: t("id"),
            isRowHeader: true,
          },
          { value: game.host ?? game.H ?? "—", label: t("host") },
          { value: gameStateLabel(state), label: t("status") },
          { value: `${playerCount}/${playerLimit}`, label: t("players") },
          {
            value: `${game.spectatorCount ?? game.V?.length ?? 0}/${game.spectatorLimit ?? game.go?.vL ?? 0}`,
            label: t("spectators"),
          },
          {
            value: (game.hasPassword ?? game.hp) ? t("yes") : t("no"),
            label: t("password"),
          },
          {
            value: (game.cardSetNames ?? []).join(", ") || t("default"),
            label: t("cardSetsTable"),
          },
        ];
        for (const { value, label, isRowHeader } of values) {
          const attributes = {
            "data-label": label,
            "aria-label": isRowHeader ? undefined : `${label}: ${value}`,
          };
          if (isRowHeader) attributes.scope = "row";
          row.append(
            element(isRowHeader ? "th" : "td", {
              className: isRowHeader ? "game-table-id" : undefined,
              text: value,
              attributes,
            }),
          );
        }
        const actions = element("td", {
          className: "text-nowrap game-table-actions",
          attributes: { "data-label": t("actions") },
        });
        const actionButtons = element("div", {
          className: "game-table-action-buttons",
        });
        const join = element("button", {
          className:
            "btn btn-sm btn-primary d-inline-flex align-items-center justify-content-center gap-2",
          attributes: { type: "button", disabled: !joinable },
        });
        join.append(
          buttonIcon(
            "0 0 512 512",
            "M217.9 105.9L340.7 228.7c7.2 7.2 11.3 17.1 11.3 27.3s-4.1 20.1-11.3 27.3L217.9 406.1c-6.4 6.4-15 9.9-24 9.9c-18.7 0-33.9-15.2-33.9-33.9l0-62.1L32 320c-17.7 0-32-14.3-32-32l0-64c0-17.7 14.3-32 32-32l128 0 0-62.1c0-18.7 15.2-33.9 33.9-33.9c9 0 17.6 3.6 24 9.9zM352 416l64 0c17.7 0 32-14.3 32-32l0-256c0-17.7-14.3-32-32-32l-64 0c-17.7 0-32-14.3-32-32s14.3-32 32-32l64 0c53 0 96 43 96 96l0 256c0 53-43 96-96 96l-64 0c-17.7 0-32-14.3-32-32s14.3-32 32-32z",
            true,
          ),
          element("span", { text: t("join") }),
        );
        join.addEventListener("click", () =>
          joinGame(Number(game.gameId ?? game.gid), "", false),
        );
        const spectate = element("button", {
          className:
            "btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center gap-2",
          attributes: { type: "button" },
        });
        spectate.append(
          buttonIcon(
            "0 0 576 512",
            "M288 32c-80.8 0-145.5 36.8-192.6 80.6C48.6 156 17.3 208 2.5 243.7c-3.3 7.9-3.3 16.7 0 24.6C17.3 304 48.6 356 95.4 399.4C142.5 443.2 207.2 480 288 480s145.5-36.8 192.6-80.6c46.8-43.5 78.1-95.4 93-131.1c3.3-7.9 3.3-16.7 0-24.6c-14.9-35.7-46.2-87.7-93-131.1C433.5 68.8 368.8 32 288 32zM144 256a144 144 0 1 1 288 0 144 144 0 1 1 -288 0zm144-64c0 35.3-28.7 64-64 64c-7.1 0-13.9-1.2-20.3-3.3c-5.5-1.8-11.9 1.6-11.7 7.4c.3 6.9 1.3 13.8 3.2 20.7c13.7 51.2 66.4 81.6 117.6 67.9s81.6-66.4 67.9-117.6c-11.1-41.5-47.8-69.4-88.6-71.1c-5.8-.2-9.2 6.1-7.4 11.7c2.1 6.4 3.3 13.2 3.3 20.3z",
          ),
          element("span", { text: t("watch") }),
        );
        spectate.addEventListener("click", () =>
          joinGame(Number(game.gameId ?? game.gid), "", true),
        );
        actionButtons.append(join, spectate);
        actions.append(actionButtons);
        row.append(actions);
        gamesBody.append(row);
      }
    } catch (error) {
      showAlert(qs("#lobby-alert"), errorMessage(error));
    }
  }

  createForm?.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!createForm.reportValidity()) return;
    setBusy(createForm, true);
    showAlert(qs("#create-game-alert"), "", "secondary");
    try {
      const result = await socket.request("game:create", {
        options: gameOptionsFromForm(createForm),
      });
      const gameId = result?.gameId ?? result?.gid;
      if (!gameId) throw new Error("missing_game_id");
      await Promise.all(
        customDecks
          .filter((customDeck) => customDeck.selected)
          .map((customDeck) =>
            socket.request("deck:add", { gameId, deckToken: customDeck.token }),
          ),
      );
      location.assign(localizedUrl(`/game/${encodeURIComponent(gameId)}`));
    } catch (error) {
      showAlert(qs("#create-game-alert"), errorMessage(error));
    } finally {
      setBusy(createForm, false);
    }
  });

  qs("#custom-deck-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const payload = customDeckPayload(form);
    if (!payload)
      return showAlert(
        qs("#custom-deck-alert"),
        errorMessage({ error: "missing_deck_source" }),
        "warning",
      );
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
      const existing = customDecks.find(
        (deck) => deck.token === body.deckToken,
      );
      if (existing) {
        existing.selected = true;
        if (payload.url) existing.sourceUrl = payload.url;
      } else {
        customDecks.push({
          ...body.deckInfo,
          token: body.deckToken,
          selected: true,
          sourceUrl: payload.url,
        });
      }
      if (deckSearch) deckSearch.value = "";
      renderDecks(deckSearch?.value ?? "");
      showAlert(
        qs("#custom-deck-alert"),
        t("customDeckValidated", {
          name: body.deckInfo?.name ?? t("customDeck"),
        }),
        "success",
      );
      form.reset();
    } catch (error) {
      showAlert(qs("#custom-deck-alert"), errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  });

  bindPresetDeck(qs("#custom-deck-form"), qs("#custom-deck-alert"));
  deckSearch?.addEventListener("input", () => renderDecks(deckSearch.value));
  qs("#refresh-games")?.addEventListener("click", refreshGames);
  qs("#refresh-users")?.addEventListener("click", refreshUsers);
  qs("#users-modal")?.addEventListener("show.bs.modal", refreshUsers);
  socket.on("gameListRefresh", refreshGames);
  socket.on("newPlayer", refreshUsers);
  socket.on("playerLeave", refreshUsers);
  window.addEventListener("localechange", () => {
    refreshGames();
    refreshUsers();
    renderDecks(deckSearch?.value ?? "");
  });

  socket.on("registered", async () => {
    await Promise.all([refreshGames(), refreshUsers(), loadDecks()]);
  });
}

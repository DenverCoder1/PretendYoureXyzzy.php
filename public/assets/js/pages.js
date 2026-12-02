import {
  element,
  errorMessage,
  formatNumber,
  qs,
  renderCard,
  setBusy,
  showAlert,
  showToast,
} from "pyx/ui";
import { localizedUrl, t } from "pyx/i18n";

async function loadCardSets() {
  const response = await fetch("/api/cardsets.php", {
    credentials: "same-origin",
    headers: { Accept: "application/json" },
  });
  const body = await response.json();
  if (!response.ok || body.ok === false) throw body;
  return Array.isArray(body) ? body : (body.cardSets ?? body.data ?? []);
}

function codeBadge(code) {
  const label = element("span", { className: "badge text-bg-secondary" });
  label.append(document.createTextNode(""), element("bdi", { text: code }));
  return label;
}

function initCardsets() {
  const host = qs("#cardset-list");
  const search = qs("#cardset-search");
  let sets = [];
  const render = () => {
    host.replaceChildren();
    const query = search.value.trim().toLocaleLowerCase();
    const matches = sets.filter((set) =>
      `${set.name} ${set.description}`.toLocaleLowerCase().includes(query),
    );
    if (!matches.length)
      return host.append(
        element("p", {
          className: "text-body-secondary",
          text: t("noCardSetsFound"),
        }),
      );
    for (const set of matches) {
      const card = element("article", { className: "col" });
      const body = element("div", { className: "card h-100" });
      const content = element("div", {
        className: "card-body d-flex flex-column",
      });
      const heading = element("div", { className: "cardset-heading" });
      heading.append(
        element("h2", {
          className: "h5 card-title text-break",
          text: set.name,
        }),
      );
      if (set.code) heading.append(codeBadge(set.code));
      content.append(
        heading,
        element("p", {
          className: "card-text text-body-secondary flex-grow-1",
          text: set.description || t("noDescription"),
        }),
        element("p", {
          className: "small mb-3",
          text: `${formatNumber(set.blackCardsInDeck)} ${t("blackCards")} · ${formatNumber(set.whiteCardsInDeck)} ${t("whiteCards")}`,
        }),
      );
      const link = element("a", {
        className: "btn btn-sm btn-outline-primary",
        text: t("browseCards"),
        attributes: {
          href: localizedUrl(
            `/viewcards?cardSetId=${encodeURIComponent(set.id)}`,
          ),
        },
      });
      content.append(link);
      body.append(content);
      card.append(body);
      host.append(card);
    }
  };
  loadCardSets()
    .then((data) => {
      sets = data;
      render();
    })
    .catch((error) => showAlert(qs("#page-alert"), errorMessage(error)));
  search?.addEventListener("input", render);
  window.addEventListener("localechange", render);
}

function initViewCards() {
  const host = qs("#cards-list");
  const params = new URLSearchParams(location.search);
  const cardSetId = Number(params.get("cardSetId") || 0);
  const title = qs("#cards-title");
  const code = qs("#cards-code");
  const kind = qs("#cards-kind");
  const previous = qs("#cards-previous");
  const next = qs("#cards-next");
  const pageLabel = qs("#cards-page");
  let page = Math.max(1, Number(params.get("page")) || 1);
  if (!cardSetId) {
    showAlert(
      qs("#page-alert"),
      errorMessage({ error: "choose_card_set" }),
      "warning",
    );
    return;
  }

  async function load() {
    host.setAttribute("aria-busy", "true");
    try {
      const response = await fetch(
        `/api/cards.php?cardSetId=${encodeURIComponent(cardSetId)}&page=${page}&kind=${encodeURIComponent(kind.value)}`,
        { credentials: "same-origin", headers: { Accept: "application/json" } },
      );
      const body = await response.json();
      if (!response.ok || body.ok === false) throw body;
      const cards = body.cards ?? body.data ?? [];
      title.textContent =
        body.cardSet?.name ?? t("cardSetNumber", { id: cardSetId });
      code.replaceChildren(
        ...(body.cardSet?.code ? [codeBadge(body.cardSet.code)] : []),
      );
      host.replaceChildren();
      for (const card of cards)
        host.append(
          renderCard(card, {
            black:
              kind.value === "black" ||
              card.type === "black" ||
              card.PK != null ||
              card.pick != null,
          }),
        );
      pageLabel.textContent = t("pageNumber", { page });
      previous.disabled = page <= 1;
      next.disabled =
        body.hasMore === false ||
        (body.hasMore === undefined && cards.length < 100);
      const url = new URL(location);
      url.searchParams.set("cardSetId", cardSetId);
      url.searchParams.set("page", page);
      history.replaceState(null, "", url);
    } catch (error) {
      showAlert(qs("#page-alert"), errorMessage(error));
    } finally {
      host.removeAttribute("aria-busy");
    }
  }
  previous?.addEventListener("click", () => {
    page -= 1;
    load();
  });
  next?.addEventListener("click", () => {
    page += 1;
    load();
  });
  kind?.addEventListener("change", () => {
    page = 1;
    load();
  });
  window.addEventListener("localechange", load);
  load();
}

function initStats(socket, alertHost) {
  const form = qs("#stats-refresh");
  async function refresh() {
    if (!form || form.closest("[hidden]")) return;
    setBusy(form, true);
    try {
      const stats = await socket.request("server:stats");
      const values = {
        users: stats.users ?? stats.userCount,
        games: stats.games ?? stats.gameCount,
        uptime: stats.uptime
          ? `${t("hourShort", { count: Math.floor(stats.uptime / 3600) })} ${t("minuteShort", { count: Math.floor((stats.uptime % 3600) / 60) })}`
          : "—",
        memory: stats.memory ?? stats.memoryUse,
      };
      for (const [name, value] of Object.entries(values)) {
        const node = qs(`[data-stat="${name}"]`);
        if (node) node.textContent = formatNumber(value);
      }
      if (values.uptime) qs('[data-stat="uptime"]').textContent = values.uptime;
      if (values.memory)
        qs('[data-stat="memory"]').textContent = String(values.memory);
    } catch (error) {
      showAlert(alertHost, errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  }
  form?.addEventListener("submit", (event) => {
    event.preventDefault();
    void refresh();
  });
  window.addEventListener("localechange", refresh);
  return refresh;
}

function initAdmin(socket, state) {
  const login = qs("#admin-login");
  const content = qs("#admin-content");
  const output = qs("#admin-output");
  const refreshStats = initStats(socket, qs("#admin-alert"));
  const showAdmin = (result) => {
    const isAdmin = result?.isAdmin === true;
    login.hidden = isAdmin;
    content.hidden = !isAdmin;
    if (isAdmin) void refreshStats();
  };
  socket.on("registered", showAdmin);
  qs("#admin-login-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    setBusy(form, true);
    try {
      const result = await socket.request("admin:login", {
        password: form.elements.password.value,
      });
      form.reset();
      socket.registerResult = result;
      state.registered = result;
      socket.emit("registered", result);
    } catch (error) {
      showAlert(qs("#admin-alert"), errorMessage(error));
      form.elements.password.select();
    } finally {
      setBusy(form, false);
    }
  });
  qs("#admin-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    setBusy(form, true);
    const action = form.elements.action.value;
    const nickname = form.elements.nickname.value.trim();
    try {
      const data = {};
      if (nickname) data.nickname = nickname;
      if (action === "admin:verboseLog")
        data.enabled = form.elements.enabled.checked;
      const result = await socket.request(action, data);
      output.replaceChildren(
        element("pre", {
          className: "mb-0 text-wrap",
          text: JSON.stringify(result ?? { ok: true }, null, 2),
        }),
      );
      showToast(t("adminActionCompleted"), "success");
    } catch (error) {
      showAlert(qs("#admin-alert"), errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  });
  qs("#wall-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    setBusy(form, true);
    try {
      await socket.request("chat", {
        message: form.elements.message.value.trim(),
        wall: true,
      });
      form.reset();
      showToast(t("announcementSent"), "success");
    } catch (error) {
      showAlert(qs("#admin-alert"), errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  });
}

export async function initPages({ socket, state, page }) {
  if (page === "cardsets") initCardsets();
  if (page === "viewcards") initViewCards();
  if (page === "admin") initAdmin(socket, state);
}

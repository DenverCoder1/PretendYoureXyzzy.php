import { SocketClient } from "pyx/socket";
import {
  errorMessage,
  presetDeckCode,
  qs,
  setBusy,
  showAlert,
  showToast,
} from "pyx/ui";
import { initLobby } from "pyx/lobby";
import { initGame } from "pyx/game";
import { initPages } from "pyx/pages";
import { initI18n, locale, localizedUrl, t } from "pyx/i18n";
import { clearSession, savedSession, saveSession } from "pyx/session";

const state = {
  config: {},
  registered: null,
  socket: null,
};

async function jsonRequest(url, options = {}) {
  const response = await fetch(url, {
    credentials: "same-origin",
    ...options,
    headers: {
      Accept: "application/json",
      ...(options.body ? { "Content-Type": "application/json" } : {}),
      ...options.headers,
    },
  });
  let body;
  try {
    body = await response.json();
  } catch {
    throw new Error("invalid_response");
  }
  if (!response.ok || body.ok === false) {
    throw Object.assign(new Error(body.error ?? "serr"), {
      ...body,
      status: response.status,
    });
  }
  return body;
}

async function initialiseSession() {
  const configResponse = await jsonRequest("/api/config.php").catch(() => ({}));
  state.config = configResponse.config ?? configResponse;
  await jsonRequest("/api/session.php", { method: "POST" });
}

function configuredBrandText(config) {
  const configuredBrand = config.brandText;
  if (typeof configuredBrand === "string") {
    return configuredBrand.trim();
  }
  if (configuredBrand && typeof configuredBrand === "object") {
    return configuredBrand[locale()] ?? configuredBrand.en ?? "";
  }
  return "";
}

function applyTitleBrand(brandText) {
  const pageTitle = document.querySelector("title[data-i18n]");
  if (pageTitle && brandText) {
    const localizedTitle = t(pageTitle.dataset.i18n);
    const fallbackBrand = t("brand");
    pageTitle.textContent = localizedTitle.endsWith(fallbackBrand)
      ? `${localizedTitle.slice(0, -fallbackBrand.length)}${brandText}`
      : `${localizedTitle} · ${brandText}`;
  }
}

function navbarBrandChildren(logoPath, displayText, mode) {
  const children = [];
  const showLogo = logoPath !== "" && mode !== "text";
  const showText = mode !== "logo" || !showLogo;
  if (showLogo) {
    const image = document.createElement("img");
    image.className = "navbar-brand-logo";
    image.src = logoPath;
    image.alt = showText ? "" : displayText;
    children.push(image);
  }
  if (showText) {
    const text = document.createElement("span");
    text.className = "navbar-brand-text";
    text.textContent = displayText;
    children.push(text);
  }
  return children;
}

function applyBrand(config) {
  const logoPath =
    typeof config.logoPath === "string" ? config.logoPath.trim() : "";
  const brandText = configuredBrandText(config);
  const displayText = brandText || t("brand");
  let mode = config.navBrandMode;
  if (!["text", "logo", "both"].includes(mode))
    mode = logoPath ? "logo" : "text";
  applyTitleBrand(brandText);
  for (const brand of document.querySelectorAll('[data-i18n="brand"]')) {
    brand.replaceChildren(...navbarBrandChildren(logoPath, displayText, mode));
  }
}

function applyCallToAction(config) {
  const ctaText =
    typeof config.ctaText === "string" ? config.ctaText.trim() : "";
  const ctaUrl = typeof config.ctaUrl === "string" ? config.ctaUrl.trim() : "";
  for (const container of document.querySelectorAll("[data-cta-container]")) {
    const link = container.querySelector("[data-cta]");
    const text = container.querySelector("[data-cta-text]");
    const visible = ctaText !== "" && ctaUrl !== "";
    container.hidden = !visible;
    if (!link || !text) continue;
    if (visible) {
      link.href = ctaUrl;
      text.textContent = ctaText;
    } else {
      link.removeAttribute("href");
      text.textContent = "";
    }
  }
}

function applyConfig() {
  applyBrand(state.config);
  applyCallToAction(state.config);
  const customEnabled =
    state.config.customDecksEnabled ?? state.config.customDecks ?? true;
  for (const node of document.querySelectorAll('[data-feature="custom-decks"]'))
    node.hidden = !customEnabled;
  for (const node of document.querySelectorAll(
    '[data-feature="custom-deck-url"]',
  ))
    node.hidden = state.config.customDecksShowUrl === false;
  for (const node of document.querySelectorAll(
    '[data-feature="custom-deck-json"]',
  ))
    node.hidden = state.config.customDecksShowJson === false;
  for (const container of document.querySelectorAll(
    "[data-deck-source-tabs]",
  )) {
    const selected = container.querySelector(
      '[role="tab"][aria-selected="true"]',
    );
    if (!selected?.hidden) continue;
    const firstAvailable = [...container.querySelectorAll('[role="tab"]')].find(
      (tab) => !tab.hidden,
    );
    if (firstAvailable)
      bootstrap.Tab.getOrCreateInstance(firstAvailable).show();
  }
  for (const node of document.querySelectorAll('[data-feature="global-chat"]'))
    node.hidden = state.config.globalChatEnabled === false;
  for (const node of document.querySelectorAll('[data-feature="game-chat"]'))
    node.hidden = state.config.gameChatEnabled === false;
  for (const node of document.querySelectorAll('[data-feature="blank-cards"]'))
    node.hidden = state.config.allowBlankCards === false;
  for (const node of document.querySelectorAll('[data-feature="id-code"]')) {
    const hidden = state.config.idCodeEnabled === false;
    node.hidden = hidden;
    for (const control of node.querySelectorAll(
      "input, select, textarea, button",
    ))
      control.disabled = hidden;
  }
  const presetDecks = Array.isArray(state.config.presetDecks)
    ? state.config.presetDecks
        .filter(
          (preset) =>
            typeof preset?.name === "string" &&
            (typeof preset?.url === "string" ||
              typeof preset?.file === "string"),
        )
        .slice()
        .sort((left, right) =>
          left.name.localeCompare(right.name, undefined, {
            numeric: true,
            sensitivity: "base",
          }),
        )
    : [];
  for (const container of document.querySelectorAll(
    '[data-feature="preset-decks"]',
  )) {
    const select = container.querySelector("[data-preset-deck-select]");
    if (!select) continue;
    const unavailableUrls = new Set(
      [...select.options]
        .filter((option) => option.value && option.hidden)
        .map((option) => option.value),
    );
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = t("selectPresetCardSet");
    select.replaceChildren(placeholder);
    for (const preset of presetDecks) {
      const identifier = preset.url ?? preset.file;
      const option = document.createElement("option");
      option.value = identifier;
      option.textContent = preset.name;
      option.dataset.presetCode =
        preset.code ?? (preset.url ? presetDeckCode(preset.url) : "");
      if (preset.file) option.dataset.presetFile = preset.file;
      option.hidden = unavailableUrls.has(identifier);
      option.disabled = option.hidden;
      select.append(option);
    }
    container.hidden = presetDecks.every((preset) =>
      unavailableUrls.has(preset.url ?? preset.file),
    );
  }
  const limits = state.config.limits ?? {};
  for (const [field, values] of Object.entries(limits)) {
    const name = {
      players: "playerLimit",
      spectators: "spectatorLimit",
      score: "scoreGoal",
      blanks: "blanksInDeck",
    }[field];
    if (!name || !values) continue;
    document.querySelectorAll(`[name="${name}"]`).forEach((input) => {
      if ("min" in values) input.min = values.min;
      if ("max" in values) input.max = values.max;
      if ("default" in values && !input.value) input.value = values.default;
    });
  }
  if (Array.isArray(state.config.timerMultipliers)) {
    document.querySelectorAll('[name="timerMultiplier"]').forEach((select) => {
      const current = select.value;
      select.replaceChildren(
        ...state.config.timerMultipliers.map((value) => {
          const option = document.createElement("option");
          option.value = String(value);
          option.textContent =
            String(value) === "Unlimited" ? t("unlimited") : String(value);
          return option;
        }),
      );
      select.value = state.config.timerMultipliers.includes(current)
        ? current
        : "1x";
    });
  }
}

function registrationForm(socket) {
  const forms = document.querySelectorAll("[data-register-form]");
  for (const form of forms) {
    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      const nickname = form.elements.nickname.value.trim();
      const idCode = form.elements.idCode?.value.trim() || undefined;
      const saved = savedSession();
      const persistentId =
        saved?.nickname === nickname ? saved.persistentId : undefined;
      const payload = { nickname, idCode, persistentId };
      const alert = form.querySelector("[data-register-alert]");
      setBusy(form, true);
      try {
        if (!persistentId && saved) clearSession();
        let result;
        if (socket.connected) {
          socket.updateRegistration(payload);
          result = await socket.request("register", payload);
        } else {
          result = await socket.start(payload, {
            propagateRegistrationError: true,
          });
        }
        if (!result) throw new Error("registration_failed");
        saveSession(result);
        state.registered = result;
        socket.emit("registered", result);
        const modalElement = form.closest(".modal");
        if (modalElement && window.bootstrap)
          bootstrap.Modal.getOrCreateInstance(modalElement).hide();
      } catch (error) {
        showAlert(alert, errorMessage(error));
      } finally {
        setBusy(form, false);
      }
    });
  }
}

function showRegistration(socket) {
  state.registered = null;
  document.querySelectorAll("[data-requires-registration]").forEach((node) => {
    node.hidden = true;
  });
  document.querySelectorAll("[data-nickname]").forEach((node) => {
    node.textContent = "";
  });
  document.querySelectorAll("[data-nickname-badge]").forEach((node) => {
    node.hidden = true;
    node.setAttribute("aria-hidden", "true");
  });
  qs("#registered-nav")?.setAttribute("hidden", "");
  const inline = qs("#registration-panel");
  const modal = qs("#registration-modal");
  if (inline) inline.hidden = false;
  else if (modal && window.bootstrap)
    bootstrap.Modal.getOrCreateInstance(modal, {
      backdrop: "static",
      keyboard: true,
    }).show();
}

function bindRegisteredView(socket) {
  socket.on("registered", (result) => {
    const nickname = String(result?.nickname ?? "").trim();
    if (!nickname) {
      showRegistration(socket);
      return;
    }
    state.registered = result;
    saveSession(result);
    document.querySelectorAll("[data-nickname]").forEach((node) => {
      node.textContent = `${result?.sigil ?? ""}${nickname}`;
    });
    document.querySelectorAll("[data-nickname-badge]").forEach((node) => {
      node.hidden = false;
      node.removeAttribute("aria-hidden");
    });
    document
      .querySelectorAll("[data-requires-registration]")
      .forEach((node) => {
        node.hidden = false;
      });
    qs("#registration-panel")?.setAttribute("hidden", "");
    qs("#registered-nav")?.removeAttribute("hidden");
    const next = result?.next;
    if (next === "game" && result?.gameId && location.pathname === "/") {
      location.assign(
        localizedUrl(`/game/${encodeURIComponent(result.gameId)}`),
      );
    }
  });
  socket.on("registrationError", (error) => {
    if (error?.error === "niu") clearSession();
    showRegistration(socket);
  });
  socket.on("kicked", (data) => {
    socket.suspend();
    if (data?.reason === "SESSION_REPLACED") {
      const dialog = qs("#session-replaced-dialog");
      if (dialog && !dialog.open) dialog.showModal();
      return;
    }
    clearSession();
    const reasonKey =
      {
        PING_TIMEOUT: "disconnectPingTimeout",
        IDLE_TIMEOUT: "disconnectIdleTimeout",
      }[data?.reason] ?? "disconnectUnknown";
    showToast(t("gameDisconnected", { reason: t(reasonKey) }), "danger");
    showRegistration(socket);
  });
  socket.on("banned", (data) => {
    showToast(
      t("banned", {
        reason: data?.reason ? t("banReason") : t("disconnectUnknown"),
      }),
      "danger",
    );
    socket.close();
  });
  socket.on("protocolError", (error) =>
    showToast(errorMessage(error), "danger"),
  );
}

function bindLogout(socket) {
  for (const button of document.querySelectorAll("[data-logout]")) {
    button.addEventListener("click", async () => {
      try {
        await socket.request("logout");
      } catch {
        // A session may already be gone; local cleanup must still happen.
      } finally {
        clearSession();
        socket.close();
        location.assign(localizedUrl("/"));
      }
    });
  }
}

function bindSessionRecovery() {
  qs("#session-replaced-reload")?.addEventListener("click", () =>
    location.reload(),
  );
  qs("#session-replaced-dialog")?.addEventListener("cancel", (event) =>
    event.preventDefault(),
  );
}

function initPasswordToggles() {
  document.querySelectorAll("[data-password-toggle]").forEach((button) => {
    const input = document.getElementById(button.getAttribute("aria-controls"));
    button.addEventListener("click", () => {
      const visible = input.type === "password";
      input.type = visible ? "text" : "password";
      button.setAttribute("aria-pressed", String(visible));
      button.querySelector("[data-password-show]").hidden = visible;
      button.querySelector("[data-password-hide]").hidden = !visible;
    });
  });
}

function initSettingHints() {
  if (!window.bootstrap?.Tooltip) return;
  const initialise = () => {
    document
      .querySelectorAll("[data-bs-toggle='tooltip']")
      .forEach((trigger) => {
        window.bootstrap.Tooltip.getOrCreateInstance(trigger, {
          trigger: "hover focus",
          placement: "top",
          container: "body",
          customClass: "setting-tooltip",
        });
      });
  };
  initialise();
  window.addEventListener("localechange", () => {
    const translatedTitles = new Map();
    document
      .querySelectorAll("[data-bs-toggle='tooltip']")
      .forEach((trigger) => {
        translatedTitles.set(trigger, trigger.getAttribute("title"));
        window.bootstrap.Tooltip.getInstance(trigger)?.dispose();
      });
    for (const [trigger, title] of translatedTitles) {
      if (title !== null) trigger.setAttribute("title", title);
    }
    initialise();
  });
}

async function boot() {
  initPasswordToggles();
  initSettingHints();
  const rootError = qs("#app-error");
  try {
    await initialiseSession();
    applyConfig();
    window.addEventListener("localechange", applyConfig);
    const wsUrl = state.config.wsUrl || undefined;
    const socket = new SocketClient({ url: wsUrl });
    state.socket = socket;
    bindRegisteredView(socket);
    registrationForm(socket);
    bindLogout(socket);
    bindSessionRecovery();
    socket.on("status", (status) => {
      document.querySelectorAll("[data-realtime-control]").forEach((node) => {
        node.disabled =
          status !== "connected" &&
          !(status === "disconnected" && node.closest("[data-register-form]"));
      });
    });

    const saved = savedSession();
    if (saved) {
      await socket.start(saved);
    } else {
      await socket.connect();
      showRegistration(socket);
    }

    const route = document.body.dataset.page;
    if (route === "lobby")
      await initLobby({ socket, config: state.config, state });
    else if (route === "game")
      await initGame({ socket, config: state.config, state });
    else await initPages({ socket, config: state.config, state, page: route });
    if (socket.registerResult) socket.emit("registered", socket.registerResult);
  } catch (error) {
    showAlert(rootError, errorMessage(error));
  }
}

initI18n();
document.addEventListener("DOMContentLoaded", boot);

export { jsonRequest, state };

import { locale, t, translationKey } from "pyx/i18n";

const ERROR_MESSAGES = {
  ad: "errorAccessDenied",
  as: "errorAlreadyStarted",
  aS: "errorAlreadyStopped",
  bo: "errorBadOp",
  br: "errorBadRequest",
  "B&": "errorBanned",
  cjag: "errorCannotJoinAnotherGame",
  CL: "errorCapslock",
  cscf: "errorCustomSetCannotFind",
  dnhc: "errorDoNotHaveCard",
  gf: "errorGameFull",
  ic: "errorInvalidCard",
  ig: "errorInvalidGame",
  iid: "errorInvalidIdCode",
  in: "errorInvalidNick",
  mtl: "errorMessageTooLong",
  niu: "errorNickInUse",
  ncs: "errorNoCardSpecified",
  nec: "errorNotEnoughCards",
  nep: "errorNotEnoughPlayers",
  ngh: "errorNotGameHost",
  nitg: "errorNotInThatGame",
  nj: "errorNotJudge",
  nr: "errorNotRegistered",
  nyt: "errorNotYourTurn",
  pac: "errorPlayedAllCards",
  rm: "errorRepeatMessage",
  serr: "errorServer",
  se: "errorSessionExpired",
  tf: "errorTooFast",
  tmg: "errorTooManyGames",
  tmu: "errorTooManyUsers",
  wp: "errorWrongPassword",
  invalid_response: "errorInvalidResponse",
  malformed_json: "errorMalformedJson",
  socket_reconnecting: "errorSocketReconnecting",
  request_timeout: "errorRequestTimeout",
  missing_game_id: "errorMissingGameId",
  missing_deck_source: "errorMissingDeckSource",
  choose_card_set: "errorChooseCardSet",
};

const graphemeSegmenter = new Intl.Segmenter(undefined, {
  granularity: "grapheme",
});
const emojiPattern =
  /(?:\p{Extended_Pictographic}|\p{Regional_Indicator}{2}|[0-9#*]\uFE0F?\u20E3)/u;
const letterPattern = /\p{Letter}/u;
const rtlLetterPattern =
  /[\p{Script=Adlam}\p{Script=Arabic}\p{Script=Avestan}\p{Script=Hanifi_Rohingya}\p{Script=Hebrew}\p{Script=Imperial_Aramaic}\p{Script=Inscriptional_Pahlavi}\p{Script=Inscriptional_Parthian}\p{Script=Kharoshthi}\p{Script=Manichaean}\p{Script=Mandaic}\p{Script=Mende_Kikakui}\p{Script=Nabataean}\p{Script=Nko}\p{Script=Old_North_Arabian}\p{Script=Old_South_Arabian}\p{Script=Palmyrene}\p{Script=Phoenician}\p{Script=Psalter_Pahlavi}\p{Script=Samaritan}\p{Script=Syriac}\p{Script=Thaana}\p{Script=Yezidi}]/u;
let automaticDirectionSupported;

function isSingleEmoji(value) {
  const segments = graphemeSegmenter.segment(value);
  return [...segments].length === 1 && emojiPattern.test(value);
}

function inferTextDirection(value) {
  for (const character of String(value)) {
    if (letterPattern.test(character))
      return rtlLetterPattern.test(character) ? "rtl" : "ltr";
  }
  return "auto";
}

function supportsAutomaticDirection() {
  if (!document.body || typeof getComputedStyle !== "function") return false;
  const documentIsRtl = document.documentElement.dir === "rtl";
  const probe = element("span", {
    text: documentIsRtl ? "A" : "א",
    attributes: { dir: "auto" },
  });
  probe.style.position = "absolute";
  probe.style.visibility = "hidden";
  document.body.append(probe);
  const direction = getComputedStyle(probe).direction;
  probe.remove();
  return direction === (documentIsRtl ? "ltr" : "rtl");
}

function textDirection(value) {
  automaticDirectionSupported ??= supportsAutomaticDirection();
  return automaticDirectionSupported ? "auto" : inferTextDirection(value);
}

export function errorMessage(error) {
  if (error && typeof error === "object") {
    error = error.error ?? error.message ?? error.code;
  }
  return t(ERROR_MESSAGES[error] ?? "errorServer");
}

export function qs(selector, root = document) {
  return root.querySelector(selector);
}

export function externalLinkIcon() {
  const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
  svg.setAttribute("viewBox", "0 0 512 512");
  svg.setAttribute("aria-hidden", "true");
  svg.setAttribute("focusable", "false");
  svg.setAttribute("height", "1em");
  svg.setAttribute("width", "1em");
  svg.setAttribute("fill", "currentColor");
  svg.classList.add("icon-directional");
  const path = document.createElementNS("http://www.w3.org/2000/svg", "path");
  path.setAttribute(
    "d",
    "M320 0c-17.7 0-32 14.3-32 32s14.3 32 32 32h82.7L201.4 265.4c-12.5 12.5-12.5 32.8 0 45.3s32.8 12.5 45.3 0L448 109.3V192c0 17.7 14.3 32 32 32s32-14.3 32-32V32c0-17.7-14.3-32-32-32H320zM80 32C35.8 32 0 67.8 0 112V432c0 44.2 35.8 80 80 80H400c44.2 0 80-35.8 80-80V320c0-17.7-14.3-32-32-32s-32 14.3-32 32V432c0 8.8-7.2 16-16 16H80c-8.8 0-16-7.2-16-16V112c0-8.8 7.2-16 16-16H192c17.7 0 32-14.3 32-32s-14.3-32-32-32H80z",
  );
  svg.append(path);
  return svg;
}

export function element(tag, options = {}) {
  const node = document.createElement(tag);
  if (options.className) node.className = options.className;
  if (options.text !== undefined) node.textContent = String(options.text);
  if (options.id) node.id = options.id;
  if (options.attributes) {
    for (const [name, value] of Object.entries(options.attributes)) {
      if (value === false || value === null || value === undefined) continue;
      node.setAttribute(name, value === true ? "" : String(value));
    }
  }
  return node;
}

export function setBusy(form, busy) {
  if (!form) return;
  form.setAttribute("aria-busy", String(busy));
  const controls = form.querySelectorAll("button, input, select, textarea");
  for (const control of controls) control.disabled = busy;
}

export function announce(message, type = "info") {
  const region = qs("#live-region");
  if (!region) return;
  const key = translationKey(message);
  if (key) region.dataset.i18nDynamic = key;
  else delete region.dataset.i18nDynamic;
  region.textContent = "";
  window.setTimeout(() => {
    region.className = `visually-hidden text-${type === "danger" ? "danger" : "body"}`;
    region.textContent = message;
  }, 10);
}

export function showAlert(container, message, type = "danger") {
  if (!container) {
    announce(message, type);
    return;
  }
  container.replaceChildren();
  const alert = element("div", {
    className: `alert alert-${type} py-2 mb-2`,
    attributes: { role: type === "danger" ? "alert" : "status" },
  });
  const content = element("span", { text: message });
  const key = translationKey(message);
  if (key) content.dataset.i18nDynamic = key;
  alert.append(content);
  if (type === "success") {
    alert.classList.add("d-flex", "align-items-center", "gap-2");
    const close = element("button", {
      className: "btn-close ms-auto flex-shrink-0",
      attributes: {
        type: "button",
        "aria-label": t("close"),
        "data-i18n-aria": "close",
      },
    });
    close.addEventListener("click", () => alert.remove());
    alert.append(close);
  }
  container.append(alert);
}

export function presetDeckCode(url) {
  let parsed;
  try {
    parsed = new URL(url);
  } catch {
    return "";
  }
  if (parsed.protocol !== "https:" || parsed.search || parsed.hash) return "";
  const path =
    parsed.hostname === "api.crcast.cc"
      ? parsed.pathname.match(
          /^\/v1\/cc\/decks\/([A-Za-z0-9]{1,20})(?:\/cards)?\/?$/,
        )
      : parsed.hostname === "decks.rereadgames.com"
        ? parsed.pathname.match(/^\/api\/decks\/([A-Za-z0-9]{1,20})\/?$/)
        : null;
  return path?.[1].toLocaleUpperCase() ?? "";
}

export function syncPresetDeckOptions(root, selectedDecks) {
  const codes = new Set();
  const urls = new Set();
  for (const deck of selectedDecks ?? []) {
    if (deck?.code != null)
      codes.add(String(deck.code).trim().toLocaleUpperCase());
    if (typeof deck?.sourceUrl === "string") urls.add(deck.sourceUrl);
  }
  const containers = root?.matches?.('[data-feature="preset-decks"]')
    ? [root]
    : [...(root?.querySelectorAll?.('[data-feature="preset-decks"]') ?? [])];
  for (const container of containers) {
    const select = container.querySelector("[data-preset-deck-select]");
    if (!select) continue;
    let available = 0;
    for (const option of select.options) {
      if (!option.value) continue;
      const code = option.dataset.presetCode ?? "";
      const selected =
        urls.has(option.value) || (code !== "" && codes.has(code));
      option.hidden = selected;
      option.disabled = selected;
      if (!selected) available++;
    }
    if (select.selectedOptions[0]?.hidden) select.value = "";
    container.hidden = available === 0;
  }
}

export function bindPresetDeck(form, alert) {
  const button = form?.querySelector("[data-preset-deck-load]");
  const select = form?.querySelector("[data-preset-deck-select]");
  if (!form || !button || !select) return;

  button.addEventListener("click", () => {
    if (!select.value) {
      showAlert(alert, t("selectPresetRequired"), "warning");
      return;
    }
    const file = select.selectedOptions[0]?.dataset.presetFile;
    if (file) {
      form.dataset.pendingPreset = file;
      form.requestSubmit();
      delete form.dataset.pendingPreset;
      return;
    }
    form.querySelector('[data-deck-source-tab="url"]')?.click();
    form.elements.url.value = select.value;
    if (form.elements.json) form.elements.json.value = "";
    form.requestSubmit();
  });
}

export function customDeckPayload(form) {
  if (form?.dataset.pendingPreset)
    return { preset: form.dataset.pendingPreset };
  const activePanel = form?.querySelector(".tab-pane.active[data-deck-source]");
  if (!activePanel) return null;
  const source = activePanel.dataset.deckSource;
  const field =
    source === "json"
      ? form.elements.json
      : source === "crcast" || source === "manydecks"
        ? activePanel.querySelector('[name="code"]')
        : form.elements.url;
  const value = field?.value.trim() ?? "";
  if (!value) return null;
  return source === "crcast" || source === "manydecks"
    ? { code: value, source }
    : { [source]: value };
}

export function showToast(message, type = "primary") {
  const host = qs("#toast-host");
  if (!host) return announce(message, type);
  const toast = element("div", {
    className: `toast align-items-center text-bg-${type} border-0`,
    attributes: {
      role: "status",
      "aria-live": "polite",
      "aria-atomic": "true",
    },
  });
  const wrapper = element("div", { className: "d-flex" });
  const body = element("div", { className: "toast-body", text: message });
  const key = translationKey(message);
  if (key) body.dataset.i18nDynamic = key;
  wrapper.append(body);
  const close = element("button", {
    className: "btn-close btn-close-white me-2 m-auto",
    attributes: {
      type: "button",
      "data-bs-dismiss": "toast",
      "aria-label": t("close"),
    },
  });
  wrapper.append(close);
  toast.append(wrapper);
  host.append(toast);
  const instance = bootstrap.Toast.getOrCreateInstance(toast, { delay: 4000 });
  toast.addEventListener("hidden.bs.toast", () => toast.remove(), {
    once: true,
  });
  instance.show();
}

export function formatNumber(value) {
  return new Intl.NumberFormat(locale()).format(Number(value) || 0);
}

function decodeHtmlEntities(value) {
  const text = String(value ?? "")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;");
  return (
    new DOMParser().parseFromString(text, "text/html").body.textContent ?? ""
  );
}

export function getGameId(path = location.pathname) {
  const match = path.match(/\/game\/(\d+)\/?$/);
  return match ? Number(match[1]) : null;
}

export function createChat(
  socket,
  { formId, logId, event = "chat", payload = () => ({}) },
) {
  const form = qs(formId);
  const log = qs(logId);
  if (!form || !log) return { append() {}, clear() {} };

  const append = (data) => {
    const line = element("div", { className: "chat-line px-2 py-2 small" });
    if (data.wall) line.dataset.wall = "true";
    const who = element("strong", {
      text: `${data.sigil ?? ""}${data.from ?? t("server")}`,
    });
    const message = String(data.message ?? "");
    const body = element("span", {
      className: isSingleEmoji(message)
        ? "chat-message chat-message-emoji-only"
        : "chat-message",
      text: message,
    });
    line.append(who, document.createTextNode(": "), body);
    log.append(line);
    while (log.children.length > 150) log.firstElementChild.remove();
    log.scrollTop = log.scrollHeight;
  };

  const send = async (message, { clear = false } = {}) => {
    setBusy(form, true);
    try {
      await socket.request(event, {
        ...payload(),
        message,
        wall: Boolean(form.elements.wall?.checked),
      });
      if (clear) form.reset();
    } catch (error) {
      showToast(errorMessage(error), "danger");
    } finally {
      setBusy(form, false);
    }
  };

  socket.on(event, append);
  form.addEventListener("submit", async (submitEvent) => {
    submitEvent.preventDefault();
    if (!form.reportValidity()) return;
    const message = form.elements.message.value.trim();
    if (!message) return;
    await send(message, { clear: true });
    form.elements.message.focus();
  });
  form.querySelectorAll("[data-chat-reaction]").forEach((button) => {
    button.addEventListener("click", () => send(button.dataset.chatReaction));
  });
  return { append, clear: () => log.replaceChildren() };
}

export function renderCard(
  card,
  {
    black = false,
    back = false,
    interactive = false,
    backText = t("brand"),
  } = {},
) {
  const node = element(interactive ? "button" : "div", {
    className: `playing-card${black ? " black" : ""}${back ? " back" : ""}`,
    attributes: interactive ? { type: "button" } : {},
  });
  let text = decodeHtmlEntities(back ? backText : (card?.T ?? card?.text));
  if (black && !back) text = text.replace(/_+/g, "________");
  node.append(
    element("span", { text, attributes: { dir: textDirection(text) } }),
  );
  if (!back) {
    const meta = [];
    if (black) {
      const pick = card?.PK ?? card?.pick;
      const draw = card?.D ?? card?.draw;
      if (pick) meta.push(t("pick", { count: pick }));
      if (draw) meta.push(t("draw", { count: draw }));
    }
    if (meta.length)
      node.append(
        element("span", { className: "small mt-3", text: meta.join(" · ") }),
      );
    node.append(
      element("span", {
        className: "card-code mt-3",
        text: decodeHtmlEntities(card?.C ?? card?.code),
      }),
    );
  }
  return node;
}

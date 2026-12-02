import { t } from "pyx/i18n";
import { saveSession } from "pyx/session";

const DEFAULT_TIMEOUT = 15_000;

export class SocketClient extends EventTarget {
  constructor({ url, requestTimeout = DEFAULT_TIMEOUT } = {}) {
    super();
    this.url = url ? this.absoluteUrl(url) : this.defaultUrl();
    this.clientId = crypto.randomUUID();
    this.requestTimeout = requestTimeout;
    this.socket = null;
    this.nextId = 1;
    this.pending = new Map();
    this.listeners = new Map();
    this.registerPayload = null;
    this.registerResult = null;
    this.retry = 0;
    this.retryTimer = null;
    this.manualClose = false;
    this.connected = false;
    this.status = "connecting";
    window.addEventListener("localechange", () => this.setStatus(this.status));
  }

  defaultUrl() {
    const protocol = location.protocol === "https:" ? "wss:" : "ws:";
    return `${protocol}//${location.host}/ws`;
  }

  absoluteUrl(url) {
    if (/^wss?:\/\//i.test(url)) return url;
    if (url.startsWith("/")) {
      const protocol = location.protocol === "https:" ? "wss:" : "ws:";
      return `${protocol}//${location.host}${url}`;
    }
    return new URL(url, location.href).href.replace(/^http/, "ws");
  }

  on(event, handler) {
    const handlers = this.listeners.get(event) ?? new Set();
    handlers.add(handler);
    this.listeners.set(event, handlers);
    return () => handlers.delete(handler);
  }

  emit(event, data) {
    const handlers = this.listeners.get(event);
    if (handlers) for (const handler of [...handlers]) handler(data);
    this.dispatchEvent(new CustomEvent(event, { detail: data }));
  }

  async start(registerPayload, { propagateRegistrationError = false } = {}) {
    this.manualClose = false;
    this.registerPayload = { ...registerPayload };
    await this.connect({ propagateRegistrationError });
    return this.registerResult;
  }

  async connect({ propagateRegistrationError = false } = {}) {
    window.clearTimeout(this.retryTimer);
    this.retryTimer = null;
    if (this.manualClose) return;
    this.setStatus("connecting");
    return new Promise((resolve, reject) => {
      let settled = false;
      const socket = new WebSocket(this.url);
      this.socket = socket;
      socket.addEventListener("open", async () => {
        if (this.socket !== socket) return;
        if (settled) return;
        this.retry = 0;
        this.connected = true;
        this.setStatus("connected");
        try {
          if (this.registerPayload) {
            this.registerResult = await this.request("register", {
              ...this.registerPayload,
              clientId: this.clientId,
            });
            if (this.registerResult?.persistentId) {
              saveSession(this.registerResult);
            }
            this.emit("registered", this.registerResult);
          }
        } catch (error) {
          this.emit("registrationError", error);
          if (propagateRegistrationError) {
            settled = true;
            reject(error);
            return;
          }
        } finally {
          if (!settled) {
            settled = true;
            resolve(this.registerResult);
          }
        }
      });
      socket.addEventListener("message", (event) => {
        if (this.socket === socket) this.handleMessage(event.data);
      });
      socket.addEventListener("close", (event) => {
        if (this.socket !== socket) return;
        this.connected = false;
        this.rejectPending("serr");
        this.setStatus(this.manualClose ? "disconnected" : "reconnecting");
        this.emit("disconnect", { code: event.code, reason: event.reason });
        if (!settled) {
          settled = true;
          resolve();
        }
        this.scheduleReconnect();
      });
      socket.addEventListener("error", () => {
        if (this.socket !== socket) return;
        this.emit("socketError");
      });
    });
  }

  scheduleReconnect() {
    if (this.manualClose || this.retryTimer) return;
    const exponent = Math.min(this.retry++, 6);
    const base = Math.min(30_000, 500 * 2 ** exponent);
    const delay = Math.round(base * (0.65 + Math.random() * 0.7));
    this.retryTimer = window.setTimeout(
      () => this.connect().catch(() => this.scheduleReconnect()),
      delay,
    );
  }

  handleMessage(raw) {
    let message;
    try {
      message = JSON.parse(raw);
    } catch {
      this.emit("protocolError", { error: "malformed_json" });
      return;
    }
    if (!message || typeof message !== "object") return;
    if (Number.isInteger(message.id) && this.pending.has(message.id)) {
      const pending = this.pending.get(message.id);
      this.pending.delete(message.id);
      window.clearTimeout(pending.timer);
      if (message.ok) pending.resolve(message.data);
      else pending.reject({ error: message.error ?? "serr" });
      return;
    }
    if (typeof message.event === "string") {
      if (message.event === "ping") {
        this.send("pong", {});
        return;
      }
      this.emit(message.event, message.data ?? {});
    }
  }

  request(event, data = {}) {
    if (!this.connected || this.socket?.readyState !== WebSocket.OPEN) {
      return Promise.reject(new Error("socket_reconnecting"));
    }
    const id = this.nextId++;
    return new Promise((resolve, reject) => {
      const timer = window.setTimeout(() => {
        this.pending.delete(id);
        reject(new Error("request_timeout"));
      }, this.requestTimeout);
      this.pending.set(id, { resolve, reject, timer });
      try {
        this.socket.send(JSON.stringify({ id, event, data }));
      } catch (error) {
        window.clearTimeout(timer);
        this.pending.delete(id);
        reject(error);
      }
    });
  }

  send(event, data = {}) {
    if (!this.connected || this.socket?.readyState !== WebSocket.OPEN)
      return false;
    try {
      this.socket.send(JSON.stringify({ event, data }));
      return true;
    } catch {
      return false;
    }
  }

  rejectPending(error) {
    for (const pending of this.pending.values()) {
      window.clearTimeout(pending.timer);
      pending.reject({ error });
    }
    this.pending.clear();
  }

  setStatus(status) {
    this.status = status;
    this.emit("status", status);
    for (const indicator of document.querySelectorAll(
      "[data-connection-indicator]",
    )) {
      indicator.dataset.status =
        status === "connected" ? "connected" : "reconnecting";
    }
    for (const label of document.querySelectorAll("[data-connection-label]")) {
      let key = "reconnecting";
      if (status === "connected") key = "connected";
      else if (status === "connecting") key = "connecting";
      label.textContent = t(key);
    }
  }

  updateRegistration(payload) {
    this.registerPayload = { ...this.registerPayload, ...payload };
  }

  suspend() {
    this.manualClose = true;
    this.connected = false;
    this.registerPayload = null;
    this.registerResult = null;
    window.clearTimeout(this.retryTimer);
    this.retryTimer = null;
    this.rejectPending("serr");
    this.socket?.close(1000, "Session replaced");
    this.setStatus("disconnected");
  }

  close() {
    this.manualClose = true;
    window.clearTimeout(this.retryTimer);
    this.retryTimer = null;
    this.rejectPending("serr");
    this.socket?.close(1000, "Leaving page");
  }
}

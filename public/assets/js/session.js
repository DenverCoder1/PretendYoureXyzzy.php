const SESSION_KEY = "pyxSession";

function validString(value) {
  return typeof value === "string" && value !== "" ? value : undefined;
}

export function savedSession() {
  const raw = localStorage.getItem(SESSION_KEY);
  if (raw) {
    try {
      const session = JSON.parse(raw);
      if (session && typeof session === "object") {
        const nickname = validString(session.nickname);
        const persistentId = validString(session.persistentId);
        if (nickname) return { nickname, persistentId };
      }
    } catch {
      localStorage.removeItem(SESSION_KEY);
    }
  }

  const nickname = validString(localStorage.getItem("pyxNickname"));
  const persistentId = validString(localStorage.getItem("pyxPersistentId"));
  if (!nickname) return null;
  const session = { nickname, persistentId };
  saveSession(session);
  return session;
}

export function saveSession({ nickname, persistentId }) {
  const savedNickname = validString(nickname);
  if (!savedNickname) return;
  const session = {
    nickname: savedNickname,
    ...(validString(persistentId) ? { persistentId } : {}),
  };
  localStorage.setItem(SESSION_KEY, JSON.stringify(session));
  localStorage.removeItem("pyxNickname");
  localStorage.removeItem("pyxPersistentId");
}

export function clearSession() {
  localStorage.removeItem(SESSION_KEY);
  localStorage.removeItem("pyxNickname");
  localStorage.removeItem("pyxPersistentId");
}

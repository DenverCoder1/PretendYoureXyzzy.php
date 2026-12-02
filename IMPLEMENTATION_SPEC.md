# Technical Specification: Cards Against Humanity Online Multiplayer (PHP Edition)

## Purpose

This document describes every feature and system required to recreate the PretendYoureXyzzy (PYX) Cards Against Humanity online multiplayer web application from scratch, in PHP, deployed on a single **DigitalOcean Droplet running Apache**:

- **Frontend:** HTML, CSS, vanilla JavaScript (ES modules), Bootstrap 5.3 with a custom flat modern look. No Node.js and no build step.
- **Web server:** Apache 2.4 with PHP-FPM
- **Real-time transport:** Native browser WebSocket, served by a PHP daemon built on **Workerman 5**
- **Backend:** PHP 8.4 (minimum 8.4), Composer, no full-stack framework
- **Database:** MySQL 8.4 via PDO. DigitalOcean Managed MySQL is recommended; MySQL installed on the Droplet is a supported alternative.
- **Documentation:** A deployment guide, including database setup on DigitalOcean, is a required deliverable (see [Section 23](#23-documentation-deliverables--deployment-guide))

---

## Table of Contents

1. [High-Level Architecture](#1-high-level-architecture)
2. [User Registration & Sessions](#2-user-registration--sessions)
3. [Lobby & Game Discovery](#3-lobby--game-discovery)
4. [Game Creation & Options](#4-game-creation--options)
5. [Card Decks & Custom Decks](#5-card-decks--custom-decks)
6. [Game State Machine](#6-game-state-machine)
7. [Player Hand & Card Display](#7-player-hand--card-display)
8. [Card Czar (Judge) Rotation](#8-card-czar-judge-rotation)
9. [Playing Cards](#9-playing-cards)
10. [Judging & Round Resolution](#10-judging--round-resolution)
11. [Scoring & Win Condition](#11-scoring--win-condition)
12. [Idle Detection & Skip/Kick](#12-idle-detection--skipkick)
13. [Spectators](#13-spectators)
14. [Chat System](#14-chat-system)
15. [Admin Controls](#15-admin-controls)
16. [Real-time Event System (WebSocket Protocol)](#16-real-time-event-system-websocket-protocol)
17. [HTTP / WebSocket API Reference](#17-http--websocket-api-reference)
18. [Database Schema](#18-database-schema)
19. [Custom Deck JSON Format](#19-custom-deck-json-format)
20. [Server Configuration](#20-server-configuration)
21. [Frontend Pages & Components](#21-frontend-pages--components)
22. [Error Codes Reference](#22-error-codes-reference)
23. [Documentation Deliverables & Deployment Guide](#23-documentation-deliverables--deployment-guide)

Appendices: [A. Timers](#appendix-a-timer-reference) · [B. Tech Stack](#appendix-b-tech-stack) · [C. Server Reference Files](#appendix-c-server-reference-files)

---

## 1. High-Level Architecture

```
Browser (HTML / CSS / JS)
    |
    |  HTTPS + WSS (port 443)
    v
Apache 2.4 (TLS termination, single public entry point)
    |
    |-- static files ------------------> public/
    |-- /api/*.php --(FastCGI)---------> PHP-FPM   (session cookie, card browsing, custom deck fetch)
    |-- /ws ---------(reverse proxy)---> Workerman daemon on 127.0.0.1:8080  (ALL game logic)
                                              |
                                              |-- game & session state: in memory
                                              |-- built-in cards: loaded from MySQL at startup
MySQL 8.4 <-----------------------------------+---- PHP-FPM (card browsing)
```

### Responsibilities

| Component | Lifetime | Does | Does not |
|---|---|---|---|
| Apache | Long-running | TLS, static files, FastCGI, WebSocket reverse proxy | Hold application state |
| PHP-FPM | Per request | Issue session cookies, serve card data, fetch and validate custom decks | Read or change game state |
| Workerman daemon | Long-running CLI process managed by systemd | Sessions, lobby, games, timers, chat, admin | Make blocking network or database calls during play |

### Key Principles

- All game state lives server-side. Clients only hold display state.
- Real-time events are pushed over WebSocket to the relevant players only. Private data (hands) is never broadcast.
- A player can be in at most **one game** at a time.
- All operations that mutate game state must be atomic. The daemon runs as **exactly one process** (`$worker->count = 1`) using the default event loop without coroutines. Each message handler and timer callback runs to completion before the next, so no locks are needed.
- Handlers must never block: no `sleep()`, no HTTP requests, and no database queries during gameplay (the admin-triggered card reload is the one exception). Built-in cards are read from memory; remote deck fetching happens in PHP-FPM.
- Every message handler and timer callback is wrapped in `try`/`catch (\Throwable)`. Errors are logged and returned as `SERVER_ERROR`. An uncaught error must never restart the process, because that ends every game.
- Games can only operate with 3 or more players. If player count drops below 3, the game resets to lobby.
- Each card can only be played once per game until the deck is reshuffled. Multiple players cannot have the same card in their hand at the same time.
- Shuffles, tokens, and IDs use cryptographically secure randomness (`Random\Randomizer` with its default engine, and `random_bytes()`). Tests may inject a seeded engine.
- Restarting the daemon ends all sessions and games. This is expected.

### Project Structure

```
pyx/
  public/                 # Apache DocumentRoot (the ONLY web-accessible folder)
    index.php   game.php   cardsets.php  admin.php  viewcards.php
    ../views/components/
    api/                  # session.php, config.php, cardsets.php, cards.php, decks.php
    assets/               # css/, js/, vendor/bootstrap/
  src/                    # PSR-4 namespace Pyx\
    Server/  Game/  Chat/  Deck/  Db/  Support/
  bin/                    # server.php, migrate.php, import-deck.php
  database/schema.sql
  deploy/                 # apache-pyx.conf, mpm-pyx.conf, pyx.service
  docs/DEPLOYMENT.md
  storage/                # decks/, logs/, run/  (writable by www-data)
  tests/
  .env.example  .env.admin.example  composer.json  composer.lock  README.md
```

The game engine in `src/Game/` must not depend on Workerman, PDO, or sockets. Timers, randomness, and event sending are passed in through interfaces so the rules can be unit tested.

---

## 2. User Registration & Sessions

### Registration Flow

1. User visits the site and is presented with a nickname entry field.
2. The page calls `POST /api/session.php`. PHP-FPM sets a signed session cookie if a valid one is not already present.
3. The page opens the WebSocket at `/ws`. The daemon validates the `Origin` header and the cookie signature during the handshake and rejects the connection if either fails.
4. User submits a nickname with the `register` event; the daemon validates it and creates a session.
5. The server returns a `persistentId`, which the browser stores in `localStorage` for reconnecting.

### Session Cookie

- Name `pyx_sid`; value is `token.signature`, where `token` is 32 random bytes (hex or base64url) and `signature = HMAC-SHA256(token, APP_SECRET)`.
- Flags: `HttpOnly`, `Secure` (production), `SameSite=Strict`, `Path=/`.
- PHP-FPM creates it; the daemon verifies it with the same `APP_SECRET`. No shared PHP session storage is needed.

### Nickname Validation Rules

- Must be **3–30 characters** long.
- May only contain **letters (A-Z, a-z), digits (0-9), and underscores**.
- Must **not start with a digit**.
- Must be **unique** among current sessions, including sessions waiting to reconnect (case-sensitive).
- Must not appear in `BANNED_NICKS`.
- Nicknames containing only uppercase letters longer than a configurable threshold are rejected ("caps lock" check).

### Session Data

| Field | Description |
|---|---|
| `nickname` | Chosen display name |
| `sessionId` | Public, non-secret session identifier (never the cookie token) |
| `cookieHash` | SHA-256 of the cookie token, used to match connections to sessions |
| `persistentId` | Server-generated UUID stored client-side for reconnect. Secret: never sent to other users. |
| `idCode` | Optional identification code (8–100 chars), when `ID_CODE_ENABLED` is true; hashed with HMAC-SHA256 and `ID_CODE_SALT`; results in a `+` sigil prefix |
| `isAdmin` | Boolean, set after the allow-listed client enters the configured admin password |
| `ip` | Real client IP (see [Section 15](#15-admin-controls)) |
| `connectedAt` | Unix timestamp of connection |
| `lastSeen` | Unix timestamp of last message received (ping timeout) |
| `lastAction` | Unix timestamp of last user-initiated action (idle timeout) |
| `currentGameId` | ID of game the user is currently in, or null |

### Sigils

Displayed as a prefix before the username in chat and player lists:

| Sigil | Meaning |
|---|---|
| `@` | Server administrator |
| `+` | User with a verified ID code |
| _(empty)_ | Normal user |

### Reconnect Logic

When a user reconnects (page refresh, brief disconnect):
1. Client sends their `persistentId` with the `register` request.
2. Server looks up any existing session with that `persistentId`.
3. If found and still in a game, server returns `next: "game"` and the `gameId`, and the client re-joins that game's view.
4. If no session is found, treat as a new registration.

- A closed socket does **not** immediately destroy the session. The session and its game seat are held until `PING_TIMEOUT_SECONDS` passes with no reconnect.
- Connections include a per-tab client ID. Multiple tabs may share a remembered session and all receive its events. A replacement socket for the same tab replaces only that tab's previous connection.
- After reconnecting, the client re-requests `game:info`, `game:cards`, and `game:scores`.

### Ping / Idle Timeout

- The server sends a `ping` event every **25 seconds**; the client replies with `pong` from its message handler. The server starts the ping so that browser timer throttling in background tabs cannot cause false timeouts.
- If nothing is received within `PING_TIMEOUT_SECONDS` (default **60**), the user is disconnected with reason `PING_TIMEOUT`.
- If a user makes no **user-initiated** action within `IDLE_TIMEOUT_SECONDS` (default **3600**), they are disconnected with reason `IDLE_TIMEOUT`. `pong` does not count as a user action.

---

## 3. Lobby & Game Discovery

### Global User List

- Any registered user can request the list of all currently connected nicknames (`users:list`).
- Server responds with an array of nickname strings.
- When users connect or disconnect, a `newPlayer` or `playerLeave` event is broadcast to all connected users (configurable with `BROADCAST_CONNECTS`).

### Game List

- The main lobby displays all currently existing games.
- Each game entry shows:
  - Game ID
  - Host nickname
  - Current state: `Not Started`, `In Progress`
  - Player count / player limit
  - Spectator count / spectator limit
  - Whether the game has a **password** (boolean flag; actual password is never exposed)
  - Selected card set names / counts
- A `gameListRefresh` event is sent whenever a game is created, destroyed, or its player/spectator count changes significantly. The server coalesces these to at most one per second.
- The server enforces a **maximum number of simultaneous games** (default: 25, configurable). Attempting to create a game beyond this limit returns `TOO_MANY_GAMES`.
- A single user can only be in one game at a time. Attempting to join a second game returns `CANNOT_JOIN_ANOTHER_GAME`.

---

## 4. Game Creation & Options

### Creating a Game

Only a registered user not already in a game may create a game. The creator automatically becomes the **host** and the **first player**.

### Game Options

All options below are configurable when creating or updating a game (host only). Defaults shown are from the original codebase.

| Option | Key | Type | Default | Min | Max | Notes |
|---|---|---|---|---|---|---|
| Player limit | `playerLimit` | int | 10 | 3 | 20 | Max simultaneous players |
| Spectator limit | `spectatorLimit` | int | 10 | 0 | 20 | Max simultaneous spectators |
| Score goal | `scoreGoal` | int | 8 | 1 | 69 | Points needed to win |
| Blank cards in deck | `blanksInDeck` | int | 0 | 0 | 30 | Number of write-in blank cards shuffled into white deck |
| Password | `password` | string | `""` | — | — | Empty string means no password |
| Timer multiplier | `timerMultiplier` | string | `"1x"` | — | — | See timer options below |
| Card sets | `cardSetIds` | int[] | `[]` | — | — | Array of selected deck IDs |

All values are validated and range-checked server-side.

#### Timer Multiplier Values

Valid values:

`"0.25x"`, `"0.5x"`, `"0.75x"`, `"1x"`, `"1.25x"`, `"1.5x"`, `"1.75x"`, `"2x"`, `"2.5x"`, `"3x"`, `"4x"`, `"5x"`, `"10x"`, `"Unlimited"`

`"Unlimited"` disables timers entirely (no auto-skip).

#### Password Protection

- If `password` is non-empty, the game shows a lock icon and `hasPassword: true` in the game list.
- The actual password is **only** sent to players who are already inside the game.
- When joining a password-protected game, the client must submit the correct password or receive `WRONG_PASSWORD`. Compare with `hash_equals()`.

#### Changing Options Mid-Lobby

- Only the host may change game options while the game is in the `LOBBY` state.
- Options **cannot** be changed once the game has started.
- After updating, a `game:optionsChanged` event is broadcast to everyone in the game, including the updated `gameInfo` object.

### Minimum Card Requirements

Before a game can start, the selected deck(s) must collectively contain:
- At least **50 black cards**
- At least **20 × playerLimit white cards** (to ensure enough cards for all hands and PICK draws)

Failing to meet these thresholds returns `NOT_ENOUGH_CARDS`.

---

## 5. Card Decks & Custom Decks

### Built-in Decks (Database)

- Card data is stored in MySQL.
- The daemon loads all card sets and cards into memory at startup (respecting `INCLUDE_INACTIVE_CARDSETS`). Until cards are loaded, it answers `register` with `SERVER_ERROR`. If the database is unreachable, it logs the error and retries every 5 seconds with a timer. It must not exit to force a retry, because Workerman immediately restarts an exited worker.
- An admin can reload card data with `admin:reloadCards`. Games in progress keep the cards they started with. A failed reload keeps the previous data.
- Decks are listed via `deck:list` and include metadata:
  - `id` (positive integer for built-in decks)
  - `name`
  - `description`
  - `code` (1–20 Unicode characters: letters, spaces, or punctuation, shown on cards)
  - `blackCardsInDeck` count
  - `whiteCardsInDeck` count
  - `isBaseDeck` boolean (base/starter decks)
  - `weight` (ordering weight for display)

### Custom Decks

Custom decks use **negative IDs** internally (to distinguish from DB decks). Their cards also receive unique negative card IDs. They can be loaded in two ways, both through `POST /api/decks.php` (PHP-FPM), so a slow remote server never stalls games.

#### Method 1: JSON URL

- Host provides a URL pointing to a JSON file.
- PHP fetches it with cURL (3-second timeout), parses and validates it, and caches it for **15 minutes**.
- URL must match the allowed pattern (`ALLOWED_DECK_URLS`, `*` allows all public URLs).

**Required request protections** (these apply even when the pattern is `*`):
- Only `http` and `https` schemes.
- Resolve the hostname and reject any address that is not globally routable (`filter_var` with `FILTER_FLAG_GLOBAL_RANGE`). This blocks loopback, private networks, and the Droplet metadata address `169.254.169.254`.
- Pin the connection to the validated address with `CURLOPT_RESOLVE`.
- Do not follow redirects.
- Abort responses larger than `MAX_DECK_BYTES`.

#### Method 2: Raw JSON Paste

- Host pastes raw JSON text directly into the UI.
- PHP validates and caches the deck for **12 hours**, keyed by a SHA-256 hash of its content.

#### Deck Loading Flow

1. Browser sends `{url}` or `{json}` to `POST /api/decks.php` (requires a valid session cookie; rate limited per IP).
2. PHP writes the normalized deck to `storage/decks/{deckToken}.json` using an atomic write (temporary file, then `rename()`). `deckToken` is a 64-character hex string.
3. PHP returns `{deckToken, deckInfo}`.
4. Browser sends `deck:add` with `gameId` and `deckToken`. The daemon accepts only tokens matching `^[a-f0-9]{64}$`, reads the file, and assigns a negative ID.

#### Custom Deck Caching

- Invalid/error responses are cached for **30 seconds** to prevent abuse.
- Each deck keeps the same negative integer ID for the lifetime of the daemon.
- The daemon deletes expired cache files every 5 minutes. If a deck has expired when the game starts, `CUSTOM_SET_CANNOT_FIND` is returned.

#### Custom Deck Metadata Requirements

The JSON must include:
- `name` (non-empty string)
- `description` (string, may be empty)
- `code`: **1 to 20 characters**, containing only letters, spaces, or punctuation in any language (e.g., `"My Deck!"`, `"我的卡组"`)

See [Section 19](#19-custom-deck-json-format) for the full JSON format.

### Adding/Removing Decks from a Game

- `deck:add`: Host submits a built-in `deckId` or a custom `deckToken`. Server returns the deck's metadata.
- `deck:remove`: Host removes a deck by its ID.
- Both are allowed only in `LOBBY` and broadcast `deck:added` / `deck:removed` to everyone in the game.
- Custom decks can be disabled globally with `CUSTOM_DECKS_ENABLED`.

### Black Cards

Each black card has:
- `id`: unique integer
- `text`: prompt text with `_` (underscore) as blank placeholders
- `pick`: number of white cards a player must play (1, 2, or 3)
- `draw`: number of extra white cards dealt to each player for this round (`pick - 1`, capped; 0 for PICK 1)
- `code`: deck identifier shown on card

### White Cards

Each white card has:
- `id`: unique integer
- `text`: response text (HTML-safe)
- `code`: deck identifier
- `isWriteIn`: boolean; `true` for blank cards that require player-entered text

### Blank (Write-In) Cards

- A configurable number of blank white cards (`blanksInDeck`) are shuffled into the white deck, if `ALLOW_BLANK_CARDS` is true.
- When a player plays a blank card, they must also submit custom text for it (1 to `CHAT_MAX_LENGTH` characters).
- The text is applied to the card server-side before it is shown to the judge, and cleared when the card returns to the deck.

### Text Safety

Custom deck text and write-in text decode HTML entities before storage. Card text is rendered with `textContent`, never `innerHTML`, and black-card blank runs are normalized to eight underscores. Nicknames and chat are also rendered with `textContent`.

---

## 6. Game State Machine

Games are finite state machines with the following states:

```
LOBBY --(start)--> [DEALING] --> PLAYING --(all played)--> JUDGING
  ^                    ^                                       |
  |                    |                              (judge picks winner)
  |                    |                                       v
  |                    +------(score < goal)------------- ROUND_OVER
  |                                                            |
  +------------ [RESET] <---- [WIN] <------(score >= goal)-----+
```

States in `[brackets]` are transient (server processes them immediately without waiting for user input).

| State | Wire Value | Display |
|---|---|---|
| `LOBBY` | `"l"` | Not Started |
| `PLAYING` | `"p"` | In Progress |
| `JUDGING` | `"j"` | In Progress |
| `ROUND_OVER` | `"ro"` | In Progress |

Implement states and statuses as PHP backed enums.

### Player Statuses (per state)

| Status | In State | Description |
|---|---|---|
| `HOST` | LOBBY | This player is the game host |
| `IDLE` | LOBBY / PLAYING / JUDGING | Waiting for something |
| `JUDGE` | PLAYING | This player is the Card Czar this round |
| `PLAYING` | PLAYING | This player needs to submit card(s) |
| `JUDGING` | JUDGING | This player (Czar) needs to pick a winner |
| `WINNER` | ROUND_OVER | This player won this game |
| `SPECTATOR` | any | Observing only |

### Starting a Game

- Only the host may click "Start Game."
- Minimum **3 players** required.
- Must have enough cards (see Section 4).
- On start, a random initial judge index is selected; the first actual judge is `(randomIndex + 1) % playerCount`.
- The game broadcasts `game:stateChange` with `state: "p"` (PLAYING) and transitions through DEALING immediately.

### Resetting a Game

A game resets to LOBBY if:
- The player count drops below 3 during an active game (reset with `lostPlayer: true`).
- A game ends normally (winner reached score goal; reset with `lostPlayer: false`).
- The host stops it (`game:stop`).

If the last player leaves, the game is destroyed.

On reset: all player hands are cleared, scores reset to 0, decks are discarded, pending timers are cancelled, and state returns to LOBBY.

---

## 7. Player Hand & Card Display

### Hand Management

- Each player maintains a hand of **10 white cards**.
- At the start of each round (DEALING phase), the server tops up every non-judge player's hand to 10 cards.
- If the black card has `draw > 0`, each non-judge player is dealt that many **extra** cards on top of their regular hand top-up.
- Cards dealt to a player are sent only to that player via `game:cardDealt`, containing only the new cards (not the full hand).
- On `game:cards`, the full hand is returned (used after reconnect).

### Viewing Played Cards

- **During PLAYING state:** A player sees their own played card(s), plus face-down placeholders for each other player who has already played.
- **During JUDGING state:** All played card sets are revealed in randomized order (shuffled server-side so the judge cannot infer who played what).
- **PICK 2/3 cards:** Multiple white cards are displayed together as a set.

### Card Data Sent to Client

White card object:
```json
{
  "cid": 12345,
  "T": "Some response text",
  "W": "BASDK",
  "wi": false
}
```

Black card object:
```json
{
  "cid": 99,
  "T": "Why am I _ when I should be _?",
  "PK": 2,
  "D": 1,
  "W": "BASDK"
}
```

---

## 8. Card Czar (Judge) Rotation

- The judge is tracked by an **index** into the ordered player list.
- After each round, the index increments by 1 (wrapping around to 0).
- The judge for the current round **does not play white cards**; they only choose amongst the played answers.
- If a player joins mid-game, they are added to the end of the rotation and will become judge in turn.
- If a player **leaves** during a round:
  - If they are **earlier in the list** than the current judge index, `judgeIndex` is decremented to compensate.
  - If they **are the judge**, the round is cancelled, all played cards are returned to players' hands, a `game:judgeLeft` event is broadcast, and a new round starts after `ROUND_INTERMISSION` (8 seconds).
- If a judge is **skipped for idling**, a `game:judgeSkipped` event is broadcast, played cards are returned, and the next round begins.

---

## 9. Playing Cards

### Play Card Action

- Event: `game:play`
- Parameters: `gameId`, `cardId`, optional `cardText` (for blank/write-in cards)
- A player may only play during the `PLAYING` state and only if they are not the judge.
- A player must play exactly `blackCard.pick` cards total (may submit them one at a time).
- Once a player has played all required cards, their status changes to `IDLE`.
- All other players see an updated face-down placeholder indicating someone has played.

### Validation

| Check | Error |
|---|---|
| Not in PLAYING state | `NOT_YOUR_TURN` |
| Player is the judge | `NOT_YOUR_TURN` |
| Card not in player's hand | `DO_NOT_HAVE_CARD` |
| Already played required number of cards | `PLAYED_ALL_CARDS` |

### Transition to Judging

Once every non-judge player in `roundPlayers` has submitted exactly `blackCard.pick` cards, the game automatically transitions to `JUDGING` state via `judgingState()`.

---

## 10. Judging & Round Resolution

### Judging Phase

- State: `JUDGING`
- The judge sees all submitted card sets in a **randomly shuffled** order.
- Event: `game:judge`
- Parameters: `gameId`, `cardId` (ID of any one card from the winning set)
- The server verifies the sender is the judge (`NOT_JUDGE`) and identifies the owning player from the card ID.

### Round Complete

After the judge selects a winner:
1. Winning player's score increases by 1.
2. State moves to `ROUND_OVER`.
3. `game:roundComplete` is broadcast to everyone in the game with:
   - `roundWinner`: winner's nickname
   - `winningCard`: card ID of the first card in the winning set
   - `intermission`: 8000 (ms delay before next round)
4. After `ROUND_INTERMISSION` (8 seconds), the game either:
   - Transitions to `WIN` state (and then `RESET`/LOBBY) if the winner's score ≥ `scoreGoal`
   - Starts the next round via `startNextRound()`

### Card Shuffling

- All played white cards are discarded to the white discard pile after a round.
- If the white deck runs out, it is reshuffled from discards and a `game:whiteReshuffle` event is broadcast.
- Same for the black deck: `game:blackReshuffle` is sent on reshuffle.

---

## 11. Scoring & Win Condition

- Each player's score starts at 0 and increments by 1 each time the judge selects their card.
- The game ends when any player's score reaches or exceeds `scoreGoal` (default: 8).
- The winning player's status is shown as `WINNER` in the score display during `ROUND_OVER`.
- Score and status are always included in `PLAYER_INFO` payloads.
- `game:scores` allows clients to explicitly request current scores (useful for reconnect).

---

## 12. Idle Detection & Skip/Kick

### Play Timer

- Base play timeout: **45 seconds** + **15 seconds per card** required by the black card.
- At `playTimer - 10 seconds`, each player who has not played yet receives a `hurryUp` event.
- After the full `playTimer` expires, `skipIdlePlayers()` runs.

### Judge Timer

- Base judge timeout: **40 seconds** + **7 seconds per card** submitted in the round (total cards across all players).
- At `judgeTimer - 10 seconds`, the judge receives a `hurryUp` event.
- After full timeout, `skipIdleJudge()` runs (judge is skipped, `game:judgeSkipped` broadcast).

### Both timers are scaled by `timerMultiplier`. If `"Unlimited"`, no auto-skip occurs.

### Implementation

- Use `Workerman\Timer::add($seconds, $callback, [], false)` for one-shot timers and `Timer::del($timerId)` to cancel.
- Each game holds its timer IDs and cancels them on every state change.
- Each callback checks that the round number it was created for is still current, so a late timer can never act on a newer round.
- If a scaled timer is 10 seconds or shorter, send no separate warning.

### Idle Player Skip/Kick

When `skipIdlePlayers()` runs:
- Any player who has not submitted all required cards is considered idle.
- Their skip counter increments.
- If skip count ≥ **2** (`MAX_SKIPS_BEFORE_KICK`) **or** fewer than 2 players have submitted cards: player is **kicked** from the game (`game:playerKickedIdle` broadcast, followed by `kickedFromGame` sent only to that player).
- Otherwise: player is skipped for this round (`game:playerSkipped`), their cards are returned to hand.
- A player's skip counter resets to 0 each time they successfully play a card.
- If fewer than 3 players remain after kicking, the game resets to lobby.

---

## 13. Spectators

- A user can join a game as a spectator via `game:spectate`.
- Spectators can watch the game in real time but **cannot play cards or judge**.
- Spectators receive all public game events (state changes, played cards, round results, chat).
- Spectator limit is configurable (default: 10, min: 0, max: 20).
- Spectators appear in the `spectators` list in `GAME_INFO`.
- `game:spectatorJoin` and `game:spectatorLeave` events are broadcast when spectators enter/leave.
- Spectators may participate in game chat.

---

## 14. Chat System

### Global Chat

- Any registered user can send a message to all connected users.
- Event: `chat`
- Parameters: `message`, optional `wall` (admin only, server-wide announcement)
- Max message length: **200 characters** (count with `mb_strlen`)
- Quick emoji reactions are sent as ordinary `message` values.
- Broadcast fields: `from`, `message`, `idCode`, `sigil`, optional `fromAdmin`, optional `wall`
- `idCode` is the hashed value, never the raw code.

### Game Chat

- Players and spectators in a game can send in-game messages.
- Event: `game:chat`, delivered only to players/spectators in the same game.
- Game chat can be independently enabled/disabled server-side.

### Chat Flood Protection

Global chat:
- Max **3 messages** per **25 seconds** per user
- Repeat-message detection: cannot send the same message twice in a row
- Repeated-word detection: configurable ratio of unique words required for longer messages
- Minimum spacing in long messages
- All-caps detection for messages above a configurable length

Game chat:
- Max **5 messages** per **30 seconds** per user

### Shadow Ban

- Configurable list of strings/patterns (`SHADOW_BAN_PATTERNS`) that trigger shadow-banning.
- Shadow-banned messages appear normal to the sender but are delivered only to admins (`filteredChat` event).

---

## 15. Admin Controls

By default, admins must connect from an allowed IP address (`ADMIN_IPS`) and authenticate with `ADMIN_PASSWORD`. Set `RESTRICT_ADMIN_IPS=false` to authenticate from any IP with the password alone.

### Real Client IP Behind Apache (Required)

Every connection reaches the daemon from `127.0.0.1` because Apache proxies it. Using the socket address would make **every user an admin**.

- If the socket address is in `TRUSTED_PROXIES`, use the **right-most** entry of `X-Forwarded-For` (the one Apache appended). Entries further left can be forged by the client.
- If the socket address is not a trusted proxy, ignore `X-Forwarded-For`.
- In production, a proxied connection with no usable `X-Forwarded-For` is never an admin.
- PHP-FPM endpoints use `REMOTE_ADDR`.
- If a CDN or load balancer is added in front of Apache, configure `mod_remoteip` with its address ranges first.

| Action | Event | Description |
|---|---|---|
| Kick user | `admin:kick` | Disconnect a user by nickname |
| Ban user | `admin:ban` | Disconnect and ban by IP address (held in memory) |
| Wall message | `chat` + `wall: true` | Broadcast a server-wide announcement |
| Verbose logging | `admin:verboseLog` | Toggle verbose server logs |
| Whois | `admin:whois` | Get IP address and session info for a user |
| Reload cards | `admin:reloadCards` | Reload built-in card data from the database |

The daemon checks `isAdmin` on every admin event. The `/admin` page keeps its controls and server stats hidden until password authentication succeeds. Restricting the `/admin` page in Apache is optional extra protection and does not replace these checks.

---

## 16. Real-time Event System (WebSocket Protocol)

The original PYX used HTTP Long Polling. **Replace it entirely with a native WebSocket connection** at `/ws`.

Socket.io is not used: PHPSocketIO, the common PHP Socket.io server, does not support Socket.io v3/v4 clients or Workerman 5. A small JSON protocol over native WebSocket needs no client library.

### Message Envelope

```json
// Client -> Server (request)
{ "id": 17, "event": "game:join", "data": { "gameId": 3, "password": "" } }

// Server -> Client (reply to request 17)
{ "id": 17, "ok": true, "data": { "gameId": 3 } }
{ "id": 17, "ok": false, "error": "wp" }

// Server -> Client (push, no id)
{ "event": "game:playerJoin", "data": { "gameId": 3, "nickname": "Alex" } }
```

(Comments are for illustration; messages are plain JSON.)

- UTF-8 text frames only. Maximum inbound message size: **16 KB**.
- Unknown events return `BAD_OP`; malformed JSON or wrong parameter types return `BAD_REQUEST`.
- Before registration, only `register` and `pong` are accepted (`NOT_REGISTERED`).
- Apply a general per-connection rate limit (default 20 messages per second) returning `TOO_FAST`.
- The daemon keeps an index of connections per game so pushes go only to the intended recipients.

### Client Wrapper (`assets/js/socket.js`)

A small class, with no dependencies, that provides:
- `request(event, data)` returning a Promise matched on `id`, with a timeout
- `on(event, handler)` for pushes
- Automatic `pong` replies
- Automatic reconnect with exponential backoff and jitter, followed by `register` with the `persistentId` and a state refresh
- A visible "Reconnecting…" indicator. Game actions are not queued while disconnected.

### Client → Server Events (Actions)

| Event | Parameters | Description |
|---|---|---|
| `register` | `nickname`, `persistentId?`, `idCode?` | Register / reconnect |
| `logout` | — | Log out |
| `pong` | — | Heartbeat reply |
| `users:list` | — | List connected nicknames |
| `chat` | `message`, `wall?` | Send global chat |
| `game:create` | `options?` | Create a new game |
| `game:list` | — | Fetch current game list |
| `game:join` | `gameId`, `password?` | Join a game as player |
| `game:spectate` | `gameId`, `password?` | Join a game as spectator |
| `game:leave` | `gameId` | Leave current game |
| `game:start` | `gameId` | Start game (host only) |
| `game:stop` | `gameId` | Stop/reset game (host only) |
| `game:options` | `gameId`, `options` | Update game options (host only, lobby only) |
| `game:chat` | `gameId`, `message` | Send in-game chat |
| `game:info` | `gameId` | Get full game info |
| `game:cards` | `gameId` | Get current black card + hand + played cards |
| `game:scores` | `gameId` | Get current scores and statuses |
| `game:play` | `gameId`, `cardId`, `cardText?` | Play a white card |
| `game:judge` | `gameId`, `cardId` | Judge selects winning card |
| `deck:add` | `gameId`, `deckId?`, `code?`, `deckToken?` | Add a built-in card set by ID or code, or a custom set by token |
| `deck:remove` | `gameId`, `deckId` | Remove a card set from a game |
| `deck:list` | — | List all available built-in card sets |
| `server:stats` | — | Users, games, uptime, memory use (admin only) |
| `admin:login` | `password` | Authenticate an allow-listed IP as admin |
| `admin:kick` | `nickname` | Admin only |
| `admin:ban` | `nickname` | Admin only |
| `admin:whois` | `nickname` | Admin only |
| `admin:verboseLog` | `enabled` | Admin only |
| `admin:reloadCards` | — | Admin only |

### Server → Client Events (Push)

`registered` is delivered as the reply data of `register`. All others are pushes.

| Event | Payload Fields | Description |
|---|---|---|
| `registered` | `nickname`, `persistentId`, `sessionId`, `sigil`, `maxGames`, `inProgress`, `next?`, `gameId?` | Registration confirmed |
| `ping` | — | Heartbeat; client replies `pong` |
| `chat` | `from`, `message`, `sigil`, `idCode`, `wall?`, `fromAdmin?` | Global chat message |
| `filteredChat` | `from`, `message` | Shadow-banned chat (admins only) |
| `newPlayer` | `nickname`, `sigil` | User connected |
| `playerLeave` | `nickname`, `reason?` | User disconnected |
| `gameListRefresh` | — | Game list has changed, client should re-request |
| `game:playerJoin` | `gameId`, `nickname` | Player joined the game |
| `game:playerLeave` | `gameId`, `nickname` | Player left the game |
| `game:spectatorJoin` | `gameId`, `nickname` | Spectator joined |
| `game:spectatorLeave` | `gameId`, `nickname` | Spectator left |
| `game:stateChange` | `gameId`, `state`, `blackCard?`, `playTimer?`, `whiteCards?`, `gamePermalink?` | Game state transitioned |
| `game:playerInfoChange` | `gameId`, `playerInfo` | One player's name/score/status changed |
| `game:roundComplete` | `gameId`, `roundWinner`, `winningCard`, `intermission`, `roundPermalink?` | Round ended, winner announced |
| `game:optionsChanged` | `gameId`, `gameInfo` | Host updated game options |
| `game:chat` | `gameId`, `from`, `message`, `sigil` | In-game chat message |
| `game:cardDealt` | `gameId`, `hand` | New card(s) dealt to this player |
| `game:whiteReshuffle` | `gameId` | White deck reshuffled |
| `game:blackReshuffle` | `gameId` | Black deck reshuffled |
| `game:judgeLeft` | `gameId`, `intermission` | Judge left; round cancelled |
| `game:judgeSkipped` | `gameId` | Judge idle-skipped |
| `game:playerSkipped` | `gameId`, `nickname` | Player idle-skipped this round |
| `game:playerKickedIdle` | `gameId`, `nickname` | Player kicked for repeated idling |
| `hurryUp` | `gameId` | 10-second warning to play/judge |
| `kickedFromGame` | `gameId` | You were kicked from the game (idle) |
| `kicked` | `reason` | You were disconnected by an admin or by session replacement |
| `banned` | `reason` | You were banned |
| `deck:added` | `gameId`, `deckInfo` | Deck added to game |
| `deck:removed` | `gameId`, `deckId` | Deck removed from game |

---

## 17. HTTP / WebSocket API Reference

### HTTP Endpoints (PHP-FPM)

| Method & Path | Body / Query | Returns |
|---|---|---|
| `POST /api/session.php` | — | Sets `pyx_sid` cookie; `{ok: true}` |
| `GET /api/config.php` | — | Public client settings: `wsUrl`, enabled features, option limits |
| `GET /api/cardsets.php` | — | Built-in card sets with counts |
| `GET /api/cards.php` | `cardSetId`, `page` | Paginated cards in a set |
| `POST /api/decks.php` | `{url}` or `{json}` | `{deckToken, deckInfo}` |

Rules: JSON responses; errors are `{"ok": false, "error": "<wire value>"}` with a suitable HTTP status. `POST` requests require `Content-Type: application/json` and an allowed `Origin`. All SQL uses prepared statements.

### Player Info Object

```json
{
  "N": "PlayerNick",
  "sc": 3,
  "st": "sp"
}
```
`st` values: `"sh"` (host), `"si"` (idle), `"sj"` (czar/judge), `"sjj"` (judging), `"sp"` (playing), `"sw"` (winner), `"sv"` (spectator)

### Game Info Object

```json
{
  "gid": 0,
  "gca": 1714000000000,
  "H": "HostNick",
  "S": "l",
  "go": {
    "pL": 10,
    "vL": 10,
    "sl": 8,
    "bl": 0,
    "tm": "1x",
    "css": [1, 2, 3]
  },
  "hp": false,
  "P": ["HostNick", "Player2"],
  "V": [],
  "ccs": []
}
```

### Game Option Data Object

```json
{
  "pL": 10,
  "vL": 10,
  "sl": 8,
  "bl": 0,
  "tm": "1x",
  "pw": "optional-password",
  "css": [1, 2, -1]
}
```

---

## 18. Database Schema

MySQL 8.4, InnoDB, `utf8mb4`. `database/schema.sql` is applied by `php bin/migrate.php` using the administrative database account, and is safe to run repeatedly. `CREATE TABLE IF NOT EXISTS` does not change an existing table, so verify the columns of any table that already exists.

```sql
CREATE TABLE IF NOT EXISTS card_sets (
  id          INT          NOT NULL AUTO_INCREMENT,
  name        VARCHAR(255) NOT NULL,
  description TEXT         NOT NULL DEFAULT (''),
  code   VARCHAR(20)  NOT NULL,
  weight      INT          NOT NULL DEFAULT 0,
  base_deck   BOOLEAN      NOT NULL DEFAULT FALSE,
  active      BOOLEAN      NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id),
  UNIQUE KEY card_sets_name_code (name, code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE card_sets MODIFY COLUMN code VARCHAR(20) NOT NULL;

CREATE TABLE IF NOT EXISTS black_cards (
  id          INT  NOT NULL AUTO_INCREMENT,
  card_set_id INT  NOT NULL,
  text        TEXT NOT NULL,
  pick        INT  NOT NULL DEFAULT 1,
  draw        INT  NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY black_cards_set_idx (card_set_id),
  CONSTRAINT black_cards_set_fk FOREIGN KEY (card_set_id)
    REFERENCES card_sets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS white_cards (
  id          INT  NOT NULL AUTO_INCREMENT,
  card_set_id INT  NOT NULL,
  text        TEXT NOT NULL,
  PRIMARY KEY (id),
  KEY white_cards_set_idx (card_set_id),
  CONSTRAINT white_cards_set_fk FOREIGN KEY (card_set_id)
    REFERENCES card_sets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
```

- Every table must have a primary key. DigitalOcean Managed MySQL enforces this by default.
- Declare foreign keys at table level. Do not rely on a column-level `REFERENCES` clause.
- MySQL commits schema changes immediately, so a migration cannot be rolled back as one transaction. Each statement must be safe to rerun.

### Database Accounts

| Account | Used by | Privileges on the `pyx` database |
|---|---|---|
| `pyx_app` | Daemon and PHP-FPM | `SELECT` |
| `pyx_admin` | `bin/migrate.php`, `bin/import-deck.php` | `SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES` |

The running application only reads card data, so it gets no write access. `pyx_admin` credentials live in `.env.admin`, which the web server cannot read. The provider's administrator account (`doadmin`) or MySQL `root` is used only to create the database and these accounts.

### Seeding Card Data

`php bin/import-deck.php deck.json [--base] [--weight=N]` imports a file in the [Section 19](#19-custom-deck-json-format) format into these tables inside one transaction. A deck with the same name and code is updated in place (its cards are replaced), never duplicated. Restart the daemon or run `admin:reloadCards` afterwards.

### Connecting from PHP (`src/Db/Connection.php`)

```php
<?php
declare(strict_types=1);

namespace Pyx\Db;

use PDO;
use Pdo\Mysql;

final class Connection
{
    public static function open(
        string $host,
        int $port,
        string $database,
        string $user,
        string $password,
        string $sslCa = ''
    ): PDO {
        $dsn = "mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4";

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
        ];

        if ($sslCa !== '') {
            $options[Mysql::ATTR_SSL_CA] = $sslCa;
            $options[Mysql::ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }

        return new PDO($dsn, $user, $password, $options);
    }
}
```

- Requires the `pdo_mysql` extension (Ubuntu package `php-mysql`).
- `DB_SSL_CA` is required for a managed database, which accepts only encrypted connections. Never disable certificate verification to work around an error.
- Use `Pdo\Mysql` constants. The older `PDO::MYSQL_ATTR_*` names are deprecated in PHP 8.4.
- With `host=localhost`, PHP connects through the local Unix socket and ignores the port.
- Use prepared statements everywhere. Bind `LIMIT` and `OFFSET` values with `PDO::PARAM_INT`.
- The daemon opens a connection only to load cards, then closes it.

### In-Memory Game State (not persisted)

**Game object:**
```
games[id] -> {
  id, hostNick, state, options,
  players: [ { nick, score, skipCount, hand: [cardId, ...], status } ],
  spectators: [ nick, ... ],
  judgeIndex, roundNumber,
  blackCardId (current),
  playedCards: { nick -> [cardId, ...] },
  roundPlayers: [nick, ...],
  customDeckIds: [id, ...],
  timerIds: [int, ...]   (server-side only)
}
```

**User/Session object:**
```
sessions[persistentId] -> {
  nickname, sessionId, cookieHash, idCode, isAdmin, ip,
  connectedAt, lastSeen, lastAction, connectionId, currentGameId
}
```

---

## 19. Custom Deck JSON Format

Custom decks follow the **Cardcast JSON format** (compatible with the original PYX):

```json
{
  "name": "My Custom Deck",
  "description": "A description of the deck.",
  "code": "My Deck!",
  "calls": [
    { "text": ["Why is ", " better than ", "?"] },
    { "text": ["I like my coffee like I like my ", "."] },
    { "text": ["Where is my super suit?", ""] }
  ],
  "responses": [
    { "text": ["A beautiful sunset"] },
    { "text": ["Doing taxes naked"] }
  ]
}
```

### Black Card Text Format (`calls`)

- Each entry in `calls` is an object with a `text` array of literal text segments.
- A blank sits between each pair of adjacent segments.
- `pick` is `text.length - 1`. Entries giving a `pick` below 1 or above 3 are rejected.
- `draw` is `max(0, pick - 1)`.
- If the final segment is empty and the one before it ends in `?`, `.`, or `!`, show no trailing blank (the third example is PICK 1 with no visible blank).

Example: `["Why is ", " better than ", "?"]` → PICK 2, rendered as "Why is ___ better than ___?"

### White Card Text Format (`responses`)

- Each entry in `responses` is an object with a `text` array containing a **single string**.
- Empty text entries are ignored.

### Code Requirement

- Must contain **1 to 20 characters**, counted as Unicode code points.
- Only letters, spaces, and punctuation are allowed, including letters from any language. Combining marks used by supported scripts are allowed.
- Examples: `"My Deck!"`, `"Café — Amis"`, `"我的卡组"`

---

## 20. Server Configuration

Settings live in `.env.local` in the project root (**outside** `public/`), loaded with `vlucas/phpdotenv` by both the daemon and PHP-FPM. Permissions: `640`, owner the deployment user, group `www-data`.

The two `DB_ADMIN_*` settings live in a separate `.env.admin` file (`600`, owner the deployment user), loaded only by the command-line database scripts.

Commit only `.env.example` and `.env.admin.example`. Restart the daemon after changes.

### Environment & Network

| Setting | Default | Description |
|---|---|---|
| `APP_ENV` | `production` | `production` or `development` |
| `APP_URL` | — | Public base URL, e.g. `https://play.bitultorah.com` |
| `APP_SECRET` | — | At least 32 random bytes; signs session cookies. Required. |
| `WS_LISTEN` | `127.0.0.1:8080` | Daemon bind address. Never bind publicly in production. |
| `WS_URL` | `/ws` | WebSocket URL given to clients (`ws://localhost:8080/ws` in development) |
| `ALLOWED_ORIGINS` | value of `APP_URL` | Comma-separated origins allowed to connect |
| `TRUSTED_PROXIES` | `127.0.0.1,::1` | Proxies whose `X-Forwarded-For` is trusted |
| `PING_TIMEOUT_SECONDS` | `60` | Disconnect / reconnect grace period |
| `IDLE_TIMEOUT_SECONDS` | `3600` | No user action timeout |
| `LOGO_PATH` | `""` | Public URL path to an optional navbar logo |

### Database

| Setting | Default | Description |
|---|---|---|
| `DB_HOST` | — | Managed: the cluster's private (VPC) hostname. Local: `localhost`. Required. |
| `DB_PORT` | `3306` | Managed MySQL uses `25060` |
| `DB_NAME` | `pyx` | Database name |
| `DB_USER` | `pyx_app` | Read-only runtime account |
| `DB_PASSWORD` | — | Required |
| `DB_SSL_CA` | `""` | Path to the CA certificate. Required for managed; empty for local. |
| `DB_ADMIN_USER` | `pyx_admin` | In `.env.admin` only |
| `DB_ADMIN_PASSWORD` | — | In `.env.admin` only |

### Game & Feature Settings

| Setting | Default | Description |
|---|---|---|
| `MAX_USERS` | `200` | Max simultaneous connected users |
| `MAX_GAMES` | `25` | Max simultaneous games |
| `BROADCAST_CONNECTS` | `true` | Announce connects/disconnects globally |
| `GLOBAL_CHAT_ENABLED` | `true` | Enable/disable global chat |
| `GAME_CHAT_ENABLED` | `true` | Enable/disable in-game chat |
| `ADMIN_IPS` | `127.0.0.1,::1` | Comma-separated admin IPs. In production, set to your own public IP. |
| `RESTRICT_ADMIN_IPS` | `true` | Require an IP in `ADMIN_IPS` in addition to the admin password. |
| `ADMIN_PASSWORD` | — | Strong password required to unlock the admin panel and stats |
| `BANNED_NICKS` | `""` | Comma-separated reserved/banned nicknames |
| `SHADOW_BAN_PATTERNS` | `""` | Comma-separated shadow-ban strings |
| `CUSTOM_DECKS_ENABLED` | `true` | Allow custom deck loading |
| `CUSTOM_DECKS_SHOW_URL` | `true` | Show URL input in UI |
| `CUSTOM_DECKS_SHOW_JSON` | `true` | Show JSON paste input in UI |
| `PRESET_DECK_URLS` | `""` | Semicolon-separated `name,URL` custom deck presets shown in game deck controls; quote dotenv values when names contain spaces |
| `ALLOWED_DECK_URLS` | `*` | Allowed URL patterns for custom decks |
| `MAX_DECK_BYTES` | `1048576` | Maximum custom deck size |
| `ID_CODE_SALT` | `""` | Secret for hashing ID codes |
| `ID_CODE_ENABLED` | `true` | Show the identification code field and accept identification codes |
| `INCLUDE_INACTIVE_CARDSETS` | `true` | Include inactive card sets in listing |
| `DEFAULT_PLAYER_LIMIT` | `10` | Default new-game player limit |
| `MIN_PLAYER_LIMIT` | `3` | Minimum player limit |
| `MAX_PLAYER_LIMIT` | `20` | Maximum player limit |
| `DEFAULT_SPECTATOR_LIMIT` | `10` | Default spectator limit |
| `MIN_SPECTATOR_LIMIT` | `0` | Minimum spectator limit |
| `MAX_SPECTATOR_LIMIT` | `20` | Maximum spectator limit |
| `DEFAULT_SCORE_LIMIT` | `8` | Default score goal |
| `MIN_SCORE_LIMIT` | `1` | Minimum score goal |
| `MAX_SCORE_LIMIT` | `69` | Maximum score goal |
| `DEFAULT_BLANK_CARDS` | `0` | Default blank cards in deck |
| `MIN_BLANK_CARDS` | `0` | Minimum blank card count |
| `MAX_BLANK_CARDS` | `30` | Maximum blank card count |
| `ALLOW_BLANK_CARDS` | `true` | Allow blank/write-in cards globally |
| `CHAT_MAX_LENGTH` | `200` | Max chat message character length |

---

## 21. Frontend Pages & Components

### Pages

Apache rewrites each clean route to a static HTML file. Because routes such as `/game/12` are nested, all asset and API paths must start with `/`.

| Route | File | Description |
|---|---|---|
| `/` | `index.php` | Main lobby: nickname entry (if not registered), game list, global chat |
| `/game/:id` | `game.php` | In-game view (ID read from `location.pathname`) |
| `/cardsets` | `cardsets.php` | Browse / manage card sets |
| `/admin`, `/stats` | `admin.php` | Password-protected admin panel, including server stats |
| `/viewcards` | `viewcards.php` | Browse cards in a deck |

Each page load opens a new WebSocket and resumes the session. Switching between lobby and game may therefore be done in-page with `history.pushState` to avoid reconnecting.

### Components

#### Lobby Page

- **Nickname form:** Input field + submit. Validates format client-side before submitting.
- **Connected users count / list button**
- **Game list table:** Each row shows game name/ID, host, status, player count, password indicator, join/spectate buttons.
  - Highlight games that are joinable (in LOBBY state, have open slots, no password or user knows it).
  - "Create Game" button opens a modal.
- **Create Game modal:**
  - Player limit slider/input
  - Spectator limit slider/input
  - Score goal slider/input
  - Blank cards slider/input
  - Timer multiplier dropdown
  - Password field (optional)
  - Card set selector (searchable list of available decks with black/white card counts)
  - Custom deck section with URL input and/or JSON textarea (if enabled)
- **Global chat panel** (right sidebar or bottom panel)

#### In-Game Page

- **Game header:** Game ID, host name, state badge, current round info.
- **Player scoreboard:** Table of all players with name, score, and status badge. Judge is highlighted.
- **Spectator list** (collapsible)
- **Black card display:** Large card with prompt text, PICK/DRAW indicators.
- **Hand area** (hidden from judge during PLAYING):
  - Each white card is clickable.
  - Selected cards are highlighted.
  - PICK 2/3: player must click multiple cards; order matters.
  - Write-in blank cards: clicking opens a text input.
  - "Play" submit button (disabled until correct number selected).
- **Played cards area:**
  - During PLAYING: face-down placeholders for other players' submissions, your own card face-up.
  - During JUDGING: all card sets revealed, face-up. Judge clicks to select winner.
- **Round result banner:** Shows winner's name and winning card(s) for `ROUND_INTERMISSION` duration.
- **Game options panel** (host only, LOBBY state): Inline edit of all game options.
- **Start Game / Stop Game buttons** (host only)
- **Leave Game button**
- **In-game chat panel**
- **Deck management panel** (host only, LOBBY state)

#### Spectator View

Same as in-game view but hand area is hidden and play/judge controls are disabled. Spectator sees all card reveals.

#### General

- Responsive layout usable on phones.
- Cards and controls are keyboard accessible.
- Bootstrap files are committed under `assets/vendor/` (no build step).

---

## 22. Error Codes Reference

| Code | Wire Value | Message |
|---|---|---|
| `ACCESS_DENIED` | `ad` | Access denied. |
| `ALREADY_STARTED` | `as` | The game has already started. |
| `ALREADY_STOPPED` | `aS` | The game has already stopped. |
| `BAD_OP` | `bo` | Invalid operation. |
| `BAD_REQUEST` | `br` | Bad request. |
| `BANNED` | `B&` | Banned. |
| `CANNOT_JOIN_ANOTHER_GAME` | `cjag` | You cannot join another game. |
| `CAPSLOCK` | `CL` | Try turning caps lock off. |
| `CUSTOM_SET_CANNOT_FIND` | `cscf` | Cannot find custom deck with the given ID, URL, or JSON. |
| `DO_NOT_HAVE_CARD` | `dnhc` | You don't have that card. |
| `GAME_FULL` | `gf` | That game is full. Join another. |
| `INVALID_CARD` | `ic` | Invalid card specified. |
| `INVALID_GAME` | `ig` | Invalid game specified. |
| `INVALID_ID_CODE` | `iid` | ID code must be 8–100 characters. |
| `INVALID_NICK` | `in` | Nickname format invalid. |
| `MESSAGE_TOO_LONG` | `mtl` | Message exceeds 200 characters. |
| `NICK_IN_USE` | `niu` | Nickname already in use. |
| `NO_CARD_SPECIFIED` | `ncs` | No card specified. |
| `NOT_ENOUGH_CARDS` | `nec` | Not enough cards in selected decks. |
| `NOT_ENOUGH_PLAYERS` | `nep` | Not enough players to start. |
| `NOT_GAME_HOST` | `ngh` | Only the game host can do that. |
| `NOT_IN_THAT_GAME` | `nitg` | You are not in that game. |
| `NOT_JUDGE` | `nj` | You are not the judge. |
| `NOT_REGISTERED` | `nr` | Not registered. |
| `NOT_YOUR_TURN` | `nyt` | It is not your turn. |
| `PLAYED_ALL_CARDS` | `pac` | You already played all required cards. |
| `REPEAT_MESSAGE` | `rm` | You can't repeat the same message. |
| `SERVER_ERROR` | `serr` | Server error. |
| `SESSION_EXPIRED` | `se` | Session expired. Refresh the page. |
| `TOO_FAST` | `tf` | Chatting too fast. |
| `TOO_MANY_GAMES` | `tmg` | Too many games in progress. |
| `TOO_MANY_USERS` | `tmu` | Too many users connected. |
| `WRONG_PASSWORD` | `wp` | Incorrect password. |

---

## 23. Documentation Deliverables & Deployment Guide

The project is not complete without these documents:

| File | Contents |
|---|---|
| `README.md` | Overview, local development setup, how to run tests, link to the deployment guide |
| `docs/DEPLOYMENT.md` | Step-by-step production deployment on a DigitalOcean Droplet with Apache |
| `.env.example`, `.env.admin.example` | Every setting from Section 20 with a comment and safe placeholder |
| `deploy/` | Ready-to-copy Apache, MPM, and systemd files (Appendix C) |

### Deployment Guide Requirements

`docs/DEPLOYMENT.md` must be written for someone who has never deployed this application. Every command must be copy-pasteable, placeholders (domain, IP, user) must be clearly marked and listed once at the top, and each step must say how to confirm it worked. It must contain, in this order:

1. **Prerequisites:** DigitalOcean account, domain name, SSH key, and a choice of database option (see step 8).
2. **Create the Droplet:** Ubuntu 26.04 LTS (`ubuntu-26-04-x64`). Suggested starting size: 1 vCPU / 1 GB RAM with a managed database, or 2 GB with MySQL on the Droplet (confirm by load testing). Choose a region close to players, and note the region and VPC network.
3. **DNS:** A record (and AAAA if IPv6 is enabled) pointing to the Droplet.
4. **Secure the server:** non-root sudo user, disable root and password SSH login, automatic security updates, firewall allowing only 22, 80, and 443 (UFW and/or DigitalOcean Cloud Firewall). Ports 8080 and 3306 stay closed.
5. **Install packages:**
   ```bash
   sudo apt update && sudo apt upgrade -y
   sudo apt install -y apache2 php-fpm php-cli php-mysql php-curl php-mbstring php-xml \
     composer git unzip certbot python3-certbot-apache
   php -v
   php -m | grep -E 'pcntl|posix|pdo_mysql|curl|mbstring'
   ```
6. **Enable Apache modules and PHP-FPM:**
   ```bash
   sudo a2enmod proxy proxy_http proxy_fcgi setenvif rewrite headers ssl
   sudo a2enconf php8.4-fpm
   apache2ctl -M | grep mpm   # expect mpm_event
   ```
7. **Deploy the code:** clone to `/var/www/pyx`, run `composer install --no-dev --optimize-autoloader` as a non-root user, set ownership so code is read-only to `www-data` and `storage/` is writable.
8. **Set up the database:** follow **one** of the options in [Database Setup on DigitalOcean](#database-setup-on-digitalocean).
9. **Configure:** create `.env.local` and `.env.admin`, generate secrets with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`, set `ADMIN_IPS`, apply file permissions.
10. **Create tables and load cards:** run `php bin/migrate.php`, import decks with `php bin/import-deck.php`, and verify card counts. A game needs at least 50 black cards and 20 × player limit white cards. Skip imports if the database is already populated.
11. **Game daemon:** install `deploy/pyx.service`, then `sudo systemctl daemon-reload && sudo systemctl enable --now pyx`. Verify with `systemctl status pyx`, `ss -ltnp | grep 8080` (must show `127.0.0.1`), and a log line confirming the card counts loaded.
12. **Apache site:** install the virtual host and MPM settings, disable the default site, run `sudo apache2ctl configtest`, restart.
13. **HTTPS:** `sudo certbot --apache -d <domain>`, confirm the generated SSL virtual host still contains the `/ws` proxy lines, and test `sudo certbot renew --dry-run`.
14. **Verification checklist:**
    - Home page loads over HTTPS; browser developer tools show `/ws` returning status 101.
    - Three browsers can register, create a game, and complete a full round.
    - A connection survives 10 idle minutes.
    - Refreshing mid-game returns the player to the same seat.
    - `/.env.local`, `/.env.admin`, `/src/`, `/storage/`, and `/composer.json` are not reachable.
    - The database is not reachable from the public internet.
    - `pyx_app` cannot write to the database.
    - A non-admin IP is refused admin actions; the admin IP is accepted.
    - After `sudo reboot`, the site works with no manual steps.
15. **Updating:** warn players with a wall message, back up the database, pull the new release, `composer install --no-dev -o`, run migrations, `sudo systemctl restart pyx`, reload PHP-FPM. State clearly that restarting ends all games. Never use Workerman's `reload` command, which discards in-memory state.
16. **Rollback:** return to the previous Git tag and repeat the update steps. Restore the database if a migration changed it in an incompatible way.
17. **Operations:** viewing logs (`journalctl -u pyx -f`, Apache, PHP-FPM, and database logs), log rotation, backups and a tested restore (see below), copy of `.env.local` and `.env.admin` kept securely, monitoring, OS and Composer security updates (`composer audit`).
18. **Troubleshooting** table covering at least:

    | Symptom | Likely cause |
    |---|---|
    | `/ws` returns 503 | Daemon not running |
    | `/ws` returns 404 or 400 | Missing `upgrade=websocket` or proxy modules |
    | Connection closed during handshake | `ALLOWED_ORIGINS` or `APP_SECRET` mismatch |
    | Disconnects at regular intervals | Proxy timeout shorter than the heartbeat |
    | Site stops accepting connections under load | Apache `MaxRequestWorkers` too low |
    | Everyone, or nobody, is admin | Client IP / `TRUSTED_PROXIES` handling |
    | PHP source downloads in the browser | PHP-FPM configuration not enabled |
    | `could not find driver` | `php-mysql` not installed, or PHP-FPM not restarted |
    | Database connection times out | Droplet missing from trusted sources, wrong hostname or port |
    | `insecure transport` or `Cannot connect to MySQL using SSL` | `DB_SSL_CA` unset, wrong, or unreadable by `www-data` |
    | `Access denied for user` | Wrong password, host part, or missing grant |
    | Registration returns `SERVER_ERROR` after a restart | Cards not loaded; check the daemon log |
    | Permission denied in logs | `storage/` ownership |

### Database Setup on DigitalOcean

The guide must give both options below in full, with the same standard as the other steps: copy-pasteable commands and a way to confirm each one worked. Check control panel labels against the current interface when writing it.

#### Option A: DigitalOcean Managed MySQL (recommended)

DigitalOcean handles patching and daily backups. It is billed separately from the Droplet.

1. **Create the cluster:** Databases → Create Database → MySQL, version 8.4. Choose a plan (a single-node Basic plan is a reasonable start; it has no standby failover), the **same region and VPC as the Droplet**, and a name such as `pyx-db`. Wait until the cluster is ready.
2. **Restrict access:** on the cluster's **Network Access** tab, add the Droplet as a trusted source. Add no other sources.
3. **Create the database:** on the **Users & Databases** tab, add a database named `pyx`.
4. **Collect connection details:** from the Overview page, choose the **private network (VPC)** connection and record the host, port (`25060`), and `doadmin` password.
5. **Install the CA certificate:** download it from the Connection Details section, copy it to the Droplet, and install it:
   ```bash
   # on your computer
   scp ca-certificate.crt <user>@<droplet-ip>:~
   # on the Droplet
   sudo install -D -m 644 ~/ca-certificate.crt /etc/pyx/db-ca.crt
   ```
6. **Connect from the Droplet:**
   ```bash
   sudo apt install -y mysql-client
   mysql -u doadmin -p -h <db-private-host> -P 25060 -D pyx \
     --ssl-mode=VERIFY_IDENTITY --ssl-ca=/etc/pyx/db-ca.crt
   ```
7. **Create the application accounts.** Create them with SQL so that they start with no privileges (users added in the control panel receive the same privileges as `doadmin`). Use two different generated passwords.
   ```sql
   CREATE USER 'pyx_app'@'%'   IDENTIFIED BY '<app-password>';
   CREATE USER 'pyx_admin'@'%' IDENTIFIED BY '<admin-password>';

   GRANT SELECT ON pyx.* TO 'pyx_app'@'%';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES
     ON pyx.* TO 'pyx_admin'@'%';

   SHOW GRANTS FOR 'pyx_app'@'%';
   SHOW GRANTS FOR 'pyx_admin'@'%';
   ```
8. **Application settings:**
   ```ini
   # .env.local
   DB_HOST=<db-private-host>
   DB_PORT=25060
   DB_NAME=pyx
   DB_USER=pyx_app
   DB_PASSWORD=<app-password>
   DB_SSL_CA=/etc/pyx/db-ca.crt

   # .env.admin
   DB_ADMIN_USER=pyx_admin
   DB_ADMIN_PASSWORD=<admin-password>
   ```

**Backups and restore:** backups run daily and are kept for 7 days, with point-in-time recovery. A restore creates a **new** cluster. The guide must cover updating `DB_HOST`, the CA certificate, and trusted sources, checking both accounts, and restarting the daemon. Destroying a cluster destroys its backups, so also keep periodic exports elsewhere:

```bash
mysqldump -u pyx_admin -p -h <db-private-host> -P 25060 \
  --ssl-mode=VERIFY_IDENTITY --ssl-ca=/etc/pyx/db-ca.crt \
  --single-transaction --no-tablespaces --set-gtid-purged=OFF \
  --result-file=pyx-export.sql pyx
```

#### Option B: MySQL on the Droplet

Lower cost, but you handle updates and backups.

1. **Install:**
   ```bash
   sudo apt install -y mysql-server
   sudo systemctl enable --now mysql
   mysql --version          # expect 8.4
   sudo mysql_secure_installation
   ```
2. **Confirm it listens locally only:**
   ```bash
   sudo ss -ltnp | grep mysql     # addresses must be 127.0.0.1 or ::1
   ```
3. **Create the database and accounts** (`sudo mysql`):
   ```sql
   CREATE DATABASE pyx CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

   CREATE USER 'pyx_app'@'localhost'   IDENTIFIED BY '<app-password>';
   CREATE USER 'pyx_admin'@'localhost' IDENTIFIED BY '<admin-password>';

   GRANT SELECT ON pyx.* TO 'pyx_app'@'localhost';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES
     ON pyx.* TO 'pyx_admin'@'localhost';

   SHOW GRANTS FOR 'pyx_app'@'localhost';
   ```
4. **Application settings:** as in Option A, but `DB_HOST=localhost`, `DB_PORT=3306`, and `DB_SSL_CA=` (empty).
5. **Schedule backups** in `/etc/cron.d/pyx-backup` (keeps 14 days):
   ```cron
   30 3 * * * root umask 077; mysqldump --single-transaction --no-tablespaces --result-file=/var/backups/pyx/pyx-$(date +\%F).sql pyx
   50 3 * * * root find /var/backups/pyx -name 'pyx-*.sql' -mtime +14 -delete
   ```
   Create the folder first with `sudo install -d -m 700 /var/backups/pyx`. Also enable Droplet backups or copy dumps off the server.
6. **Test a restore** into a scratch database:
   ```bash
   sudo mysql -e "CREATE DATABASE pyx_restore_test"
   sudo sh -c 'mysql pyx_restore_test < /var/backups/pyx/pyx-<date>.sql'
   sudo mysql -e "SELECT COUNT(*) FROM pyx_restore_test.white_cards"
   sudo mysql -e "DROP DATABASE pyx_restore_test"
   ```

**Acceptance test:** a person starting with a new Droplet and following only this guide reaches a passing verification checklist.

---

## Appendix A: Timer Reference

| Timer | Base | Per-card Addition | Warning Before Expiry |
|---|---|---|---|
| Play timer | 45 s | +15 s per PICK count | 10 s |
| Judge timer | 40 s | +7 s per card played in round (all players × pick) | 10 s |
| Round intermission | 8 s | — | — |

Play and judge timers are multiplied by the `timerMultiplier` factor. `"Unlimited"` disables auto-skip. The round intermission is always 8 s.

## Appendix B: Tech Stack

| Layer | Choice | Notes |
|---|---|---|
| OS | Ubuntu 26.04 LTS | Ships PHP 8.4; available as a DigitalOcean image |
| Web server | Apache 2.4 (`mpm_event`) | `mod_proxy_http` handles the WebSocket upgrade |
| Language | PHP 8.4 (min 8.4) | Distribution packages, PHP-FPM + CLI |
| Real-time | `workerman/workerman` ^5.2 | Pure PHP; needs `pcntl` and `posix` |
| Configuration | `vlucas/phpdotenv` ^5.6 | |
| Database | MySQL 8.4 via PDO `pdo_mysql` | DigitalOcean Managed MySQL, or on the Droplet |
| HTTP client | cURL extension | Custom deck fetch only |
| Frontend | Vanilla JS + Bootstrap 5.3 | No build step |
| Process manager | systemd | Auto-start and restart |
| TLS | Certbot (Let's Encrypt) | |
| Tests | PHPUnit (dev only) | Game rules, state transitions, validation, IP handling |

Not required: Node.js, Docker, Redis, Swoole, or any PECL extension. The optional `event` extension is only needed if connections approach the default event loop's limit of about 1024.

### `composer.json`

```json
{
  "require": {
    "php": ">=8.4",
    "ext-curl": "*",
    "ext-json": "*",
    "ext-mbstring": "*",
    "ext-pcntl": "*",
    "ext-pdo_mysql": "*",
    "ext-posix": "*",
    "workerman/workerman": "^5.2",
    "vlucas/phpdotenv": "^5.6"
  },
  "require-dev": {
    "phpunit/phpunit": "^12.0"
  },
  "autoload": {
    "psr-4": { "Pyx\\": "src/" }
  }
}
```

Commit `composer.lock`.

### Local Development

```bash
composer install
php bin/migrate.php                       # needs a local MySQL 8.4 database
php bin/server.php start                  # terminal 1: WebSocket daemon
php -S localhost:8000 -t public           # terminal 2: pages and API
```

Create the local database and accounts as in Option B of [Database Setup](#database-setup-on-digitalocean). Set `APP_ENV=development`, `APP_URL=http://localhost:8000`, and `WS_URL=ws://localhost:8080/ws`. Clean routes need a small router script for PHP's built-in server. Workerman's `pcntl`/`posix` requirement means Windows developers should use WSL.

## Appendix C: Server Reference Files

Starting points to include in the repository; test them on a clean Droplet and correct as needed.

### `bin/server.php`

```php
<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Pyx\Server\GameServer;
use Pyx\Support\Config;
use Workerman\Connection\TcpConnection;
use Workerman\Protocols\Http\Request;
use Workerman\Worker;

$root   = dirname(__DIR__);
$config = Config::load($root);

Worker::$pidFile    = "$root/storage/run/pyx.pid";
Worker::$statusFile = "$root/storage/run/pyx.status";
Worker::$logFile    = "$root/storage/logs/workerman.log";

$worker = new Worker('websocket://' . $config->wsListen);
$worker->count = 1; // MUST remain 1: all state lives in this process

$server = new GameServer($config);

$worker->onWorkerStart = fn () => $server->boot(); // load cards (retry on failure), start timers
$worker->onConnect = function (TcpConnection $connection) use ($server): void {
    $connection->maxPackageSize = 16 * 1024;
    $connection->onWebSocketConnect =
        function (TcpConnection $c, Request $request) use ($server): void {
            // Check path, Origin, cookie signature, client IP, bans, MAX_USERS
            $server->handshake($c, $request);
        };
};
$worker->onMessage = fn (TcpConnection $c, string $raw) => $server->message($c, $raw);
$worker->onClose   = fn (TcpConnection $c) => $server->disconnected($c);

Worker::runAll();
```

### `deploy/pyx.service` → `/etc/systemd/system/pyx.service`

```ini
[Unit]
Description=PYX game server
After=network-online.target mysql.service
Wants=network-online.target

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/var/www/pyx
ExecStart=/usr/bin/php /var/www/pyx/bin/server.php start
ExecStop=/usr/bin/php /var/www/pyx/bin/server.php stop
Restart=always
RestartSec=5
LimitNOFILE=65535
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict
ReadWritePaths=/var/www/pyx/storage

[Install]
WantedBy=multi-user.target
```

### `deploy/apache-pyx.conf` → `/etc/apache2/sites-available/pyx.conf`

```apache
<VirtualHost *:80>
    ServerName play.bitultorah.com
    DocumentRoot /var/www/pyx/public

    <Directory /var/www/pyx/public>
        Options -Indexes +FollowSymLinks
        AllowOverride None
        Require all granted
        DirectoryIndex index.php
    </Directory>

    RewriteEngine On
    RewriteRule ^/game/[0-9]+/?$ /game.php [PT,L]
    RewriteRule ^/(cardsets|admin|viewcards)/?$ /$1.php [PT,L]
    RewriteRule ^/stats/?$ /admin.php [PT,L]

    ProxyRequests Off
    ProxyPass        "/ws" "http://127.0.0.1:8080/ws" upgrade=websocket timeout=120
    ProxyPassReverse "/ws" "http://127.0.0.1:8080/ws"

    Header always set X-Content-Type-Options "nosniff"
    Header always set Referrer-Policy "same-origin"

    ErrorLog  ${APACHE_LOG_DIR}/pyx-error.log
    CustomLog ${APACHE_LOG_DIR}/pyx-access.log combined
</VirtualHost>
```

Enable with `sudo a2ensite pyx && sudo a2dissite 000-default`.

### `deploy/mpm-pyx.conf` → `/etc/apache2/conf-available/mpm-pyx.conf`

Each open WebSocket occupies Apache capacity, so `MaxRequestWorkers` must comfortably exceed `MAX_USERS` plus normal page traffic.

```apache
<IfModule mpm_event_module>
    ServerLimit          16
    ThreadsPerChild      25
    MaxRequestWorkers   400
</IfModule>
```

Enable with `sudo a2enconf mpm-pyx && sudo systemctl restart apache2`.
<?php
declare(strict_types=1);

$page = [
    "name" => "lobby",
    "active" => "lobby",
    "titleKey" => "lobbyTitle",
    "title" => "Lobby · Pretty Horrible People",
    "registrationModal" => false,
];
require dirname(__DIR__) . "/views/components/head.php";
require dirname(__DIR__) . "/views/components/navigation.php";
?>

  <main id="main" class="container-fluid app-shell py-4">
    <div id="app-error"></div>
    <section id="registration-panel" class="app-panel p-4 mb-4 mx-auto" style="max-width: 36rem" hidden>
      <h1 class="h3 page-heading" data-i18n="joinLobby">Join the lobby</h1>
      <p class="text-body-secondary" data-i18n="joinLobbyDescription">Choose a nickname to play. Your session is remembered on this browser.</p>
      <form data-register-form>
        <div data-register-alert></div>
        <?php require dirname(__DIR__) .
            "/views/components/registration-fields.php"; ?>
        <button class="btn btn-primary" type="submit" data-realtime-control data-i18n="enterLobby">Enter lobby</button>
      </form>
    </section>

    <div data-requires-registration hidden>
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h1 class="h2 page-heading mb-1" data-i18n="gameLobby">Game lobby</h1>
          <p class="text-body-secondary mb-0" id="game-count">0 games available</p>
        </div>
        <div class="d-flex gap-2">
          <button class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" type="button" id="refresh-games"><?= getIcon(
              "arrows-rotate",
          ) ?><span data-i18n="refresh">Refresh</span></button>
          <button class="btn btn-primary d-inline-flex align-items-center gap-2" type="button" data-bs-toggle="modal" data-bs-target="#create-game-modal" data-realtime-control><?= getIcon(
              "circle-plus",
          ) ?><span data-i18n="createGame">Create game</span></button>
        </div>
      </div>
      <div id="lobby-alert"></div>
      <div class="row g-4">
        <section class="col-xl-9" aria-labelledby="games-title">
          <div class="app-panel">
            <div class="d-flex justify-content-between align-items-center p-3 border-bottom">
              <h2 class="h5 mb-0" id="games-title" data-i18n="games">Games</h2>
              <button class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-2" type="button" data-bs-toggle="modal" data-bs-target="#users-modal" id="users-count"><?= getIcon(
                  "users",
              ) ?><span data-users-count-text>0 online</span></button>
            </div>
            <div class="table-scroll lobby-table-scroll" tabindex="0" role="region" aria-label="Available games table" data-i18n-aria="availableGamesTable">
              <table class="table table-hover align-middle mb-0 lobby-game-table">
                <caption class="visually-hidden" data-i18n="availableGames">Available games</caption>
                <thead class="table-light"><tr><th scope="col" data-i18n="id">ID</th><th scope="col" data-i18n="host">Host</th><th scope="col" data-i18n="status">Status</th><th scope="col" data-i18n="players">Players</th><th scope="col" data-i18n="spectators">Spectators</th><th scope="col" data-i18n="password">Password</th><th scope="col" data-i18n="cardSetsTable">Card sets</th><th scope="col"><span class="visually-hidden" data-i18n="actions">Actions</span></th></tr></thead>
                <tbody id="games-body"></tbody>
              </table>
            </div>
          </div>
        </section>
        <aside class="col-xl-3" aria-labelledby="global-chat-title" data-feature="global-chat">
          <div class="app-panel">
            <h2 class="h5 p-3 mb-0 border-bottom" id="global-chat-title" data-i18n="lobbyChat">Lobby chat</h2>
            <div class="chat-log" id="global-chat-log" role="log" aria-live="polite" aria-relevant="additions"></div>
            <form class="p-3 border-top" id="global-chat-form">
              <label class="visually-hidden" for="global-message" data-i18n="message">Message</label>
              <div class="input-group">
                <input class="form-control" id="global-message" name="message" maxlength="200" required autocomplete="off" placeholder="Message…" data-i18n-placeholder="message">
                <button class="btn btn-primary d-inline-flex align-items-center gap-2" type="submit"><?= getIcon(
                    "paper-plane",
                ) ?><span data-i18n="send">Send</span></button>
              </div>
              <?php require dirname(__DIR__) .
                  "/views/components/chat-reactions.php"; ?>
            </form>
          </div>
        </aside>
      </div>
    </div>
  </main>

  <div class="modal fade" id="create-game-modal" tabindex="-1" aria-labelledby="create-game-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header"><h2 class="modal-title fs-5" id="create-game-title" data-i18n="createGameTitle">Create game</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close" data-i18n-aria="close"></button></div>
        <div class="modal-body">
          <form id="create-game-form">
            <div id="create-game-alert"></div>
            <div class="row g-3">
              <div class="col-sm-6"><label class="form-label d-inline-flex align-items-center gap-2" for="player-limit"><?= getIcon(
                  "users",
              ) ?><span data-i18n="playerLimit">Player limit</span></label><input class="form-control" id="player-limit" name="playerLimit" type="number" min="3" max="20" value="10" required></div>
              <div class="col-sm-6"><label class="form-label d-inline-flex align-items-center gap-2" for="spectator-limit"><?= getIcon(
                  "eye",
              ) ?><span data-i18n="spectatorLimit">Spectator limit</span></label><input class="form-control" id="spectator-limit" name="spectatorLimit" type="number" min="0" max="20" value="10" required></div>
              <div class="col-sm-6"><label class="form-label d-inline-flex align-items-center gap-2" for="score-goal"><?= getIcon(
                  "trophy",
              ) ?><span data-i18n="scoreGoal">Score goal</span></label><input class="form-control" id="score-goal" name="scoreGoal" type="number" min="1" max="69" value="8" required></div>
              <div class="col-sm-6" data-feature="blank-cards">
                <div class="d-flex align-items-center gap-2 mb-2"><label class="form-label d-inline-flex align-items-center gap-2 mb-0" for="blank-cards"><?= getIcon(
                    "pen-field",
                ) ?><span data-i18n="blankCards">Blank cards</span></label><button class="setting-hint" type="button" aria-label="About blank cards" data-i18n-aria="blankCardsHintLabel" data-bs-toggle="tooltip" data-bs-placement="top" data-i18n-title="blankCardsHint" title="Let players submit custom written answers.">?</button></div>
                <input class="form-control" id="blank-cards" name="blanksInDeck" type="number" min="0" max="500" value="0" required>
              </div>
              <div class="col-sm-6">
                <div class="d-flex align-items-center gap-2 mb-2"><label class="form-label d-inline-flex align-items-center gap-2 mb-0" for="timer-multiplier"><?= getIcon(
                    "clock",
                ) ?><span data-i18n="timerMultiplier">Timer multiplier</span></label><button class="setting-hint" type="button" aria-label="About timer multiplier" data-i18n-aria="timerMultiplierHintLabel" data-bs-toggle="tooltip" data-bs-placement="top" data-i18n-title="timerMultiplierHint" title="1x means 60 seconds per round.">?</button></div>
                <select class="form-select" id="timer-multiplier" name="timerMultiplier"><option>0.25x</option><option>0.5x</option><option>0.75x</option><option selected>1x</option><option>1.25x</option><option>1.5x</option><option>1.75x</option><option>2x</option><option>2.5x</option><option>3x</option><option>4x</option><option>5x</option><option>10x</option><option data-i18n="unlimited">Unlimited</option></select>
              </div>
              <div class="col-sm-6">
                <div class="d-flex align-items-center gap-2 mb-2"><label class="form-label d-inline-flex align-items-center gap-2 mb-0" for="game-password"><?= getIcon(
                    "lock",
                ) ?><span data-i18n="password">Password</span></label><button class="setting-hint" type="button" aria-label="About game password" data-i18n-aria="passwordHintLabel" data-bs-toggle="tooltip" data-bs-placement="top" data-i18n-title="passwordHint" title="Leave blank to let anyone join.">?</button></div>
                <div class="input-group">
                  <input class="form-control" id="game-password" name="password" type="password" autocomplete="new-password" spellcheck="false">
                  <button class="btn btn-outline-secondary" type="button" data-password-toggle aria-controls="game-password" aria-pressed="false" aria-label="Show password" data-i18n-aria="showPassword">
                    <span data-password-show><?= getIcon("eye") ?></span>
                    <span data-password-hide hidden><?= getIcon(
                        "eye-slash",
                    ) ?></span>
                  </button>
                </div>
              </div>
              <div class="col-12">
                <div class="form-check form-switch">
                  <input class="form-check-input" id="allow-mid-game-join" name="allowMidGameJoin" type="checkbox" checked>
                  <label class="form-check-label" for="allow-mid-game-join" data-i18n="allowMidGameJoin">Allow players to join during the game</label>
                </div>
              </div>
            </div>
            <fieldset class="mt-4">
              <legend class="fs-6 d-flex align-items-center gap-2"><?= getIcon(
                  "cards-blank",
              ) ?><span data-i18n="cardSetsLegend">Card sets</span></legend>
              <label class="visually-hidden" for="deck-search" data-i18n="searchCardSets">Search card sets</label>
              <input class="form-control mb-2" type="search" id="deck-search" placeholder="Search card sets" data-i18n-placeholder="searchCardSets">
              <div class="list-group overflow-auto" id="deck-selector" style="max-height: 14rem"></div>
            </fieldset>
          </form>
          <div class="border-top pt-3 mt-4" data-feature="custom-decks">
            <details>
              <summary class="fw-semibold" data-i18n="addCustomCardSet">Add a custom card set</summary>
              <form class="mt-3" id="custom-deck-form">
                <div id="custom-deck-alert"></div>
                <?php $customDeckFieldPrefix = "custom-deck"; ?>
                <?php require dirname(__DIR__) .
                    "/views/components/custom-deck-fields.php"; ?>
                <button class="btn btn-outline-primary mt-3" type="submit" data-i18n="validateAndAdd">Validate custom deck</button>
              </form>
            </details>
          </div>
        </div>
        <div class="modal-footer"><button class="btn btn-secondary" type="button" data-bs-dismiss="modal" data-i18n="cancel">Cancel</button><button class="btn btn-primary d-inline-flex align-items-center gap-2" type="submit" form="create-game-form" data-realtime-control><?= getIcon(
            "circle-plus",
        ) ?><span data-i18n="createGame">Create game</span></button></div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="users-modal" tabindex="-1" aria-labelledby="users-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
      <div class="modal-header"><h2 class="modal-title fs-5" id="users-title" data-i18n="connectedUsers">Connected users</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close" data-i18n-aria="close"></button></div>
      <div class="modal-body"><ul class="list-group list-group-flush" id="users-list"></ul></div>
      <div class="modal-footer"><button class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" id="refresh-users" type="button"><?= getIcon(
          "arrows-rotate",
      ) ?><span data-i18n="refresh">Refresh</span></button></div>
    </div></div>
  </div>

  <div class="modal fade" id="join-password-modal" tabindex="-1" aria-labelledby="join-password-title" aria-hidden="true">
    <div class="modal-dialog"><form class="modal-content" id="join-password-form">
      <div class="modal-header"><h2 class="modal-title fs-5" id="join-password-title" data-i18n="joinPrivateGame">Join private game</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close" data-i18n-aria="close"></button></div>
      <div class="modal-body"><div id="join-password-alert"></div><input id="join-password-game" type="hidden"><label class="form-label" for="join-password" data-i18n="password">Game password</label><input class="form-control" id="join-password" name="password" type="password" required autocomplete="current-password"></div>
      <div class="modal-footer"><button class="btn btn-secondary" type="button" data-bs-dismiss="modal" data-i18n="cancel">Cancel</button><button class="btn btn-primary" type="submit" data-i18n="join">Join</button></div>
    </form></div>
  </div>

<?php require dirname(__DIR__) . "/views/components/footer.php"; ?>

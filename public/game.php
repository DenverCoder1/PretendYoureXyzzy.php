<?php
declare(strict_types=1);

$page = [
    "name" => "game",
    "titleKey" => "gamePageTitle",
    "title" => "Game · Pretty Horrible People",
    "registrationTitleKey" => "registerToContinue",
    "registrationTitle" => "Register to continue",
];
require dirname(__DIR__) . "/views/components/head.php";
require dirname(__DIR__) . "/views/components/navigation.php";
?>
  <main id="main" class="container-fluid app-shell game-shell py-4">
    <template id="winner-crown-icon"><?= getIcon("crown") ?></template>
    <div class="game-stage" id="game-stage">
      <div id="app-error"></div><div id="game-alert"></div>
      <header class="game-header d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div><p class="text-body-secondary mb-1"><span data-i18n="gameNumber">Game #</span><span id="game-id"></span> · <span data-i18n="hostedBy">Hosted by</span> <strong id="game-host"></strong></p><h1 class="h2 page-heading mb-0"><span id="round-label"></span></h1></div>
        <div class="game-header-actions d-flex flex-wrap align-items-center gap-2"><span class="badge text-bg-warning" id="round-timer" aria-live="polite"></span><button class="btn btn-outline-primary d-inline-flex align-items-center justify-content-center gap-2" id="game-panel-toggle" type="button" aria-controls="game-side-panel" aria-expanded="false"><?= getIcon(
            "comments",
        ) ?><span data-i18n="chatAndScores">Chat &amp; scores</span></button><div id="host-controls" hidden><button class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2" id="start-game" type="button" hidden><?= getIcon(
    "play",
) ?><span data-i18n="startGame">Start game</span></button><button class="btn btn-outline-danger d-inline-flex align-items-center justify-content-center gap-2" id="stop-game" type="button" hidden><?= getIcon(
    "stop",
) ?><span data-i18n="stopGame">Stop game</span></button></div><button class="btn btn-outline-danger d-inline-flex align-items-center justify-content-center gap-2" id="leave-game" type="button"><?= getIcon(
    "right-from-bracket",
) ?><span data-i18n="leaveGame">Leave game</span></button></div>
      </header>

      <div class="game-activity-banner mb-3" id="game-activity-banner" data-tone="waiting" role="status" aria-live="polite" aria-atomic="true">
        <strong id="game-activity" data-i18n="loadingGameStatus">Loading the game status…</strong>
      </div>
      <section class="game-play-area">
        <div class="row g-4">
          <div class="col-lg-4" id="prompt-section" hidden><div class="app-panel p-3"><h2 class="h5" data-i18n="prompt">Prompt</h2><div id="black-card-area"></div></div></div>
          <div class="col-lg-8">
            <section class="app-panel p-3 mb-4" id="played-section" hidden aria-labelledby="played-title"><h2 class="h5" id="played-title" data-i18n="playedAnswers">Played answers</h2><p class="judge-instruction mb-3" id="judge-instruction" data-i18n="judgeChoosePlayedAnswer" hidden>Choose an answer below to pick the winner.</p><div class="answer-grid" id="played-area"></div></section>
            <section class="app-panel p-3" id="hand-section" aria-labelledby="hand-title">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h2 class="h5 mb-0" id="hand-title" data-i18n="yourHand">Your hand</h2><small id="pick-instruction" class="text-body-secondary"></small></div>
              <div class="hand-grid" id="hand-area"></div>
              <div class="sticky-action pt-3"><button class="btn btn-lg btn-success" id="play-selected" type="button" data-i18n="playSelected" disabled>Play selected</button></div>
            </section>
          </div>
        </div>

        <section class="app-panel mt-4 p-3" id="game-options-section" hidden aria-labelledby="options-title">
          <h2 class="h5" id="options-title" data-i18n="gameOptions">Game options</h2>
          <p class="text-body-secondary mb-3" id="game-options-readonly-note" data-i18n="hostCanEditOptions" hidden>Only the host can change these options.</p>
          <div id="game-options-alert"></div>
          <form id="game-options-form" class="row g-3">
            <div class="col-sm-4"><label class="form-label d-inline-flex align-items-center gap-2" for="edit-player-limit"><?= getIcon(
                "users",
            ) ?><span data-i18n="playerLimit">Player limit</span></label><input class="form-control" id="edit-player-limit" name="playerLimit" type="number" min="3" max="20" required></div>
            <div class="col-sm-4"><label class="form-label d-inline-flex align-items-center gap-2" for="edit-spectator-limit"><?= getIcon(
                "eye",
            ) ?><span data-i18n="spectatorLimit">Spectator limit</span></label><input class="form-control" id="edit-spectator-limit" name="spectatorLimit" type="number" min="0" max="20" required></div>
            <div class="col-sm-4"><label class="form-label d-inline-flex align-items-center gap-2" for="edit-score-goal"><?= getIcon(
                "trophy",
            ) ?><span data-i18n="scoreGoal">Score goal</span></label><input class="form-control" id="edit-score-goal" name="scoreGoal" type="number" min="1" max="69" required></div>
            <div class="col-sm-4" data-feature="blank-cards">
              <div class="d-flex align-items-center gap-2 mb-2"><label class="form-label d-inline-flex align-items-center gap-2 mb-0" for="edit-blanks"><?= getIcon(
                  "pen-field",
              ) ?><span data-i18n="blankCards">Blank cards</span></label><button class="setting-hint" type="button" aria-label="About blank cards" data-i18n-aria="blankCardsHintLabel" data-bs-toggle="tooltip" data-bs-placement="top" data-i18n-title="blankCardsHint" title="Let players submit custom written answers.">?</button></div>
              <input class="form-control" id="edit-blanks" name="blanksInDeck" type="number" min="0" max="500" required>
            </div>
            <div class="col-sm-4">
              <div class="d-flex align-items-center gap-2 mb-2"><label class="form-label d-inline-flex align-items-center gap-2 mb-0" for="edit-timer"><?= getIcon(
                  "clock",
              ) ?><span data-i18n="timerMultiplier">Timer multiplier</span></label><button class="setting-hint" type="button" aria-label="About timer multiplier" data-i18n-aria="timerMultiplierHintLabel" data-bs-toggle="tooltip" data-bs-placement="top" data-i18n-title="timerMultiplierHint" title="1x means 60 seconds per round.">?</button></div>
              <select class="form-select" id="edit-timer" name="timerMultiplier"><option>0.25x</option><option>0.5x</option><option>0.75x</option><option>1x</option><option>1.25x</option><option>1.5x</option><option>1.75x</option><option>2x</option><option>2.5x</option><option>3x</option><option>4x</option><option>5x</option><option>10x</option><option data-i18n="unlimited">Unlimited</option></select>
            </div>
            <div class="col-sm-4">
              <div class="d-flex align-items-center gap-2 mb-2"><label class="form-label d-inline-flex align-items-center gap-2 mb-0" for="edit-password"><?= getIcon(
                  "lock",
              ) ?><span data-i18n="password">Password</span></label><button class="setting-hint" type="button" aria-label="About game password" data-i18n-aria="passwordHintLabel" data-bs-toggle="tooltip" data-bs-placement="top" data-i18n-title="passwordHint" title="Leave blank to let anyone join.">?</button></div>
              <div class="input-group">
                <input class="form-control" id="edit-password" name="password" type="password" autocomplete="new-password" spellcheck="false">
                <button class="btn btn-outline-secondary" type="button" data-password-toggle aria-controls="edit-password" aria-pressed="false" aria-label="Show password" data-i18n-aria="showPassword">
                  <span data-password-show><?= getIcon("eye") ?></span>
                  <span data-password-hide hidden><?= getIcon(
                      "eye-slash",
                  ) ?></span>
                </button>
              </div>
            </div>
            <div class="col-12">
              <div class="form-check form-switch">
                <input class="form-check-input" id="edit-allow-mid-game-join" name="allowMidGameJoin" type="checkbox">
                <label class="form-check-label" for="edit-allow-mid-game-join" data-i18n="allowMidGameJoin">Allow players to join during the game</label>
              </div>
            </div>
          </form>
        </section>

        <section class="app-panel mt-4 p-3" id="deck-management" hidden aria-labelledby="decks-title">
          <h2 class="h5 d-flex align-items-center gap-2" id="decks-title"><?= getIcon(
              "cards-blank",
          ) ?><span data-i18n="gameCardSets">Game card sets</span></h2><p class="text-body-secondary" id="game-decks-readonly-note" data-i18n="hostCanEditCardSets" hidden>Only the host can add or remove card sets.</p><div id="deck-alert"></div>
          <ul class="list-group mb-3" id="game-decks"></ul>
          <div id="deck-management-controls">
            <label class="form-label" for="add-core-deck" data-i18n="coreCardSet">Core card set</label>
            <form class="input-group" id="add-deck-form">
              <select class="form-select" id="add-core-deck" name="deckId" required>
                <option value="" disabled selected data-i18n="selectCoreCardSet">Select a core card set</option>
              </select>
              <button class="btn btn-outline-primary" type="submit" data-i18n="addSet">Add set</button>
            </form>
            <details class="mt-3" data-feature="custom-decks"><summary class="fw-semibold" data-i18n="addCustomCardSet">Add custom card set</summary>
              <form class="mt-3" id="add-custom-deck-form">
                <?php $customDeckFieldPrefix = "game-deck"; ?>
                <?php require dirname(__DIR__) .
                    "/views/components/custom-deck-fields.php"; ?>
                <button class="btn btn-outline-primary mt-3" type="submit" data-i18n="validateAndAdd">Validate and add</button>
              </form>
            </details>
          </div>
        </section>
      </section>
    </div>

    <aside class="game-side-panel" id="game-side-panel" aria-labelledby="game-panel-title" hidden>
      <header class="game-side-panel-header">
        <div class="d-flex align-items-center justify-content-between gap-3">
          <h2 class="h5 mb-0" id="game-panel-title" data-i18n="gamePanel">Game panel</h2>
          <button class="btn btn-sm btn-outline-secondary" id="game-panel-close" type="button" data-i18n="close">Close</button>
        </div>
        <div class="game-activity-banner game-panel-activity" id="game-panel-activity-banner" data-tone="waiting" role="status" aria-atomic="true">
          <strong id="game-panel-activity" data-i18n="loadingGameStatus">Loading the game status…</strong>
        </div>
      </header>
      <div class="game-side-panel-body">
        <section class="app-panel mb-4" aria-labelledby="scores-title">
          <h2 class="h5 p-3 mb-0 border-bottom" id="scores-title" data-i18n="scoreboard">Scoreboard</h2>
          <div class="table-scroll" tabindex="0" role="region" aria-label="Player scores table" data-i18n-aria="playerScoresTable"><table class="table table-sm align-middle mb-0"><caption class="visually-hidden" data-i18n="playersAndScores">Players and scores</caption><thead><tr><th scope="col" data-i18n="player">Player</th><th scope="col" data-i18n="score">Score</th><th scope="col" data-i18n="status">Status</th></tr></thead><tbody id="score-body"></tbody></table></div>
          <details class="p-3 border-top"><summary><span data-i18n="spectatorLabel">Spectators</span> (<span id="spectator-count">0</span>)</summary><ul class="list-inline mt-2 mb-0" id="spectator-list"></ul></details>
        </section>
        <section class="app-panel" aria-labelledby="game-chat-title" data-feature="game-chat">
          <h2 class="h5 p-3 mb-0 border-bottom" id="game-chat-title" data-i18n="gameChat">Game chat</h2>
          <div class="chat-log" id="game-chat-log" role="log" aria-live="polite"></div>
          <form class="p-3 border-top" id="game-chat-form">
            <label class="visually-hidden" for="game-message" data-i18n="message">Message</label>
            <div class="input-group"><input class="form-control" id="game-message" name="message" maxlength="200" required autocomplete="off"><button class="btn btn-primary d-inline-flex align-items-center gap-2" type="submit"><?= getIcon(
                "paper-plane",
            ) ?><span data-i18n="send">Send</span></button></div>
            <?php require dirname(__DIR__) .
                "/views/components/chat-reactions.php"; ?>
          </form>
        </section>
      </div>
    </aside>
  </main>

  <div class="modal fade" id="blank-card-modal" tabindex="-1" aria-labelledby="blank-card-title" aria-hidden="true">
    <div class="modal-dialog"><form class="modal-content" id="blank-card-form">
      <div class="modal-header"><h2 class="modal-title fs-5" id="blank-card-title" data-i18n="writeYourAnswer">Write your answer</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close" data-i18n-aria="close"></button></div>
      <div class="modal-body"><input type="hidden" id="blank-card-id" name="cardId"><label class="form-label" for="blank-card-text" data-i18n="cardText">Card text</label><input class="form-control" id="blank-card-text" name="cardText" minlength="1" maxlength="200" required autocomplete="off"></div>
      <div class="modal-footer"><button class="btn btn-primary" type="submit" data-i18n="play">Play</button></div>
    </form></div>
  </div>

<?php require dirname(__DIR__) . "/views/components/footer.php"; ?>

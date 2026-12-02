<?php

declare(strict_types=1);

$fieldPrefix = htmlspecialchars(
    (string) $customDeckFieldPrefix,
    ENT_QUOTES,
    "UTF-8",
);
?>
<div class="mb-3" data-feature="preset-decks" hidden>
    <label class="form-label" for="<?= $fieldPrefix ?>-preset" data-i18n="presetCardSet">Preset card set</label>
    <div class="input-group">
        <select class="form-select" id="<?= $fieldPrefix ?>-preset" name="presetDeck" data-preset-deck-select>
            <option value="" data-i18n="selectPresetCardSet">Select a preset card set</option>
        </select>
        <button class="btn btn-outline-primary" type="button" data-preset-deck-load data-i18n="loadPreset">Load preset</button>
    </div>
</div>
<div data-deck-source-tabs>
    <ul class="nav nav-tabs flex-nowrap overflow-x-auto mb-3" role="tablist" aria-label="Custom deck source" data-i18n-aria="customDeckSource">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="<?= $fieldPrefix ?>-crcast-tab" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#<?= $fieldPrefix ?>-crcast-panel" data-deck-source-tab="crcast" aria-controls="<?= $fieldPrefix ?>-crcast-panel" aria-selected="true" tabindex="0" data-i18n="crcastCodeTab">CrCast</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="<?= $fieldPrefix ?>-manydecks-tab" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#<?= $fieldPrefix ?>-manydecks-panel" data-deck-source-tab="manydecks" aria-controls="<?= $fieldPrefix ?>-manydecks-panel" aria-selected="false" tabindex="-1" data-i18n="manyDecksCodeTab">ManyDecks</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="<?= $fieldPrefix ?>-url-tab" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#<?= $fieldPrefix ?>-url-panel" data-deck-source-tab="url" data-feature="custom-deck-url" aria-controls="<?= $fieldPrefix ?>-url-panel" aria-selected="false" tabindex="-1" data-i18n="deckJsonUrlTab">JSON URL</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="<?= $fieldPrefix ?>-json-tab" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#<?= $fieldPrefix ?>-json-panel" data-deck-source-tab="json" data-feature="custom-deck-json" aria-controls="<?= $fieldPrefix ?>-json-panel" aria-selected="false" tabindex="-1" data-i18n="pasteDeckJsonTab">Paste JSON</button>
        </li>
    </ul>
    <div class="tab-content">
        <div class="tab-pane fade show active" id="<?= $fieldPrefix ?>-crcast-panel" role="tabpanel" aria-labelledby="<?= $fieldPrefix ?>-crcast-tab" data-deck-source="crcast">
            <label class="form-label" for="<?= $fieldPrefix ?>-crcast-code">
                <span data-i18n="crcastCode">CrCast code</span>
                (<a href="https://cast.clrtd.com/" target="_blank" rel="noopener noreferrer">cast.clrtd.com</a>)
            </label>
            <input class="form-control" id="<?= $fieldPrefix ?>-crcast-code" name="code" type="text" maxlength="20" pattern="[A-Za-z0-9]{1,20}" placeholder="KWRQ0" autocapitalize="characters" autocorrect="off" spellcheck="false">
        </div>
        <div class="tab-pane fade" id="<?= $fieldPrefix ?>-manydecks-panel" role="tabpanel" aria-labelledby="<?= $fieldPrefix ?>-manydecks-tab" data-deck-source="manydecks">
            <label class="form-label" for="<?= $fieldPrefix ?>-manydecks-code">
                <span data-i18n="manyDecksCode">ManyDecks code</span>
                (<a href="https://decks.rereadgames.com/" target="_blank" rel="noopener noreferrer">decks.rereadgames.com</a>)
            </label>
            <input class="form-control" id="<?= $fieldPrefix ?>-manydecks-code" name="code" type="text" maxlength="20" pattern="[A-Za-z0-9]{1,20}" placeholder="GR45Z" autocapitalize="characters" autocorrect="off" spellcheck="false">
        </div>
        <div class="tab-pane fade" id="<?= $fieldPrefix ?>-url-panel" role="tabpanel" aria-labelledby="<?= $fieldPrefix ?>-url-tab" data-deck-source="url" data-feature="custom-deck-url">
            <label class="form-label" for="<?= $fieldPrefix ?>-url" data-i18n="deckJsonUrl">Deck JSON URL</label>
            <input class="form-control" id="<?= $fieldPrefix ?>-url" name="url" type="url" placeholder="https://api.crcast.cc/v1/cc/decks/KWRQ0/cards">
        </div>
        <div class="tab-pane fade" id="<?= $fieldPrefix ?>-json-panel" role="tabpanel" aria-labelledby="<?= $fieldPrefix ?>-json-tab" data-deck-source="json" data-feature="custom-deck-json">
            <label class="form-label" for="<?= $fieldPrefix ?>-json" data-i18n="pasteDeckJson">Paste deck JSON</label>
            <textarea class="form-control font-monospace" id="<?= $fieldPrefix ?>-json" name="json" rows="4" spellcheck="false"></textarea>
        </div>
    </div>
</div>
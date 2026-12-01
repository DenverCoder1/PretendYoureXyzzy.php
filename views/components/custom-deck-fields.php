<?php
declare(strict_types=1);

$fieldPrefix = htmlspecialchars((string) $customDeckFieldPrefix, ENT_QUOTES, 'UTF-8');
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
                <div class="mb-3" data-feature="custom-deck-url">
                  <label class="form-label" for="<?= $fieldPrefix ?>-url" data-i18n="deckJsonUrl">Deck JSON URL</label>
                  <input class="form-control" id="<?= $fieldPrefix ?>-url" name="url" type="url" placeholder="https://…">
                </div>
                <div class="mb-3" data-feature="custom-deck-json">
                  <label class="form-label" for="<?= $fieldPrefix ?>-json" data-i18n="pasteDeckJson">Or paste deck JSON</label>
                  <textarea class="form-control font-monospace" id="<?= $fieldPrefix ?>-json" name="json" rows="4" spellcheck="false"></textarea>
                </div>

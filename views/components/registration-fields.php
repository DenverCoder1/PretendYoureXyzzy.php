          <div class="mb-3">
            <label for="nickname" class="form-label" data-i18n="nickname">Nickname</label>
            <input class="form-control" id="nickname" name="nickname" required minlength="3" maxlength="30" pattern="[\p{L}_][\p{L}0-9_]{2,29}" autocomplete="nickname" aria-describedby="nickname-help">
            <div class="form-text" id="nickname-help" data-i18n="nicknameHelp">3–30 letters, digits, or underscores. Do not start with a digit.</div>
          </div>
          <div class="mb-3" data-feature="id-code">
            <label for="id-code" class="form-label" data-i18n="identificationCodeOptional">Identification code (optional)</label>
            <input class="form-control" id="id-code" name="idCode" minlength="8" maxlength="100" autocomplete="off" autocapitalize="none" spellcheck="false">
          </div>

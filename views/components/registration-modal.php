  <div class="modal fade" id="registration-modal" tabindex="-1" aria-labelledby="registration-title" aria-hidden="true">
    <div class="modal-dialog">
      <form class="modal-content" data-register-form>
        <div class="modal-header">
          <h2 class="modal-title fs-5" id="registration-title" data-i18n="<?= htmlspecialchars(
              (string) ($page["registrationTitleKey"] ?? "register"),
              ENT_QUOTES,
              "UTF-8",
          ) ?>"><?= htmlspecialchars(
    (string) ($page["registrationTitle"] ?? "Register"),
    ENT_QUOTES,
    "UTF-8",
) ?></h2>
        </div>
        <div class="modal-body">
          <div data-register-alert></div>
          <?php require __DIR__ . "/registration-fields.php"; ?>
        </div>
        <div class="modal-footer">
          <button class="btn btn-primary" type="submit" data-realtime-control data-i18n="continue">Continue</button>
        </div>
      </form>
    </div>
  </div>

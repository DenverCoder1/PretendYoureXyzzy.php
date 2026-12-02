<?php
declare(strict_types=1);

if (($page["registrationModal"] ?? true) === true) {
    require __DIR__ . "/registration-modal.php";
}
require __DIR__ . "/session-replaced-dialog.php";
?>
  <div class="toast-container position-fixed bottom-0 end-0 p-3" id="toast-host"></div>
  <div class="visually-hidden" id="live-region" aria-live="polite" aria-atomic="true"></div>
  <script src="<?= htmlspecialchars(
      pyxAssetUrl("/assets/vendor/bootstrap/bootstrap.bundle.min.js"),
      ENT_QUOTES,
      "UTF-8",
  ) ?>"></script>
  <script type="module" src="<?= htmlspecialchars(
      pyxAssetUrl("/assets/js/app.js"),
      ENT_QUOTES,
      "UTF-8",
  ) ?>"></script>
</body>
</html>

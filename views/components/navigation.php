<?php
declare(strict_types=1);

require_once __DIR__ . "/icons.php";

$activePage = (string) ($page["active"] ?? ($page["name"] ?? ""));
$links = [
    "lobby" => ["href" => "/", "i18n" => "lobby", "label" => "Lobby"],
    "cardsets" => [
        "href" => "/cardsets",
        "i18n" => "cardSets",
        "label" => "Card Sets",
    ],
    "admin" => ["href" => "/admin", "i18n" => "admin", "label" => "Admin"],
];
$locales = [
    "en" => "English",
    "he" => "עברית",
];
?>
  <a class="skip-link btn btn-light" href="#main" data-i18n="skipToContent">Skip to content</a>
  <header>
    <nav class="navbar navbar-expand-lg bg-dark navbar-dark border-bottom border-secondary" aria-label="Primary" data-i18n-aria="primaryNavigation">
      <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="/" data-i18n="brand"></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#site-nav" aria-controls="site-nav" aria-expanded="false" aria-label="Toggle navigation" data-i18n-aria="toggleNavigation">
          <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="site-nav">
          <ul class="navbar-nav me-auto">
            <?php foreach ($links as $name => $link): ?>
              <?php $isActive = $activePage === $name; ?>
              <li class="nav-item">
                <a class="nav-link<?= $isActive
                    ? " active"
                    : "" ?>" href="<?= $link["href"] ?>"<?= $isActive
    ? ' aria-current="page"'
    : "" ?> data-i18n="<?= $link["i18n"] ?>"><?= $link["label"] ?></a>
              </li>
            <?php endforeach; ?>
            <li class="nav-item" data-cta-container hidden>
              <a class="btn btn-sm btn-outline-light navbar-cta" target="_blank" data-cta>
                <span data-cta-text></span>
                <?= getIcon("arrow-up-right-from-square") ?>
              </a>
            </li>
          </ul>
          <div class="navbar-actions d-flex flex-wrap align-items-center gap-2 text-light small">
            <span class="connection-indicator" data-connection-indicator aria-hidden="true"></span>
            <span data-connection-label data-i18n="connecting">Connecting…</span>
            <span class="badge text-bg-light text-dark d-inline-flex align-items-center gap-2 fw-semibold" data-nickname-badge hidden aria-hidden="true">
              <?= getIcon("user") ?>
              <span data-nickname></span>
            </span>
            <div class="locale-selector">
              <label class="visually-hidden" for="site-locale" data-i18n="languageLabel">Language</label>
              <button class="btn btn-sm p-1 border-0" type="button" data-logout hidden id="registered-nav" aria-label="Log out" data-i18n-aria="logOut"><?= getIcon(
                  "right-from-bracket",
                  "1.25em",
              ) ?></button>
              <select class="form-select form-select-sm locale-select" id="site-locale" name="lang" data-locale-select>
                <?php foreach ($locales as $locale => $label): ?>
                  <option value="<?= $locale ?>" lang="<?= $locale ?>"<?= $locale ===
($documentLocale ?? "en")
    ? " selected"
    : "" ?>><?= $label ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>
      </div>
    </nav>
  </header>

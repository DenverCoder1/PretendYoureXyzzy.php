<?php
declare(strict_types=1);

$activePage = (string) ($page['active'] ?? $page['name'] ?? '');
$links = [
    'lobby' => ['href' => '/', 'i18n' => 'lobby', 'label' => 'Lobby'],
    'cardsets' => ['href' => '/cardsets', 'i18n' => 'cardSets', 'label' => 'Card Sets'],
    'admin' => ['href' => '/admin', 'i18n' => 'admin', 'label' => 'Admin'],
];
$locales = [
    'en' => 'English',
    'he' => 'עברית',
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
                <a class="nav-link<?= $isActive ? ' active' : '' ?>" href="<?= $link['href'] ?>"<?= $isActive ? ' aria-current="page"' : '' ?> data-i18n="<?= $link['i18n'] ?>"><?= $link['label'] ?></a>
              </li>
            <?php endforeach; ?>
            <li class="nav-item" data-cta-container hidden>
              <a class="btn btn-sm btn-outline-light navbar-cta" target="_blank" data-cta>
                <span data-cta-text></span>
                <svg class="navbar-cta-icon" viewBox="0 0 16 16" aria-hidden="true">
                  <path d="M9 2h5v5M14 2 7 9M6 3H3a1 1 0 0 0-1 1v9a1 1 0 0 0 1 1h9a1 1 0 0 0 1-1v-3"/>
                </svg>
              </a>
            </li>
          </ul>
          <div class="d-flex flex-wrap align-items-center gap-2 text-light small">
            <span class="connection-indicator" data-connection-indicator aria-hidden="true"></span>
            <span data-connection-label data-i18n="connecting">Connecting…</span>
            <span data-nickname class="fw-semibold"></span>
            <div class="locale-selector">
              <label class="visually-hidden" for="site-locale" data-i18n="languageLabel">Language</label>
              <select class="form-select form-select-sm locale-select" id="site-locale" name="lang" data-locale-select>
                <?php foreach ($locales as $locale => $label): ?>
                  <option value="<?= $locale ?>" lang="<?= $locale ?>"<?= $locale === ($documentLocale ?? 'en') ? ' selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <button class="btn btn-sm btn-outline-light" type="button" data-logout hidden id="registered-nav" data-i18n="logOut">Log out</button>
          </div>
        </div>
      </div>
    </nav>
  </header>

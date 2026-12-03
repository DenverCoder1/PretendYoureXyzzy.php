<?php
declare(strict_types=1);

$page = [
    "name" => "cardsets",
    "active" => "cardsets",
    "titleKey" => "cardSetsTitle",
    "title" => "Card Sets · Pretty Horrible People",
];
require dirname(__DIR__) . "/views/components/head.php";
require dirname(__DIR__) . "/views/components/navigation.php";
?>
  <main class="container py-4" id="main">
    <div id="app-error"></div><div id="page-alert"></div>
    <div class="d-flex flex-wrap justify-content-between gap-3 mb-4"><div><h1 class="h2 page-heading" data-i18n="cardSetsPageTitle">Card sets</h1><p class="text-body-secondary mb-0" data-i18n="cardSetsDescription">Browse available built-in cards and deck sizes.</p></div><a class="btn btn-outline-primary align-self-start" href="/" data-i18n="openLobby">Open lobby</a></div>
    <label class="visually-hidden" for="cardset-search" data-i18n="searchCardSets">Search card sets</label><input class="form-control mb-4" id="cardset-search" type="search" placeholder="Search card sets" data-i18n-placeholder="searchCardSets" autocomplete="off">
    <section class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3" id="cardset-list" aria-label="Available card sets" data-i18n-aria="availableGames"></section>
  </main>
<?php require dirname(__DIR__) . "/views/components/footer.php"; ?>

<?php
declare(strict_types=1);

$page = [
    'name' => 'viewcards',
    'active' => 'cardsets',
    'titleKey' => 'viewCardsTitle',
    'title' => "Browse Cards · Pretend You're Xyzzy",
];
require dirname(__DIR__) . '/views/components/head.php';
require dirname(__DIR__) . '/views/components/navigation.php';
?>
  <main class="container py-4" id="main">
    <div id="app-error"></div><div id="page-alert"></div>
    <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4"><div><p class="text-body-secondary mb-1" data-i18n="cardBrowser">Card browser</p><h1 class="h2 page-heading mb-0" id="cards-title" data-i18n="cards">Cards</h1><div id="cards-watermark" class="mt-2"></div></div><div class="d-flex gap-2"><div><label class="visually-hidden" for="cards-kind" data-i18n="cardType">Card type</label><select class="form-select" id="cards-kind"><option value="white" data-i18n="whiteCards">White cards</option><option value="black" data-i18n="blackCards">Black cards</option></select></div><a class="btn btn-outline-secondary" href="/cardsets" data-i18n="backToCardSets">Back to card sets</a></div></header>
    <section class="card-grid mb-4" id="cards-list" aria-label="Cards"></section>
    <nav class="d-flex justify-content-between align-items-center" aria-label="Card pagination" data-i18n-aria="cardPagination"><button class="btn btn-outline-primary" id="cards-previous" type="button" data-i18n="previous">Previous</button><span id="cards-page" data-i18n="page">Page 1</span><button class="btn btn-outline-primary" id="cards-next" type="button" data-i18n="next">Next</button></nav>
  </main>
<?php require dirname(__DIR__) . '/views/components/footer.php'; ?>

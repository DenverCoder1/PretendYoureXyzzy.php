<?php
declare(strict_types=1);

$pageName = htmlspecialchars((string) ($page['name'] ?? ''), ENT_QUOTES, 'UTF-8');
$titleKey = htmlspecialchars((string) ($page['titleKey'] ?? ''), ENT_QUOTES, 'UTF-8');
$title = htmlspecialchars((string) ($page['title'] ?? "Pretend You're Xyzzy"), ENT_QUOTES, 'UTF-8');
$requestedLocale = strtolower(explode('-', (string) ($_GET['lang'] ?? ''), 2)[0]);
$documentLocale = in_array($requestedLocale, ['en', 'he'], true) ? $requestedLocale : 'en';
$documentDirection = $documentLocale === 'he' ? 'rtl' : 'ltr';
?>
<!doctype html>
<html lang="<?= $documentLocale ?>" dir="<?= $documentDirection ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title data-i18n="<?= $titleKey ?>"><?= $title ?></title>
  <link href="/assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
  <link href="/assets/css/app.css" rel="stylesheet">
</head>
<body data-page="<?= $pageName ?>">

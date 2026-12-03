<?php
declare(strict_types=1);

require_once __DIR__ . "/assets.php";

$pageName = htmlspecialchars(
    (string) ($page["name"] ?? ""),
    ENT_QUOTES,
    "UTF-8",
);
$titleKey = htmlspecialchars(
    (string) ($page["titleKey"] ?? ""),
    ENT_QUOTES,
    "UTF-8",
);
$title = htmlspecialchars(
    (string) ($page["title"] ?? "Pretty Horrible People"),
    ENT_QUOTES,
    "UTF-8",
);
$requestedLocale = strtolower(
    explode("-", (string) ($_GET["lang"] ?? ""), 2)[0],
);
$documentLocale = in_array($requestedLocale, ["en", "he"], true)
    ? $requestedLocale
    : "en";
$documentDirection = $documentLocale === "he" ? "rtl" : "ltr";
?>
<!doctype html>
<html lang="<?= $documentLocale ?>" dir="<?= $documentDirection ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title data-i18n="<?= $titleKey ?>"><?= $title ?></title>
  <link href="<?= htmlspecialchars(
      pyxAssetUrl("/assets/vendor/bootstrap/bootstrap.min.css"),
      ENT_QUOTES,
      "UTF-8",
  ) ?>" rel="stylesheet">
  <link href="<?= htmlspecialchars(
      pyxAssetUrl("/assets/css/app.css"),
      ENT_QUOTES,
      "UTF-8",
  ) ?>" rel="stylesheet">
  <script type="importmap"><?= json_encode(
      pyxJavascriptImportMap(),
      JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR,
  ) ?></script>
</head>
<body data-page="<?= $pageName ?>">

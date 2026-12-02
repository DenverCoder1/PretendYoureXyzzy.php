<?php
declare(strict_types=1);

function pyxAssetUrl(string $url, ?string $publicRoot = null): string
{
    $path = parse_url($url, PHP_URL_PATH);
    if (!is_string($path) || !str_starts_with($path, "/assets/")) {
        throw new InvalidArgumentException(
            "Asset URLs must be rooted below /assets/.",
        );
    }

    $publicRoot ??= dirname(__DIR__, 2) . "/public";
    $file = $publicRoot . $path;
    if (!is_file($file)) {
        throw new RuntimeException("Asset not found: {$path}");
    }

    $hash = hash_file("sha256", $file);
    if ($hash === false) {
        throw new RuntimeException("Unable to hash asset: {$path}");
    }

    return $url .
        (str_contains($url, "?") ? "&" : "?") .
        "v=" .
        substr($hash, 0, 12);
}

/** @return array{imports: array<string, string>} */
function pyxJavascriptImportMap(): array
{
    $imports = [];
    foreach (
        glob(dirname(__DIR__, 2) . "/public/assets/js/*.js") ?: []
        as $file
    ) {
        $name = basename($file, ".js");
        $imports["pyx/" . $name] = pyxAssetUrl("/assets/js/" . basename($file));
    }
    ksort($imports);

    return ["imports" => $imports];
}

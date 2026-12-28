<?php

declare(strict_types=1);

// Renders every HTML file in this folder: php examples/render.php

require __DIR__.'/../vendor/autoload.php';

use Papyrus\Papyrus;

foreach (glob(__DIR__.'/*.html') ?: [] as $file) {
    $start = microtime(true);
    $result = Papyrus::file($file)->created(new DateTimeImmutable('2026-12-28T00:00:00Z'))->render();
    $target = substr($file, 0, -4).'pdf';
    $result->save($target);
    printf("%s: %d page(s), %.2f s, %d KB\n", basename($target), $result->pageCount(), microtime(true) - $start, (int) (strlen($result->bytes()) / 1024));
    foreach ($result->warnings() as $warning) {
        echo "  $warning\n";
    }
}

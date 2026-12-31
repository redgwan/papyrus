<?php
// php same.php <tree> <documents tree>  : hash of the PDF of every sample document that has no ::first-letter
require $argv[1].'/vendor/autoload.php';
foreach (glob($argv[2].'/{examples,examples/*,tests/Visual/documents,tests/EndToEnd/fixtures,tools/*,tests/Wpt/*}/*.html', GLOB_BRACE) as $file) {
    if (str_contains((string) file_get_contents($file), 'first-letter')) continue;
    try { $h = md5(Papyrus\Papyrus::file($file)->created(new DateTimeImmutable('2026-01-01T00:00:00Z'))->render()->bytes()); }
    catch (Throwable $e) { $h = get_class($e); }
    echo substr($file, strlen($argv[2])), " $h\n";
}

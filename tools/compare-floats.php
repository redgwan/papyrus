<?php

declare(strict_types=1);

/*
 * Compares the pages of random documents with floats with those Chromium prints: every word must be
 * on the same page at the same place. A measuring tool, which no test needs:
 *
 *   php tools/compare-floats.php [--height=PX] [--features=blocks,clear] [--size=6] [--rtl] [--show=SEED] FROM COUNT
 *
 * The documents are those of FloatFuzzTest, and FROM is the first seed. It needs node with playwright,
 * pdftotext, and in PAPYRUS_CHROMIUM the path of a browser if playwright has none of its own.
 * It cannot print some lists, which may take ten seconds each.
 * docs/adr/0019-floats.md lists the differences that are known.
 */

use Papyrus\Papyrus;
use Papyrus\Tests\EndToEnd\PdfInspector;
use Papyrus\Tests\Unit\Layout\FloatDocuments;

require dirname(__DIR__).'/vendor/autoload.php';

$options = getopt('', ['height:', 'features:', 'size:', 'rtl', 'show:'], $rest);
$arguments = array_slice($_SERVER['argv'], $rest);
$text = static fn (string $name, string $default): string => is_string($options[$name] ?? null) ? $options[$name] : $default;
$from = (int) ($arguments[0] ?? 1);
$count = (int) ($arguments[1] ?? 100);
$height = (int) $text('height', '10000');
$features = $text('features', '') === '' ? FloatDocuments::ALL : explode(',', $text('features', ''));
$font = dirname(__DIR__).'/tests/Wpt/web-platform-tests/fonts/Ahem.ttf';
// The sheet is wide, as Chromium shrinks pages whose content runs over the side.
$style = FloatDocuments::STYLE."@page { size: 1000px {$height}px; margin: 0 } html { font-family: Ahem } body { margin: 0 400px }";
if (isset($options['rtl'])) {
    $style .= 'body { direction: rtl } ul { padding-left: 0; padding-right: 20px } td, th { text-align: right }';
}

/** @return array<string, string> page, x and y in pixels of every word; words broken in two count where they begin */
$places = static function (string $pdf): array {
    $places = [];
    foreach (PdfInspector::pages($pdf) as $page => ['words' => $words]) {
        foreach ($words as $word) {
            // Text and a float that touch are one word to pdftotext. Every letter is 7.5pt wide.
            preg_match_all('/[A-Z]\d\d/', $word['text'], $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$name, $offset]) {
                $places[$name] = sprintf('page %d at %d,%d', $page + 1, round($word['x0'] / 0.75 + 10 * $offset), round($word['y0'] / 0.75));
            }
        }
    }
    ksort($places);

    return $places;
};

$directory = sys_get_temp_dir().'/papyrus-floats-'.getmypid();
mkdir($directory);
$documents = [];
for ($seed = $from; $seed < $from + $count; $seed++) {
    // Chromium cuts off what we show, so the context is made without that.
    $documents[$seed] = str_replace('overflow:hidden', 'display:flow-root', (new FloatDocuments($seed, $features, (int) $text('size', '6')))->make()[0]);
    file_put_contents("$directory/$seed.html", "<!DOCTYPE html><meta charset=utf-8><style>@font-face { font-family: Ahem; src: url(file://$font) } $style</style>$documents[$seed]");
}
passthru('node '.escapeshellarg(__DIR__.'/compare-floats.js').' '.escapeshellarg($directory), $status);
$equal = $words = $wrong = $failed = 0;
$different = [];
foreach ($documents as $seed => $html) {
    $file = "$directory/$seed.html.pdf";
    if (is_file($file)) {
        $theirs = $places((string) file_get_contents($file));
        $ours = $places(Papyrus::html("<style>$style</style>$html")->font('Ahem', $font)->render()->bytes());
        $bad = array_filter($ours, static fn (string $place, string $word): bool => ($theirs[$word] ?? '') !== $place, ARRAY_FILTER_USE_BOTH);
        $bad += array_diff_key($theirs, $ours);
        $words += count($ours);
        $wrong += count($bad);
        $bad === [] ? $equal++ : $different[$seed] = [strlen($html), $bad, $theirs, $ours];
        unlink($file);
    } else {
        $failed++;
    }
    unlink("$directory/$seed.html");
}
rmdir($directory);

echo "$equal of $count documents equal; $wrong of $words words at another place; $failed not printed by Chromium\n";
uasort($different, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
foreach (array_slice($different, 0, 15, true) as $seed => [$length, $bad, $theirs, $ours]) {
    $word = array_key_first($bad);
    printf("%d (%d bytes): %d words, %s on %s, in Chromium on %s\n", $seed, $length, count($bad), $word, $ours[$word] ?? 'no page', $theirs[$word] ?? 'no page');
}
$seed = (int) $text('show', '-1');
if (isset($documents[$seed])) {
    echo $documents[$seed], "\n";
}
exit($status);

<?php

declare(strict_types=1);

/*
 * Compares the shaper with HarfBuzz on files written by tests/fixtures/shaping/generate.py --full:
 *
 *   php tools/compare-shaping.php FONT TEXTS.txt.gz [--old]
 *
 * --old hides the font's newer script tag, as the files named -old expect. Prints up to ten
 * differences; the exit status is 1 if there are any.
 */

use Papyrus\Text\Shaping\ShapedGlyph;
use Papyrus\Text\Shaping\Shaper;

require dirname(__DIR__).'/vendor/autoload.php';

if (count($argv) < 3) {
    exit("Usage: php tools/compare-shaping.php FONT TEXTS.txt.gz [--old]\n");
}
$font = (string) file_get_contents($argv[1]);
if (in_array('--old', $argv, true)) {
    $font = (string) preg_replace('/(dev|gur|gjr|ory|tml|tel|knd|mlm)2/', '$1!', $font);
}
$shaper = new Shaper($font);
$count = $different = 0;
$texts = gzopen($argv[2], 'r');
while ($texts !== false && ($line = gzgets($texts)) !== false) {
    [$text, $expected] = explode("\t", rtrim($line, "\n"));
    $shaped = implode(' ', array_map(
        static fn (ShapedGlyph $g): string => "$g->gid,$g->cluster,$g->advance,$g->xOffset,$g->yOffset",
        $shaper->shape($text),
    ));
    $count++;
    if ($shaped !== $expected && ++$different <= 10) {
        $codes = implode(' ', array_map(static fn (string $c): string => sprintf('%04X', (int) mb_ord($c)), mb_str_split($text)));
        echo "$text  $codes\n  expected $expected\n  got      $shaped\n";
    }
}
echo basename($argv[2]), ": $count texts, $different differ\n";
exit($different > 0 || $count === 0 ? 1 : 0);

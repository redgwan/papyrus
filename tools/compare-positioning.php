<?php

declare(strict_types=1);

/*
 * Compares the pages of small documents with positioned boxes and inline-blocks with those
 * Chromium prints: every word must be on the same page at the same place. A measuring tool, which
 * no test needs:
 *
 *   php tools/compare-positioning.php [--only=TEXT] [--show]
 *
 * --only takes the cases whose name holds TEXT, and --show prints each difference with its case.
 * It needs what tools/compare-floats.php needs, and uses its printing script.
 * docs/adr/0027-positioning-and-inline-block.md lists the differences that are known.
 */

use Papyrus\Papyrus;
use Papyrus\Tests\EndToEnd\PdfInspector;

require dirname(__DIR__).'/vendor/autoload.php';

$options = getopt('', ['only:', 'show']);
$font = dirname(__DIR__).'/tests/Wpt/web-platform-tests/fonts/Ahem.ttf';
$style = '@page { size: 600px 400px; margin: 20px } html { font: 10px/10px Ahem } body { margin: 0 } p { margin: 10px 0 }'
    .' table { border-spacing: 2px } td { padding: 1px } .r { position: relative } .a { position: absolute } .f { position: fixed }'
    .' .i { display: inline-block } .b { border: 2px solid; padding: 3px }';

/** Words A01, A02 and so on; each call starts where the last one stopped, so no word repeats. */
$next = 0;
$w = static function (int $count = 1) use (&$next): string {
    $words = [];
    for ($i = 0; $i < $count; $i++, $next++) {
        $words[] = chr(65 + intdiv($next, 100) % 26).sprintf('%02d', $next % 100);
    }

    return implode(' ', $words);
};
$cases = [];
$case = static function (string $name, \Closure $body) use (&$cases, &$next): void {
    $next = 0;
    $cases[$name] = $body();
};

// Absolute boxes on one page, against a containing block with borders, padding and margins
$block = static fn (string $inside, string $extra = ''): string => '<div class="r b" style="margin:15px 30px;width:400px;height:200px;'.$extra.'">'.$inside.'</div>';
$offsets = [
    'static' => '', 'top-left' => 'top:10px;left:20px', 'top-right' => 'top:0;right:0', 'bottom-left' => 'bottom:0;left:0',
    'bottom-right' => 'bottom:7px;right:13px', 'percent' => 'top:25%;left:10%', 'percent-back' => 'bottom:10%;right:25%',
    'negative' => 'top:-20px;left:-10px', 'stretch' => 'left:10px;right:20px;top:5px;bottom:8px', 'top-only' => 'top:40px', 'left-only' => 'left:40px',
    'centred' => 'left:0;right:0;top:0;bottom:0;margin:auto;width:100px;height:40px', 'auto-left' => 'left:10px;right:10px;width:100px;margin-left:auto',
    'over' => 'left:10px;right:10px;width:100px;margin:0 5px', 'margins' => 'top:10px;left:10px;margin:7px 9px',
    'percent-margin' => 'top:0;left:0;margin-left:10%;margin-top:5%', 'width-percent' => 'left:5px;width:50%',
    'height-percent' => 'top:5px;height:50%', 'min-max' => 'left:0;right:0;max-width:120px;min-height:60px',
    'border-box' => 'right:0;width:100px;padding:10px;box-sizing:border-box', 'inset' => 'inset:20px 30px',
];
foreach ($offsets as $name => $css) {
    $case("abs $name", static fn (): string => $block($w(3).'<div class="a b" style="'.$css.'">'.$w(2).'</div>'.$w(2)));
    $case("abs rtl $name", static fn (): string => $block($w(3).'<div class="a b" style="'.$css.'">'.$w(2).'</div>'.$w(2), 'direction:rtl'));
}
foreach (['', 'right:0', 'left:50px', 'left:50%', 'bottom:0'] as $css) {
    $case("abs shrink $css", static fn (): string => $block('<div class="a b" style="'.$css.'">'.$w(30).'</div>'));
    $case("abs short $css", static fn (): string => $block($w().'<div class="a b" style="'.$css.'">'.$w().'</div>'));
}
$case('abs in text', static fn (): string => $block($w(3).'<span class="a">'.$w().'</span> '.$w(3)));
$case('abs after break', static fn (): string => $block($w(3).'<br><span class="a">'.$w().'</span>'.$w()));
$case('abs block in text', static fn (): string => $block($w(3).'<div class="a">'.$w().'</div> '.$w(3)));
$case('abs at end', static fn (): string => $block($w(3).'<div class="a">'.$w().'</div>'));
$case('abs between blocks', static fn (): string => $block('<p>'.$w(2).'</p><div class="a">'.$w().'</div><p>'.$w(2).'</p>'));
$case('abs centred text', static fn (): string => $block('<div class="a">'.$w().'</div>', 'text-align:center'));
$case('abs inline centred', static fn (): string => $block('<span class="a">'.$w().'</span>', 'text-align:center'));
$case('abs page', static fn (): string => '<p>'.$w(4).'</p><div class="a" style="bottom:0;right:0">'.$w(2).'</div><div class="a" style="top:50%;left:50%">'.$w().'</div>');
$case('abs in static', static fn (): string => $block('<div style="margin:20px;padding:10px"><div class="a" style="top:0;left:0">'.$w().'</div>'.$w(2).'</div>'));
$case('abs nested', static fn (): string => $block('<div class="a b" style="top:20px;left:20px;width:200px;height:100px">'.$w().'<div class="a" style="bottom:0;right:0">'.$w().'</div></div>'));
$case('abs in inline', static fn (): string => '<p>'.$w(5).' <span class="r">'.$w(3).'<span class="a" style="top:20px;left:0">'.$w().'</span></span> '.$w(2).'</p>');
$case('abs in inline lines', static fn (): string => '<p style="width:200px">'.$w(3).' <span class="r">'.$w(6).'<span class="a" style="bottom:0;right:0">'.$w().'</span></span></p>');
$case('abs in transform', static fn (): string => '<div style="transform:translate(0,0);margin:30px;width:300px;height:80px"><div class="a" style="bottom:0;right:0">'.$w().'</div></div>');
$case('abs table', static fn (): string => $block('<table class="a" style="bottom:0;right:0"><tr><td>'.$w().'</td><td>'.$w().'</td></tr></table>'));
$case('abs table stretch', static fn (): string => $block('<table class="a" style="left:0;right:0;top:10px;width:100%"><tr><td>'.$w().'</td><td>'.$w().'</td></tr></table>'));
$case('abs in cell', static fn (): string => '<table><tr><td class="r" style="width:200px;height:80px">'.$w().'<div class="a" style="bottom:0;right:0">'.$w().'</div></td><td>'.$w().'</td></tr></table>');
$case('abs in cell middle', static fn (): string => '<table><tr><td style="width:200px;height:80px">'.$w().'<div class="a">'.$w().'</div></td><td style="height:100px">'.$w().'</td></tr></table>');
$case('abs in float', static fn (): string => '<div class="r" style="float:right;width:150px;height:60px"><div class="a" style="bottom:0;left:0">'.$w().'</div></div><p>'.$w(8).'</p>');
$case('abs float', static fn (): string => $block('<div class="a" style="float:right;left:10px;top:10px">'.$w().'</div>'.$w(3)));
$case('abs image', static fn (): string => $block('<img class="a" style="right:0;bottom:0;width:50px;height:30px" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=="><p>'.$w().'</p>'));
$case('abs pseudo', static fn (): string => '<style>.q::after { content: "'.$w().'"; position: absolute; right: 0; top: 0 }</style>'.$block('<span class="q">'.$w().'</span>'));
$case('abs list item', static fn (): string => '<ul><li class="r">'.$w(3).'<span class="a" style="right:0">'.$w().'</span></li></ul>');

// Relative
foreach (['top:5px', 'left:20px', 'bottom:5px', 'right:20px', 'top:5px;bottom:20px', 'left:5px;right:30px', 'top:10%', 'left:10%'] as $css) {
    $case("relative block $css", static fn (): string => '<div style="height:100px;width:300px"><p class="r" style="'.$css.'">'.$w(2).'</p><p>'.$w().'</p></div>');
    $case("relative inline $css", static fn (): string => '<p>'.$w(2).' <span class="r" style="'.$css.'">'.$w(2).'</span> '.$w().'</p>');
}
$case('relative rtl both', static fn (): string => '<div style="direction:rtl"><p class="r" style="left:5px;right:30px">'.$w(2).'</p></div>');
$case('relative nested inline', static fn (): string => '<p><span class="r" style="top:5px">'.$w().' <span class="r" style="left:7px">'.$w().'</span></span> '.$w().'</p>');
$case('relative row', static fn (): string => '<table><tr class="r" style="top:7px;left:9px"><td>'.$w().'</td></tr><tr><td>'.$w().'</td></tr></table>');
$case('relative row group', static fn (): string => '<table><tbody class="r" style="top:12px"><tr><td>'.$w().'</td></tr></tbody></table><p>'.$w().'</p>');
$case('relative cell', static fn (): string => '<table><tr><td class="r" style="left:30px">'.$w().'</td><td>'.$w().'</td></tr></table>');
$case('relative table', static fn (): string => '<table class="r" style="left:30px;top:3px"><tr><td>'.$w().'</td></tr></table>');
$case('relative float', static fn (): string => '<div class="r" style="float:left;top:8px;left:4px">'.$w().'</div><p>'.$w(4).'</p>');
$case('relative li', static fn (): string => '<ul><li class="r" style="left:15px">'.$w().'</li></ul>');

// Fixed
foreach (['top:0;left:0', 'bottom:0;right:0', 'top:50%;left:30px', 'left:100px', 'bottom:10px;left:0;right:0;text-align:center'] as $css) {
    $case("fixed $css", static fn (): string => '<div class="f" style="'.$css.'">'.$w().'</div>'.str_repeat('<p>'.$w(3).'</p>', 30));
}
$case('fixed later', static fn (): string => str_repeat('<p>'.$w(3).'</p>', 25).'<div class="f" style="bottom:0">'.$w().'</div>'.str_repeat('<p>'.$w(3).'</p>', 10));
$case('fixed static', static fn (): string => '<p>'.$w().'</p><div class="f">'.$w().'</div>'.str_repeat('<p>'.$w(3).'</p>', 25));

// Inline-block
foreach (['', 'vertical-align:top', 'vertical-align:middle', 'vertical-align:bottom', 'vertical-align:text-top', 'vertical-align:text-bottom', 'vertical-align:sub', 'vertical-align:super', 'vertical-align:5px', 'margin:7px 9px', 'width:60px', 'width:50%', 'overflow:hidden', 'height:50px', 'padding:8px;border:3px solid', 'line-height:20px'] as $css) {
    $case("ib $css", static fn (): string => '<p>'.$w(2).' <span class="i" style="'.$css.'">'.$w().'<br>'.$w().'</span> '.$w().' <span class="i" style="height:30px;width:40px">'.$w().'</span> '.$w().'</p><p>'.$w().'</p>');
}
$case('ib empty', static fn (): string => '<p>'.$w().' <span class="i" style="width:30px;height:30px"></span> '.$w().'</p>');
$case('ib empty block', static fn (): string => '<p>'.$w().' <span class="i" style="width:60px"><span style="display:block;height:20px"></span></span> '.$w().'</p>');
$case('ib blocks', static fn (): string => '<p>'.$w().' <span class="i"><p>'.$w().'</p><p>'.$w().'</p></span> '.$w().'</p>');
$case('ib wraps', static fn (): string => '<div style="width:150px">'.implode(' ', array_map(static fn (): string => '<span class="i b">'.$w().'</span>', range(1, 9))).'</div>');
$case('ib no space', static fn (): string => '<div style="width:100px">'.str_repeat('<span class="i" style="width:40px;height:10px"></span>', 5).'<br>'.$w().'</div>');
$case('ib long', static fn (): string => '<p style="width:200px">'.$w(2).' <span class="i">'.$w(20).'</span> '.$w(2).'</p>');
$case('ib centred', static fn (): string => '<p style="text-align:center">'.$w().' <span class="i b">'.$w(2).'</span></p>');
$case('ib justified', static fn (): string => '<p style="text-align:justify;width:200px">'.str_repeat('<span class="i">'.$w().'</span> '.$w().' ', 5).'</p>');
$case('ib rtl', static fn (): string => '<p style="direction:rtl">'.$w().' <span class="i b">'.$w(2).'</span> '.$w().'</p>');
$case('ib table', static fn (): string => '<p>'.$w().' <span style="display:inline-table"><span style="display:table-row"><span style="display:table-cell">'.$w().'</span></span><span style="display:table-row"><span style="display:table-cell">'.$w().'</span></span></span> '.$w().'</p>');
$case('ib holds table', static fn (): string => '<p>'.$w().' <span class="i"><table><tr><td>'.$w().'</td></tr></table></span> '.$w().'</p>');
$case('ib in cell', static fn (): string => '<table><tr><td><span class="i b">'.$w(2).'</span> <span class="i b">'.$w().'</span></td><td>'.$w().'</td></tr></table>');
$case('ib in list', static fn (): string => '<ul><li><span class="i b">'.$w().'<br>'.$w().'</span></li></ul>');
$case('ib nested', static fn (): string => '<p>'.$w().' <span class="i b">'.$w().' <span class="i b">'.$w().'<br>'.$w().'</span></span> '.$w().'</p>');
$case('ib relative', static fn (): string => '<p>'.$w().' <span class="i r" style="top:10px;left:5px">'.$w().'</span> '.$w().'</p>');
$case('ib with abs', static fn (): string => '<p>'.$w().' <span class="i r b" style="width:100px;height:50px"><span class="a" style="bottom:0;right:0">'.$w().'</span></span> '.$w().'</p>');
$case('ib in inline', static fn (): string => '<p><span style="border:2px solid;padding:3px">'.$w().' <span class="i b">'.$w().'</span></span> '.$w().'</p>');
$case('ib blockified', static fn (): string => '<div style="float:left"><span class="i">'.$w().'</span></div><span class="a" style="display:inline-block;top:50px">'.$w().'</span>');
$case('ib image', static fn (): string => '<p>'.$w().' <img style="display:inline-block;width:30px;height:30px" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=="> '.$w().'</p>');

// Across pages: the page area is 560 x 360
$flow = static fn (int $count): string => implode('', array_map(static fn (): string => '<p>'.$w(3).'</p>', range(1, $count)));
$case('pages ib', static fn (): string => $flow(16).'<p><span class="i b" style="height:80px">'.$w().'</span> '.$w().'</p>'.$flow(3));
$case('pages ib lines', static fn (): string => '<div style="width:120px">'.implode(' ', array_map(static fn (): string => '<span class="i b">'.$w().'</span>', range(1, 60))).'</div>');
foreach (['top:380px;left:0', 'top:800px;left:30px', 'top:350px', 'top:300px;height:100px', 'bottom:0', 'bottom:-100px;right:0', 'top:100%;left:0', 'top:50%;right:0'] as $css) {
    $case("pages abs initial $css", static fn (): string => '<div class="a" style="'.$css.'">'.$w(2).'</div>'.$flow(4));
    $case("pages abs initial long $css", static fn (): string => '<div class="a" style="'.$css.'">'.$w(2).'</div>'.$flow(40));
}
foreach (['top:0;right:0', 'bottom:0;right:0', 'top:50%;right:0', 'top:200px;left:100px', 'top:0;bottom:0;right:0;width:40px', 'right:0', 'bottom:30px;right:0;height:40px'] as $css) {
    $case("pages abs in block $css", static fn (): string => $flow(10).'<div class="r">'.$flow(5).'<div class="a b" style="'.$css.'">'.$w().'</div>'.$flow(12).'</div>'.$flow(3));
    $case("pages abs before block $css", static fn (): string => $flow(10).'<div class="r"><div class="a b" style="'.$css.'">'.$w().'</div>'.$flow(17).'</div>'.$flow(3));
}
$case('pages abs tall', static fn (): string => '<div class="a" style="top:30px;left:200px;width:100px">'.$w(150).'</div>'.$flow(3));
$case('pages abs tall rows', static fn (): string => '<table class="a" style="top:300px;left:200px">'.implode('', array_map(static fn (): string => '<tr><td>'.$w().'</td></tr>', range(1, 20))).'</table>'.$flow(3));
$case('pages abs static', static fn (): string => $flow(17).'<div class="a" style="left:300px">'.$flow(5).'</div>'.$flow(3));
$case('pages relative', static fn (): string => $flow(17).'<p class="r" style="top:40px">'.$w(3).'</p>'.$flow(3));
$case('pages fixed in relative', static fn (): string => '<div class="r">'.$flow(22).'<div class="f" style="top:0;right:0">'.$w().'</div></div>');
$case('pages abs in cell', static fn (): string => $flow(16).'<table><tr><td class="r" style="width:300px">'.str_repeat($w().'<br>', 8).'<div class="a" style="bottom:0;right:0">'.$w().'</div></td></tr></table>');

if (isset($options['only']) && is_string($options['only'])) {
    $cases = array_filter($cases, static fn (string $name): bool => str_contains($name, $options['only']), ARRAY_FILTER_USE_KEY);
}

/** @return array<string, string> page, x and y in pixels of every word */
$places = static function (string $pdf): array {
    $places = [];
    foreach (PdfInspector::pages($pdf) as $page => ['words' => $words]) {
        foreach ($words as $word) {
            preg_match_all('/[A-Z]\d\d/', $word['text'], $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$name, $offset]) {
                $place = sprintf('%d:%d,%d', $page + 1, round($word['x0'] / 0.75 + 10 * $offset), round($word['y0'] / 0.75));
                // A fixed box shows its words on every page.
                $places[$name] = isset($places[$name]) ? "$places[$name] $place" : $place;
            }
        }
    }
    ksort($places);

    return $places;
};

/** Whether two places are the same within a pixel, which rounding in two units may cost. */
$same = static function (string $a, string $b): bool {
    $pattern = '/(\d+):(-?\d+),(-?\d+)/';
    preg_match_all($pattern, $a, $x, PREG_SET_ORDER);
    preg_match_all($pattern, $b, $y, PREG_SET_ORDER);
    if (count($x) !== count($y)) {
        return false;
    }
    foreach ($x as $i => [, $page, $left, $top]) {
        if ($page !== $y[$i][1] || abs((int) $left - (int) $y[$i][2]) > 1 || abs((int) $top - (int) $y[$i][3]) > 1) {
            return false;
        }
    }

    return true;
};

$directory = sys_get_temp_dir().'/papyrus-positioning-'.getmypid();
mkdir($directory);
$files = [];
foreach (array_keys($cases) as $i => $name) {
    $files[$name] = "$directory/$i.html";
    file_put_contents($files[$name], "<!DOCTYPE html><meta charset=utf-8><style>@font-face { font-family: Ahem; src: url(file://$font) } $style</style>$cases[$name]");
}
passthru('node '.escapeshellarg(__DIR__.'/compare-floats.js').' '.escapeshellarg($directory), $status);
$equal = $failed = 0;
$different = [];
foreach ($cases as $name => $html) {
    $file = "$files[$name].pdf";
    if (is_file($file)) {
        $theirs = $places((string) file_get_contents($file));
        $ours = $places(Papyrus::html("<!DOCTYPE html><style>$style</style>$html")->font('Ahem', $font)->render()->bytes());
        $bad = [];
        foreach ($ours + $theirs as $word => $_) {
            if (! isset($ours[$word], $theirs[$word]) || ! $same($ours[$word], $theirs[$word])) {
                $bad[] = "$word ".($ours[$word] ?? 'nowhere').' / '.($theirs[$word] ?? 'nowhere');
            }
        }
        $bad === [] ? $equal++ : $different[$name] = $bad;
        unlink($file);
    } else {
        $failed++;
    }
    unlink($files[$name]);
}
rmdir($directory);

echo "$equal of ".count($cases)." cases equal; $failed not printed by Chromium\n";
foreach ($different as $name => $bad) {
    echo "$name: ".count($bad).' words, '.implode('; ', array_slice($bad, 0, isset($options['show']) ? 8 : 2))."\n";
    if (isset($options['show'])) {
        echo '    ', $cases[$name], "\n";
    }
}
exit($status);

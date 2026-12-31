<?php
require $argv[1].'/vendor/autoload.php';
$d = __DIR__.'/';
function boxes($im) {
    $w = imagesx($im); $h = imagesy($im);
    $red = [INF, INF, -INF, -INF]; $rows = [];
    for ($y = 0; $y < $h; $y++) { $left = null; for ($x = 0; $x < $w; $x++) {
        $c = imagecolorat($im, $x, $y); $r = $c >> 16 & 255; $g = $c >> 8 & 255; $b = $c & 255;
        if ($r > 180 && $g < 120 && $b < 120) { $red = [min($red[0], $x), min($red[1], $y), max($red[2], $x), max($red[3], $y)]; }
        elseif ($r < 110 && $g < 110 && $b < 110 && $left === null) { $left = $x; }
    } $rows[$y] = $left; }
    // text lines: runs of rows with dark pixels
    $lines = []; $start = null;
    foreach ($rows as $y => $x) { if ($x !== null) { if ($start === null) { $start = $y; $min = $x; } $min = min($min, $x); } elseif ($start !== null) { if ($y - $start > 5) $lines[] = [$start, $min]; $start = null; } }
    return [$red, $lines];
}
foreach (json_decode(file_get_contents($d.'meta.json')) as $i => $name) {
    $r = Papyrus\Papyrus::file($d."c$i.html")->render();
    $r->save($d."c$i.pdf");
    shell_exec('pdftoppm -r 96 -png -singlefile '.escapeshellarg($d."c$i.pdf").' '.escapeshellarg($d."p$i"));
    [$cr, $cl] = boxes(imagecreatefrompng($d."c$i.png")); [$pr, $pl] = boxes(imagecreatefrompng($d."p$i.png"));
    printf("%2d %-46s cap chr %s pap %s | lines chr %s\n%52s pap %s %s\n", $i, $name, implode(',', $cr), implode(',', $pr),
        implode(' ', array_map(fn ($l) => "$l[0]:$l[1]", array_slice($cl, 0, 6))), '', implode(' ', array_map(fn ($l) => "$l[0]:$l[1]", array_slice($pl, 0, 6))), implode(';', $r->warnings()));
}

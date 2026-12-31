<?php
require $argv[1].'/vendor/autoload.php';
$D = __DIR__;
function lines(string $pdf): array {
    $x = shell_exec('pdftotext -bbox '.escapeshellarg($pdf).' - 2>/dev/null');
    preg_match_all('/<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">(.*?)<\/word>/s', $x, $m, PREG_SET_ORDER);
    $lines = [];
    foreach ($m as $w) {
        if ($w[4] - $w[2] > 24) continue; // the drop cap
        $mid = ($w[2] + $w[4]) / 2;
        $found = null;
        foreach ($lines as $k => $l) if (abs($l[0] - $mid) < 6) $found = $k;
        if ($found === null) $lines[] = [$mid, (float) $w[1], (float) $w[3]];
        else { $lines[$found][1] = min($lines[$found][1], (float) $w[1]); $lines[$found][2] = max($lines[$found][2], (float) $w[3]); }
    }
    usort($lines, fn ($a, $b) => $a[0] <=> $b[0]);
    return $lines;
}
$cases = json_decode(file_get_contents("$D/geo.json"), true);
$n = 0;
foreach ($cases as $i => $c) {
    $r = Papyrus\Papyrus::html(file_get_contents("$D/g$i.html"), $D)->render();
    $r->save("$D/g$i.pdf");
    $a = lines("$D/g$i.pdf"); $b = lines("$D/g$i.chr.pdf");
    $max = 0; 
    for ($k = 0; $k < max(count($a), count($b)); $k++) {
        if (!isset($a[$k], $b[$k])) { $max = 999; break; }
        $max = max($max, abs($a[$k][1] - $b[$k][1]), abs($a[$k][2] - $b[$k][2]));
    }
    $vy = 0; for ($k = 0; $k < min(count($a), count($b)); $k++) $vy = max($vy, abs($a[$k][0]-$b[$k][0]));
    if ($max > 1.5 || $vy > 2) { $n++; echo "$i [{$c[0]}] ".mb_substr($c[1],0,3)." dx=".round($max,1)." dy=".round($vy,1).' starts p='.implode(',', array_map(fn($l)=>round($l[1]), $a)).' c='.implode(',', array_map(fn($l)=>round($l[1]), $b))." ".implode(';', $r->warnings())."\n"; }
}
echo count($cases), " cases, $n differ\n";

<?php
require $argv[1].'/vendor/autoload.php';
$D = __DIR__;
$cases = json_decode(file_get_contents("$D/cases.json"), true);
$chr = json_decode(file_get_contents("$D/chr.json"), true);
$diff = 0;
foreach ($cases as $i => $c) {
    putenv('DBG=1'); ob_start();
    $a = shell_exec('DBG=1 php '.escapeshellarg("$D/one.php").' '.escapeshellarg($argv[1]).' '.escapeshellarg("$D/c$i.html"));
    ob_end_clean();
    preg_match_all('/^RED:(.*)$/m', (string) $a, $m);
    $a = preg_replace('/[\s\x{A0}\x{200B}\x{FDD0}]+/u', '', implode('', $m[1])); $b = preg_replace('/[\s\x{A0}\x{200B}]+/u', '', $chr[$i]);
    if ($a !== $b) { $diff++; echo "$i {$c[0]}: papyrus=[$a] chromium=[$b]\n"; }
}
echo count($cases), " cases, $diff differ\n";

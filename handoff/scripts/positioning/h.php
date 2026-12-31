<?php
require getenv('R').'/vendor/autoload.php';
ini_set('memory_limit', '128M');
$n = 'x ';
$cases = [
 'abs20k' => str_repeat('<div style="position:absolute;top:0">x</div>', 20000),
 'absspan20k' => '<p>'.str_repeat('a <span style="position:absolute">x</span>', 20000),
 'abs9999far' => str_repeat('<div style="position:absolute;top:40000px">x</div>', 9999),
 'fixed1000' => str_repeat('<div style="position:fixed">x</div>', 1000).str_repeat('<p>y</p>', 3000),
 'fixed100' => str_repeat('<div style="position:fixed;top:0">x</div>', 100).str_repeat('<p>y</p>', 3000),
 'deepabs' => str_repeat('<div style="position:absolute;top:1px">x', 3000),
 'deeprel' => str_repeat('<div style="position:relative;top:1px">x', 3000),
 'deepib' => str_repeat('<span style="display:inline-block">x', 3000),
 'deepib60' => str_repeat('<span style="display:inline-block">x ', 90),
 'deeppct' => str_repeat('<div style="position:absolute;height:200%;width:200%;top:100%">x', 200),
 'huge' => '<div style="position:absolute;top:1e30px;left:-1e30px">x</div><div style="position:absolute;bottom:1e30px">y</div><div style="position:relative;top:1e30px;left:1e30px">z</div><div style="position:absolute;width:1e30px;height:1e30px;border:1px solid">w</div>',
 'manytop' => str_repeat('<div style="position:absolute;top:30000px">x</div>', 5000),
 'circ' => '<div style="position:relative"><div style="position:absolute;height:50%;top:50%"><div style="height:50%;position:relative;top:50%">x</div></div></div>',
 'ibmany' => '<p>'.str_repeat('<span style="display:inline-block">x</span> ', 20000),
 'absbig' => '<div style="position:absolute;top:0">'.str_repeat('<p>y</p>', 5000).'</div>',
 'stretchlong' => '<div style="position:relative"><div style="position:absolute;top:0;bottom:0;border:1px solid">s</div>'.str_repeat('<p>y</p>', 5000).'</div>',
 'nestedpct' => str_repeat('<span style="display:inline-block;width:50%;position:relative;left:50%">x', 40),
];
foreach ($cases as $name => $html) {
    if (isset($argv[1]) && $argv[1] !== $name) continue;
    $t = microtime(true);
    try {
        $r = Papyrus\Papyrus::html($html)->render();
        $out = 'PDF '.strlen($r->bytes()).' w='.implode(' | ', array_slice($r->warnings(), 0, 3));
    } catch (Papyrus\PapyrusException $e) { $out = 'PapyrusException '.$e->getMessage(); }
    printf("%s %.1fs %dMB %s\n", $name, microtime(true)-$t, memory_get_peak_usage(true)/1048576, $out);
}

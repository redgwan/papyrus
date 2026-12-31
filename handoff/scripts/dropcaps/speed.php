<?php
require $argv[1].'/vendor/autoload.php';
$docs = [
 str_repeat('<p>Some <b>words</b> and <i>more</i> words here, enough for a line or two of text in the page.</p>', 1500),
 '<table>'.str_repeat('<tr><td><div>a</div></td><td>b c d</td><td><p>e</p></td></tr>', 800).'</table>',
 str_repeat('<p dir="rtl">محمد يقرأ كتابا في الحديقة</p><p>ছোট নদী বয়ে চলে</p><div style="float:left">x</div>', 500),
];
Papyrus\Papyrus::html($docs[0])->render();
$best = [INF, INF, INF];
for ($r = 0; $r < 5; $r++) foreach ($docs as $i => $d) { $t = hrtime(true); Papyrus\Papyrus::html($d)->render(); $best[$i] = min($best[$i], (hrtime(true) - $t) / 1e9); }
echo implode(' ', array_map(fn ($v) => number_format($v, 3), $best)), "\n";

<?php
require $argv[1].'/vendor/autoload.php';
$p = fn ($r) => "<style>p::first-letter{{$r}}</style>";
$cases = [
 'huge' => $p('initial-letter:100').str_repeat('<p>Word and more words here.</p>', 50),
 'many' => $p('initial-letter:3').str_repeat('<p>Word here.</p>', 30000),
 'some' => $p('initial-letter:3').str_repeat('<p>Word here.</p>', 3000),
 'zero-text' => '<style>p{font-size:0}p::first-letter{initial-letter:3}</style><p>Word</p>',
 'zero-lh' => '<style>p{line-height:0}p::first-letter{initial-letter:3 1}</style><p>Word</p>',
 'huge-text' => '<style>p{font-size:1000000px}p::first-letter{initial-letter:100 100}</style><p>Word</p>',
 'huge-sink' => $p('initial-letter:1 1000000000').'<p>Word</p>',
 'tiny-page' => '<style>@page{size:100px 10px;margin:0}p::first-letter{initial-letter:5 1}</style>'.str_repeat('<p>Some words.</p>', 100),
 'spaces' => $p('initial-letter:3').'<p>&nbsp;</p><p>&#x3000;x</p><p>“</p><p>🎉 party</p><p>中文排版</p>',
 'punct' => $p('initial-letter:3').'<p>'.str_repeat('!', 60).'A</p>',
 'marks' => $p('initial-letter:3').'<p>a'.str_repeat("\u{301}", 100000).' b</p>',
];
ini_set('memory_limit', '128M');
$t = microtime(true);
try { $r = Papyrus\Papyrus::html($cases[$argv[2]])->render(); $out = $r->pageCount().' pages '.implode('|', array_slice($r->warnings(), 0, 2)); }
catch (Papyrus\PapyrusException $e) { $out = 'exception: '.$e->getMessage(); }
printf("%s: %s; %.1fs %dMB\n", $argv[2], $out, microtime(true) - $t, memory_get_peak_usage(true) >> 20);

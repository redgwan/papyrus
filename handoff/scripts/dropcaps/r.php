<?php
// r.php worktree in.html out.pdf
require $argv[1].'/vendor/autoload.php';
$r = Papyrus\Papyrus::html(file_get_contents($argv[2]))->render();
$r->save($argv[3]);
foreach ($r->warnings() as $w) echo "warn: $w\n";
echo $r->pageCount(), " pages\n";

<?php // php r.php worktree in.html out.pdf
require $argv[1].'/vendor/autoload.php';
$r = Papyrus\Papyrus::html(file_get_contents($argv[2]))->render();
file_put_contents($argv[3], $r->bytes());
echo $r->pageCount()," pages\n"; foreach ($r->warnings() as $w) echo "  ! $w\n";

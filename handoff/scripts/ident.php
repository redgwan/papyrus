<?php [, $root] = $argv; require "$root/vendor/autoload.php";
$w='/home/user/papyrus';
foreach ([...glob("$w/examples/*.html"),...glob("$w/tests/Visual/documents/*.html")] as $f) { $r=Papyrus\Papyrus::file($f)->created(new DateTimeImmutable('2026-01-01T00:00:00Z'))->render(); echo basename($f),' ',md5($r->bytes().json_encode($r->warnings())),"\n"; }

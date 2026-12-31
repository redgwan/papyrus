<?php
require getenv('ROOT').'/vendor/autoload.php';
$out=[];
foreach (array_slice($argv,1) as $f) {
  try { $r = Papyrus\Papyrus::file($f)->render(); $b = preg_replace(['~/CreationDate \([^)]*\)~','~/ModDate \([^)]*\)~','~/ID \[[^\]]*\]~','~\d{4}-\d\d-\d\dT[\d:+-]+~'],'',$r->bytes()); $out[$f]=md5($b).' '.count($r->warnings()); } catch (Throwable $e) { $out[$f]='x '.$e->getMessage(); }
}
echo json_encode($out);

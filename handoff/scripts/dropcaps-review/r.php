<?php // r.php in out
require getenv('W').'/vendor/autoload.php';
$t=microtime(true);
try{ $r=Papyrus\Papyrus::html(file_get_contents($argv[1]))->render(); file_put_contents($argv[2],$r->bytes()); foreach($r->warnings() as $w) echo "W: $w\n";}catch(\Throwable $e){echo get_class($e),": ",$e->getMessage(),"\n";}
printf("%.2fs %d MB\n",microtime(true)-$t,memory_get_peak_usage(true)>>20);

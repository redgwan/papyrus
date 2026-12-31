<?php require getenv('W').'/vendor/autoload.php';
$t=microtime(true); $o=$argv[2]??getenv('N').'/out.pdf';
$d=Papyrus\Papyrus::html(file_get_contents($argv[1]));
try{$r=$d->render();}catch(Papyrus\PapyrusException $e){printf("EXC %s %.2fs %dMB\n",$e->getMessage(),microtime(true)-$t,memory_get_peak_usage(true)>>20);exit;}
file_put_contents($o,$r->bytes()); foreach(array_slice($r->warnings(),0,8) as $w) echo "W $w\n"; printf("%d pages %.2fs %dMB\n",$r->pageCount(),microtime(true)-$t,memory_get_peak_usage(true)>>20);

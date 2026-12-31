<?php require getenv('W').'/vendor/autoload.php'; $h=(require __DIR__.'/hostile.php')[$argv[1]]; $t=microtime(true);
$d=Papyrus\Papyrus::html($h); if($argv[1]==='header')$d->header('<p>H {page} of {pages}</p>')->footer('F');
try{$r=$d->render();$m=$r->pageCount().' pages, '.count($r->warnings()).' warnings '.mb_substr($r->warnings()[0]??'',0,90);}catch(Papyrus\PapyrusException $e){$m='EXC '.substr($e->getMessage(),0,120);}
printf("%-12s %6.1fs %4dMB %s\n",$argv[1],microtime(true)-$t,memory_get_peak_usage(true)>>20,$m);

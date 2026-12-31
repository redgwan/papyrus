<?php require getenv('W').'/vendor/autoload.php';
foreach(array_slice($argv,1) as $f){ try{$r=Papyrus\Papyrus::html(file_get_contents($f))->render();file_put_contents(preg_replace('/html$/',(getenv('X')?:'').'pdf',$f),$r->bytes());foreach($r->warnings() as $w) echo basename($f),": W $w\n";}catch(\Throwable $e){echo basename($f),': ',get_class($e),' ',$e->getMessage(),"\n";}}

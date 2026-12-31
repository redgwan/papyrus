<?php require getenv('W').'/vendor/autoload.php';
$h='<!DOCTYPE html><html lang=en><head><title>t</title><style>p::first-letter{float:left;font-size:40px}[dir=rtl]::first-letter{float:right}</style><p>Morning came</p><p>ছোট নদী</p><p dir=rtl lang=ar>محمد يقرأ</p><p dir=rtl>שלום 2024</p>';
foreach(Papyrus\PdfA::cases() as $c){$f=getenv('R').'/pa-'.$c->name.'-'.$argv[1].'.pdf';$d=Papyrus\Papyrus::html($h);$m=method_exists($d,'pdfA')?'pdfA':'archive';file_put_contents($f,$d->$m($c)->render()->bytes());echo $f,"\n";}

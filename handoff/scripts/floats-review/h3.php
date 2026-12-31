<?php require getenv('L').'/vendor/autoload.php';
$r=fn($s,$n)=>str_repeat($s,$n);$n=(int)$argv[2];$k=$argv[1];
$h=match($k){'cl'=>$r('<div>',80).$r('<i style="float:right"></i><div style="clear:left"></div>',$n).'<p>x</p>',
'cl1'=>$r('<i style="float:right"></i><div style="clear:left"></div>',$n).'<p>x</p>',
'fr'=>$r('<div>',80).$r('<i style="float:right;width:1px"></i><div></div>',$n).'<div style="overflow:hidden">x</div>',
'frs'=>'<div>'.$r('<i style="float:right;width:0"></i><div style="overflow:hidden"></div>',$n).'x</div>',
'avoid'=>$r('<i style="float:right;width:0"></i><div style="break-after:avoid;break-inside:avoid">x</div>',$n),
'spanfloats'=>'<p>'.$r('<i style="float:right;width:0"></i>',$n).$r('a ',20000).'</p>',
'wordfloats'=>'<p>'.$r('a<i style="float:right;width:0"></i>',$n).'</p>',
'neg'=>$r('<i style="float:left;height:5px;width:5px"></i><p style="margin-top:-20px">a</p>',$n),
'long1word'=>'<i style="float:left;height:9000px;width:300px"></i><p style="overflow-wrap:anywhere">'.$r('a',$n*10).'</p>',
'eff'=>$r('<div style="opacity:.99">',9).$r('<i style="float:left;height:600px;width:99%;break-inside:avoid">a</i>',$n),
};
$t=hrtime(true);try{$x=Papyrus\Papyrus::html($h)->limits(new Papyrus\Limits(maxSeconds:30))->render();$o=$x->pageCount().' pages';}catch(Papyrus\PapyrusException $e){$o='EXC '.substr($e->getMessage(),0,90);}printf("%s %d %.1fs %dMB %s\n",$k,$n,(hrtime(true)-$t)/1e9,memory_get_peak_usage(true)>>20,$o);

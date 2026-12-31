<?php require getenv('W').'/vendor/autoload.php'; $r=fn($n,$f)=>implode('',array_map($f,range(1,$n)));
foreach(['x'=>"break-before:page",'page:n#'=>'page:n#','widows'=>'break-before:page;letter-spacing:0.0#px'] as $s){ gc_collect_cycles(); memory_reset_peak_usage();
$h=$r(3000,fn($i)=>"<p style='".str_replace('#',$i,$s)."'>w$i");
$x=Papyrus\Papyrus::html($h)->render(); echo "$s: ",memory_get_peak_usage()>>20,"MB\n";}
$n=20000;foreach([[0,0],[1,150]] as [$k,$m]){ $t=microtime(true); $x=Papyrus\Papyrus::html("<style>@page{size:300px 300px}@page :left{margin-left:{$m}px}</style><p>".str_repeat('some word ',$n))->render(); printf("%d: %.1fs %dp\n",$m,microtime(true)-$t,$x->pageCount());}

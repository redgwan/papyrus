<?php require getenv('W').'/vendor/autoload.php'; $r=fn($n,$f)=>implode('',array_map($f,range(1,$n)));
foreach(['page:n#;break-before:page','page:n#','page:n#;break-before:page;'] as $s) foreach([2000,4000] as $n){ gc_collect_cycles(); memory_reset_peak_usage(); $b=memory_get_usage();
$h=$r($n,fn($i)=>"<p style='".str_replace('#',$i,$s)."'>w$i");
$x=Papyrus\Papyrus::html($h)->render(); echo "$s $n: ",memory_get_peak_usage()-$b>>10,"kB\n";}

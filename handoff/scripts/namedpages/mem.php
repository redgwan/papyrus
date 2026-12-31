<?php require getenv('W').'/vendor/autoload.php'; $r=fn($n,$f)=>implode('',array_map($f,range(1,$n)));
foreach([[5000,1,1],[5000,1,0],[1,3000,1],[5000,3000,0],[1000,1000,1]] as [$a,$b,$c]){ gc_collect_cycles(); memory_reset_peak_usage();
$h='<style>'.$r($a,fn($i)=>"@page n$i{margin:{$i}px;".($c?"@top-center{content:'n$i'}":'').'}').'</style>'.$r($b,fn($i)=>"<p style='page:n$i'>w$i");
$x=Papyrus\Papyrus::html($h)->render(); echo "$a rules $b names box$c: ",memory_get_peak_usage()>>20,"MB\n";}

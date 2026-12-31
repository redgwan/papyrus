<?php require getenv('W').'/vendor/autoload.php';$f=$argv[1];$s='The survey of the section found the banks stable and the water clear, with no new damage to report since the last visit in spring. ';
$h='<style>body{font-size:10pt}i{float:left;width:60px;height:40px;background:#ccc;margin:2px}</style>';for($i=0;$i<400;$i++)$h.='<p>'.($f==='1'?'<i></i>':'').str_repeat($s,4).'</p>';
if($f>1)$h='<style>body{font-size:10pt}i{float:left;width:60px;height:40px;background:#ccc}</style><p>'.implode('',array_map(fn($i)=>str_repeat($s,25).($f==='3'?'<i></i>':''),range(1,350))).'</p>';
$t=hrtime(true);$r=Papyrus\Papyrus::html($h)->render();printf("%s: %d pages %.3fs %dMB\n",$f,$r->pageCount(),(hrtime(true)-$t)/1e9,memory_get_peak_usage(true)>>20);

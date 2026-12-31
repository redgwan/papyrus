<?php require getenv('W').'/vendor/autoload.php'; ini_set('memory_limit','128M');
[$x,$n,$m,$fl]=$argv;
$h='<style>@page{@top-left{content:element(h)}}.r{position:running(h)}a::after{content:target-counter(attr(href url),page)}'.($fl?'.r::first-letter{color:red}':'').'</style><p id=x>x</p><p>'.str_repeat('<a href="#x">y</a> ',$m).'</p>'.str_repeat('<div class=r>Head</div>',$n);
$t=microtime(true);try{$r=Papyrus\Papyrus::html($h)->render();$w=implode(' / ',array_slice($r->warnings(),0,2));}catch(\Throwable $e){$w=get_class($e).' '.$e->getMessage();}
printf("%d %d %d %.2fs %dMB %s\n",$n,$m,$fl,microtime(true)-$t,memory_get_peak_usage(true)>>20,$w);

<?php // ident.php ROOT FROM COUNT : md5 per float-free doc
require $argv[1].'/vendor/autoload.php';$src=file_get_contents(getenv('R').'/fz.php');
$src=substr($src,strpos($src,'class G{'));$src=substr($src,0,strpos($src,'[$_,$from'));
$src=str_replace(["'float:'.","'clear:'.\$this->o(['left','right','both']).';'","overflow:hidden;","'<hr>',","clear:both}",'<br clear=all>','<br style="clear:left">','<div style="clear:both"></div>','<div style="clear:left;margin:7px 0 3px"></div>'],["'x-f:'.","''","","","}",'<br>','<br>','<div></div>','<div style="margin:7px 0 3px"></div>'],$src);
$src=str_replace(";background:#\".sprintf('%06x',0x100000+\$id).';'",";background:#eee;\"",$src);eval($src);
use Papyrus\Papyrus;$font=getenv('W').'/tests/Wpt/web-platform-tests/fonts/Ahem.ttf';$HS=[8,14,25,37,60,90,130,200,320,700];
for($s=$argv[2];$s<$argv[2]+$argv[3];$s++){$g=new G($s);$b=$g->blocks(0,$g->i(2,6));$H=$HS[$s%10]+20;$css="@page{size:300px {$H}px;margin:10px}body{margin:0;font:10px/12px Ahem;".($g->rtl?'direction:rtl':'')."}";
try{$p=Papyrus::html("<style>$css</style>$b")->font('Ahem',$font)->created(new DateTimeImmutable('2026-01-01'))->render()->bytes();}catch(Throwable $e){$p=$e->getMessage();}
echo $s,' ',md5($p),' ',strlen($p),"\n";}

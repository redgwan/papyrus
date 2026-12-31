<?php // cmp.php casesfile height : compares word places with chromium
require getenv('R').'/base/vendor/autoload.php'; require_once getenv('W').'/tests/EndToEnd/PdfInspector.php'; use Papyrus\Tests\EndToEnd\PdfInspector;
$cases=require $argv[1];$H=$argv[2]??2000;$dir=getenv('R').'/cw/'.getmypid();mkdir($dir);$font=getenv('W').'/tests/Wpt/web-platform-tests/fonts/Ahem.ttf';
$st="@page{size:1000px {$H}px;margin:0}html{font-family:Ahem}body{margin:0 300px;font-size:10px;line-height:10px;}p,ul{margin:0;padding:0}table{border-spacing:0;font-size:10px;font-family:Ahem}td{padding:0}";
foreach($cases as $k=>$h)file_put_contents("$dir/$k.html","<!DOCTYPE html><meta charset=utf-8><style>@font-face{font-family:Ahem;src:url(file://$font)}$st</style>$h");
passthru("node ".getenv('W')."/tools/compare-floats.js $dir");
$pl=function($pdf){$o=[];foreach(PdfInspector::pages($pdf) as $p=>$q)foreach($q['words'] as $w){preg_match_all('/[A-Z]\w\d*/',$w['text'],$m,PREG_OFFSET_CAPTURE);foreach($m[0] as[$t,$f])$o[$t]=($p+1).':'.(int)round($w['x0']/.75+10*$f-300).','.round($w['y0']/.75);}ksort($o);return $o;};
foreach($cases as $k=>$h){$r=Papyrus\Papyrus::html("<!DOCTYPE html><style>$st</style>$h")->font('Ahem',$font)->render();$a=$pl($r->bytes());$b=$pl(file_get_contents("$dir/$k.html.pdf"));echo $a==$b?"same  $k\n":"DIFF  $k\n   ours ".json_encode($a)."\n   chr  ".json_encode($b)."\n";}

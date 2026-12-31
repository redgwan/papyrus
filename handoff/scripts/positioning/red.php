<?php
require getenv('R').'/vendor/autoload.php';
require getenv('R').'/tests/EndToEnd/PdfInspector.php';
require getenv('R').'/tests/Integration/PositioningFuzzTest.php';
use Papyrus\Tests\EndToEnd\PdfInspector;
$seed=(int)$argv[1];
$c = new ReflectionClass(Papyrus\Tests\Integration\PositioningFuzzTest::class);
$t = $c->newInstanceWithoutConstructor();
$set=function($n,$v)use($c,$t){$p=$c->getProperty($n);$p->setValue($t,$v);};
$set('random', new Random\Randomizer(new Random\Engine\Mt19937($seed))); $set('words',0); $set('fixed',[]);
$body = $c->getMethod('blocks')->invoke($t,0);
$r = $c->getProperty('random')->getValue($t);
$height = $r->getInt(60,260);
function bad($body,$height) {
    $html = '<!DOCTYPE html><style>@page { size: 2000px '.($height + 600).'px; margin: 300px 700px }
            body { margin: 0; font-size: 10px; line-height: 14px } p { margin: 3px 0 } td { padding: 1px }</style>'.$body;
    try { $pages = PdfInspector::pages(Papyrus\Papyrus::html($html)->render()->bytes()); } catch (Throwable $e) { return "exception ".$e->getMessage(); }
    $seen=[];
    foreach ($pages as $n=>$p) { preg_match_all('/w\d+\./',implode('',array_column($p['words'],'text')),$m); foreach($m[0] as $x) $seen[$x][]=$n; }
    preg_match_all('/w\d+\./',$body,$m);
    foreach ($m[0] as $w) { $fixed = preg_match('/position:fixed[^>]*>'.preg_quote($w).'</',$body); $e=$fixed?count($pages):1; if (count($seen[$w]??[])!==$e) return "$w ".implode(',',$seen[$w]??[])." of ".count($pages); }
    return null;
}
$first = bad($body,$height);
echo "$first height $height\n";
if (!$first) exit;
$dom = Dom\HTMLDocument::createFromString("<!DOCTYPE html><body>$body", LIBXML_NOERROR);
// nest-preserving strings: reduce on our own tags
function parse($s) { preg_match_all('/<[^>]+>|[^<]+/', $s, $m); $root=['', []]; $stack=[&$root];
  foreach ($m[0] as $tok) { if (str_starts_with($tok,'</')) { array_pop($stack); } elseif ($tok==='<br>' || $tok[0]!=='<') { $i=count($stack)-1; if ($tok==='<br>') $stack[$i][1][]=[$tok,null]; else foreach (preg_split('/(?<=\s)/',$tok,-1,PREG_SPLIT_NO_EMPTY) as $x) $stack[$i][1][]=[$x,null]; }
    else { $i=count($stack)-1; $stack[$i][1][]=[$tok,[]]; $k=count($stack[$i][1])-1; $stack[]=&$stack[$i][1][$k]; } }
  return $root; }
function out($n) { [$tag,$kids]=$n; if ($kids===null) return $tag; $h=$tag; foreach($kids as $k) $h.=out($k); if ($tag!=='') { preg_match('/<(\w+)/',$tag,$m); $h.="</$m[1]>"; } return $h; }
$tree=parse($body);
$changed=true;
while($changed) { $changed=false;
  $walk=function(&$node) use (&$walk,&$tree,$height,&$changed) {
    if ($node[1]===null) return;
    for ($i=count($node[1])-1;$i>=0;$i--) {
      if (!isset($node[1][$i])) continue;
      $keep=$node[1];
      $tag=$node[1][$i][0];
      if (preg_match('/^<(t[dr]|table)/',$tag)!==1 || str_starts_with($tag,'<table')) { array_splice($node[1],$i,1); if (str_starts_with((string) bad(out($tree),$height), strtok($GLOBALS["first"]," ")." ")) {$changed=true; continue;} $node[1]=$keep; }
      if ($node[1][$i][1]!==null && !preg_match('/^<t/',$tag)) { $kids=$node[1][$i][1]; array_splice($node[1],$i,1,$kids); if (str_starts_with((string) bad(out($tree),$height), strtok($GLOBALS["first"]," ")." ")) {$changed=true; continue;} $node[1]=$keep; }
      $walk($node[1][$i]);
    }
  };
  $walk($tree);
}
echo out($tree),"\n",bad(out($tree),$height),"\n";
file_put_contents("red.html", "<!DOCTYPE html><style>@page { size: 2000px ".($height + 600)."px; margin: 300px 700px } body { margin: 0; font-size: 10px; line-height: 14px } p { margin: 3px 0 } td { padding: 1px }</style>".out($tree));

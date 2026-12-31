<?php namespace Papyrus\Tests\Unit\Layout;
use Papyrus\Layout\{BlockLayout,Constraints,LineBuilder,TableModels}; use Papyrus\Limits; use Papyrus\Paged\LineCache; use PHPUnit\Framework\Attributes\Test;
final class DbgTest extends FloatTestCase { #[Test] public function dbg(): void {
 $c=(new \ReflectionClassConstant(PageWidthFuzzTest::class,'CLEAR'))->getValue(); $bad=['v'=>[],'c'=>[],'p'=>[]];$n=0;
 foreach(range((int)getenv('A'),(int)getenv('B')) as $seed){ [$html]=(new FloatDocuments($seed,$c,2+$seed%7))->make();
 foreach(['v','c'] as $mode){
 $r=new \Random\Randomizer(new \Random\Engine\Mt19937($seed)); $root=$this->build('<style>'.FloatDocuments::STYLE.' * { overflow-wrap: anywhere }</style>'.$html);
 $cache=new LineCache(new LineBuilder(new FakeFonts));$models=new TableModels($cache,new Limits,$this->warnings);$t=null;$i=0;
 do{$cache->nextPage();$w=10.0*$r->getInt(15,30);$h=(float)$r->getInt(21,160);if($mode==='c')$w=200.0;
 $p=(new BlockLayout($cache,models:$models))->layoutRoot($root,new Constraints($w,$h,true),$t);$t=$p->breakToken;
 $rows=[];foreach(self::words([$p])[0] as $k=>[$x,$y])$rows[(int)round($y)][]=[$x,$x+10*strlen(rtrim($k,'+')),$k];
 foreach($rows as $y=>$row){sort($row);foreach($row as $j=>[$x,,$k])if(($row[$j-1][1]??-INF)>$x+.01){$bad[$mode][$seed]=1; if(getenv('V'))fwrite(STDERR,"$mode $seed p$i w$w h$h y$y ".json_encode($row)."\n");}}
 $i++;}while($t!==null);} if(getenv('V'))fwrite(STDERR,$html."\n");}
 fwrite(STDERR,json_encode(array_map(array_keys(...),$bad))."\n"); self::assertTrue(true);}}

<?php
// own fuzz: php fz.php FROM COUNT [show seed]
require getenv('L').'/vendor/autoload.php';
use Papyrus\Papyrus; use Papyrus\Tests\EndToEnd\PdfInspector;
$font=getenv('W').'/tests/Wpt/web-platform-tests/fonts/Ahem.ttf';
class G{ public $r;public $n=0;public $f=0;public $w=[];public $para=0;public $neg,$fix,$rtl,$forced;public $xs=0;
 public $stackF=[];public $ctx=0;public $ctxn=0;public $out=[];
 function __construct($s){$this->r=new Random\Randomizer(new Random\Engine\Xoshiro256StarStar((int)$s));$this->neg=$this->c(5);$this->fix=$this->c(5);$this->rtl=$this->c(5);$this->forced=$this->c(3);$this->long=$this->c(4);}
 public $long;
 function part(){if($this->parts===null)$this->parts=$this->i(1,3)>1;if(!$this->parts||!$this->c(4))return '';$v=1000+(++$this->pp);$this->reset[]=[$v,$this->n];return 'counter-'.$this->o(['reset','reset','set']).':page '.$v*100 .';';} public $parts=null;public $pp=0;public $reset=[];
 function i($a,$b){return $this->r->getInt($a,$b);} function c($n){return $this->i(1,$n)===1;} function o($a){return $a[$this->i(0,count($a)-1)];}
 function word(){$id=sprintf('W%04d',$this->n++);$x=$this->long&&$this->c(15)?$this->i(4,6):$this->i(0,3);$this->xs+=$x;$this->w[$id]=['f'=>$this->stackF,'p'=>$this->para,'c'=>$this->ctx];return $id.str_repeat('x',$x);}
 function words($k){$a=[];while($k-->0)$a[]=$this->word();return implode(' ',$a);}
 function text($d,$k){$this->para=$p=++$this->pn;$h='';while($k>0){$m=min($k,$this->i(1,7));$k-=$m;$this->para=$p;
   if($d<3&&$this->c(4)){$fl=$this->float($d);$h.=$this->c(4)?"<span style='padding:0 5px;border:1px solid'>$fl</span>":$fl;$this->para=$p;}
   $t=$this->words($m);if($this->c(6))$t="<b style='font-weight:normal;padding:0 ".$this->i(0,9)."px'>$t</b>";elseif($this->c(12))$t="<span style='font-size:14px;line-height:14px'>$t</span>";
   $h.=($h===''?'':' ').$t;if($this->c(12))$h.=$this->o(['<br>','<br clear=all>','<br style="clear:left">']);}
   return $h;}
 public $pn=0;
 function box($d){$s=$this->part();if($this->c(3))$s.='margin:'.$this->i(0,25).'px '.$this->i(0,10).'px '.$this->i(0,25).'px;';if($this->c(5))$s.='padding:'.$this->i(0,12).'px;';if($this->c(6))$s.='border:'.$this->i(1,4).'px solid;';
   if($this->c(7))$s.='break-inside:avoid;';if($this->c(7))$s.='orphans:'.$this->i(1,5).';widows:'.$this->i(1,5).';';if($this->c(9))$s.='break-'.$this->o(['before','after']).':avoid;';if($this->forced&&$this->c(9))$s.='break-'.$this->o(['before','after']).':page;';
   if($this->c(7))$s.='clear:'.$this->o(['left','right','both']).';';if($this->neg&&$this->c(5))$s.='margin-'.$this->o(['top','bottom','left','right']).':-'.$this->i(1,30).'px;';if($this->fix&&$this->c(5))$s.='height:'.$this->i(0,120).'px;';if($this->c(10))$s.='min-height:'.$this->i(5,60).'px;';if($this->c(10))$s.='text-indent:'.$this->i(0,30).'px;';if($this->c(8))$s.='text-align:'.$this->o(['right','center','justify']).';';if($this->c(12))$s.='overflow:hidden;';return $s;}
 function blocks($d,$k){$h='';while($k-->0){$q=$this->i(1,20);$h.=match(true){
   $q<=4&&$d<3=>$this->float($d),
   $q<=7&&$d<3=>"<div style='".$this->box($d)."'>".$this->blocks($d+1,$this->i(1,4))."</div>",
   $q===8&&$d<3=>$this->table($d,''),
   $q===9=>$this->o(['<ul>','<ol>']).implode('',array_map(fn()=>"<li style='".$this->box($d)."'>".$this->text($d+1,$this->i(1,8)).'</li>',range(1,$this->i(1,3)))).'</ul>',
   $q===10=>"<div class=cf>".$this->blocks($d+1,$this->i(1,3)).'</div>',
   $q===11=>$this->o(['<hr>','<div style="clear:both"></div>','<div style="clear:left;margin:7px 0 3px"></div>','<p></p>']),
   $q===12&&$d<3=>"<div style='overflow:hidden;".($this->c(2)?'width:'.$this->i(max(150,300-60*$d),300).'px;':'')."'>".$this->blocks($d+1,$this->i(1,3))."</div>",
   default=>"<div style='".$this->box($d)."'>".$this->text($d,$this->i(1,25))."</div>"};}return $h;}
 function float($d){$id=++$this->f;$s=$this->part().'float:'.$this->o(['left','left','right','right']).";background:#".sprintf('%06x',0x100000+$id).';';
   if($this->c(2))$s.='width:'.($this->i(max(150,300-90*$d),max(160,420-100*$d)).'px;');if($this->c(3))$s.='margin:'.$this->i(0,12).'px '.$this->i(0,12).'px '.$this->i(0,20).'px;';if($this->c(5))$s.='padding:'.$this->i(0,8).'px;';if($this->c(6))$s.='border:2px solid;';if($this->c(5))$s.='break-inside:avoid;';if($this->c(6))$s.='clear:'.$this->o(['left','right','both']).';';if($this->neg&&$this->c(4))$s.='margin-'.$this->o(['top','bottom','left','right']).':-'.$this->i(1,60).'px;';if($this->fix&&$this->c(4))$s.='height:'.$this->i(0,150).'px;';if($this->c(10))$s.='orphans:3;widows:3;';
   $sf=$this->stackF;$sc=$this->ctx;$this->stackF[]=$id;$this->ctx=++$this->ctxn;
   $q=$this->i(1,10);if($q===1&&$d<3)$h=$this->table($d+1,$s);elseif($q<=3)$h="<div style='$s'>".$this->blocks($d+1,$this->i(1,3)).'</div>';else{$tag=$this->o(['div','span','p']);$h="<$tag style='$s'>".($tag==='div'?$this->text($d+1,$this->i(1,12)):$this->ptext($this->c(8)?60:$this->i(1,9)))."</$tag>";}
   $this->stackF=$sf;$this->ctx=$sc;return $h;}
 function ptext($k){$this->para=++$this->pn;return $this->words($k);}
 function table($d,$s){$sc=$this->ctx;$h="<table style='$s".($this->c(3)?'width:'.$this->i(80,100).'%;':'').($this->c(3)?'border-collapse:collapse;':'')."'>";if($this->c(5)){$this->ctx=++$this->ctxn;$h.='<caption>'.$this->ptext(2).'</caption>';}
   $cols=$d>1?1:$this->i(1,2);for($i=$this->i(1,5);$i>0;$i--){$h.='<tr>';for($j=0;$j<$cols;$j++){$this->ctx=++$this->ctxn;$h.='<td style="border:1px solid;vertical-align:'.$this->o(['top','top','middle','bottom']).'">'.($this->c(3)&&$d<3?$this->blocks($d+1,$this->i(1,2)):$this->ptext($this->i(1,5))).'</td>';}$h.='</tr>';}
   $this->ctx=$sc;return $h.'</table>';}
}
[$_,$from,$count]=$argv;$show=isset($argv[3]);$stat=['docs'=>0,'pages'=>0,'words'=>0,'checked'=>0];$max=0;
$HS=[8,14,25,37,60,90,130,200,320,700];
for($s=$from;$s<$from+$count;$s++){ $g=new G($s);$body=$g->blocks(0,$g->i(2,6));$H=$HS[$s%count($HS)];$wd=$g->o([600,800,1000]);
 $SW=$wd+3000;$SH=$H+400;$css="@page{@bottom-center{content:'PG' counter(page) 'E';font:10px/10px Ahem;width:300px}size:{$SW}px {$SH}px;margin:200px 1500px}body{margin:0;font:10px/10px Ahem;orphans:1;widows:1;".($g->rtl?'direction:rtl':'')."}p{margin:0}td{padding:1px}table{font:10px/10px Ahem}ul,ol{list-style:decimal;margin:5px 0;padding:0 0 0 15px}.cf::after{content:'';display:table;clear:both}";
 $html="<style>$css</style><body>$body";if($show){echo $html,"\n";}
 $bad=[];$t=microtime(true);
 try{$r=Papyrus::html($html)->font('Ahem',$font)->render();}catch(\Papyrus\PapyrusException $e){$bad[]='EXC '.$e->getMessage();goto rep;}catch(\Throwable $e){$bad[]='CRASH '.get_class($e).' '.$e->getMessage().' '.$e->getFile().':'.$e->getLine();goto rep;}
 $dt=microtime(true)-$t;if($dt>3)$bad[]="SLOW $dt";
 foreach(array_unique($GLOBALS['trial']??[]) as $z)$bad[]='TRIAL '.$z;$GLOBALS['trial']=[];$pdf=$r->bytes();$md[]=md5(preg_replace('~/ID.*|/(Creation|Mod)Date.*|xmp:.*~','',$pdf));if($show)file_put_contents(getenv('R').'/show.pdf',$pdf);$pg=PdfInspector::pages($pdf);$seen=[];$xs=0;$stat['docs']++;$stat['pages']+=count($pg);if(count($pg)>$g->n*3+$g->f*15+60)$bad[]='MANY PAGES '.count($pg).' for '.$g->n.' words';
 foreach($pg as $p=>$q)foreach($q['words'] as $w){$xs+=substr_count($w['text'],'x');preg_match_all('/W\d{4}x*/',$w['text'],$m,PREG_OFFSET_CAPTURE);foreach($m[0] as[$t0,$o]){$id=substr($t0,0,5);$sz=($w['y1']-$w['y0'])/.75;$sz=$sz>12?14:10;$seen[$id][]=['p'=>$p,'x'=>$w['x0']/.75+$sz*$o,'y'=>$w['y0']/.75,'w'=>$sz*strlen($t0),'h'=>$sz];}}
 $stat['words']+=$g->n;$first=[];foreach($g->reset as[$v,$i]){$q=$seen[sprintf('W%04d',$i)][0]['p']??null;if($q!==null)$first[$q]=$v*100;}
 $num=0;foreach($pg as $p=>$q){$num++;$txt=implode(' ',array_column($q['words'],'text'));if(!preg_match('/PG(\d+)E/',$txt,$mm)){$bad[]="NONUM page $p";continue;}$got=(int)$mm[1];$stat['nums']=($stat['nums']??0)+1;
  $exp=$first[$p]??$num;if($got!==$exp){$stat['numdiff']=($stat['numdiff']??0)+1;if($show)echo "page $p shows $got, first words say $exp\n";}$num=$got;}
 foreach($g->w as $id=>$_1){$k=count($seen[$id]??[]);if($k!==1)$bad[]="WORD $id x$k";}
 if($xs!==$g->xs)$bad[]="LETTERS $xs vs {$g->xs}";
 // order in paragraph
 $prev=[];foreach($g->w as $id=>$i){if(!isset($seen[$id]))continue;$a=$seen[$id][0];$b=$prev[$i['p']]??null;if($b&&[$a['p'],round($a['y']+$a['h'])]<[$b['p'],round($b['y']+$b['h'])-($a['h']!=$b['h']?10:1)])$bad[]="ORDER $id";$prev[$i['p']]=$a;}
 if(!$g->neg&&!$g->fix){$stat['checked']++;$prev=[];
  foreach($g->w as $id=>$i){if(!isset($seen[$id]))continue;$a=$seen[$id][0];$b=$prev[$i['c']]??null;if($b&&($a['p']<$b['p']||($a['p']===$b['p']&&$a['y']+$a['h']<$b['y']+$b['h']-10.5)))$bad[]="FLOWORDER $id";$prev[$i['c']]=$a;}
  $by=[];foreach($seen as $id=>$l)foreach($l as $a)$by[$a['p']][]=[$id,$a];
  $hit=fn($a,$b)=>$a['x']<$b['x']+$b['w']-.6&&$b['x']<$a['x']+$a['w']-.6&&$a['y']<$b['y']+$b['h']-.6&&$b['y']<$a['y']+$a['h']-.6;
  $con=PdfInspector::contents($pdf);
  foreach($by as $p=>$l){$rects=[];preg_match_all('/([\d.]+) ([\d.]+) ([\d.]+) rg\s+((?:-?[\d.]+ -?[\d.]+ -?[\d.]+ -?[\d.]+ re\s+)+)f/',$con[$p]['content']??'',$m,PREG_SET_ORDER);
   foreach($m as $x){$col=(round($x[1]*255)<<16)+(round($x[2]*255)<<8)+round($x[3]*255);$fid=(int)($col-0x100000);if($fid<1||$fid>$g->f)continue;[$x0,$y0,$rw,$rh]=array_map(floatval(...),explode(' ',trim($x[4])));if($rh<0){$y0+=$rh;$rh=-$rh;}$rects[]=[$fid,['x'=>$x0/.75,'y'=>$SH-($y0+$rh)/.75,'w'=>$rw/.75,'h'=>$rh/.75]];}
   $stat['rects']=($stat['rects']??0)+count($rects);
   foreach($l as $k=>[$i1,$a]){for($j=$k+1;$j<count($l);$j++)if($hit($a,$l[$j][1])&&$a['w']<$wd)$bad[]="OVERLAP $i1 {$l[$j][0]} page $p";
     foreach($rects as[$fid,$q])if(!in_array($fid,$g->w[$i1]['f'],true)&&$hit($a,$q))$bad[]="ONFLOAT $i1 float $fid page $p";}}}
 rep: if($bad)echo "$s h=$H w=$wd ".($g->neg?'N':'').($g->fix?'F':'').($g->rtl?'R':'').' len '.strlen($body).': '.implode('; ',array_slice(array_unique($bad),0,4)).' ('.count($bad).")\n";
}
echo json_encode($stat),' mem ',memory_get_peak_usage(true)>>20,"\n";
file_put_contents(getenv("OUTF"),implode("\n",$md));
if(isset($GLOBALS['d'])&&$show){[$a,$b]=$GLOBALS['d'];for($i=0;$i<strlen($a)&&$a[$i]===($b[$i]??'');$i++);echo substr($a,max(0,$i-300),500),"\n\n",substr($b,max(0,$i-300),500);}

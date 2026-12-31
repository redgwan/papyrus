<?php require getenv('W').'/vendor/autoload.php'; ini_set('memory_limit','128M');
[$x,$k,$n]=$argv;$n=(int)$n;$c='<style>.c::first-letter,p::first-letter{float:left;font-size:30px;color:red}</style>';$i='<style>p::first-letter{color:red}</style>';
$h=match($k){
'plain'=>str_repeat('<p>Word here',$n),
'many'=>$c.str_repeat('<p>Word here',$n),'inline'=>$i.str_repeat('<p>Word here',$n),
'marks'=>$c.'<p>A'.str_repeat("\u{301}",$n).' word','marksB'=>str_replace('float','x',$c).'<p>'.str_repeat("a\u{301}\u{302}\u{303}",$n),
'quotes'=>$c.'<p>'.str_repeat('“',$n).'A word','quotesafter'=>$c.'<p>A'.str_repeat('”',$n).' word','spanq'=>$c.'<p>'.str_repeat('<b>“</b>',$n).'A word','spanq63'=>$c.str_repeat('<p>'.str_repeat('<b>“</b>',63).'A word',$n),
'empty'=>$c.'<p>'.str_repeat('<b></b>',$n).'A word','deep'=>'<style>div::first-letter{color:red}</style>'.str_repeat('<div>',180).str_repeat('<span></span>',$n).'x',
'deepmany'=>'<style>div::first-letter{color:red}</style>'.str_repeat(str_repeat('<div>',100).'x'.str_repeat('</div>',100),$n),
'arab'=>$c.str_repeat('<p dir=rtl>محمد يقرأ',$n),'bn'=>$c.str_repeat('<p>ছোট নদী',$n),
'long'=>$c.'<p>A'.str_repeat('b',$n),'longsp'=>$c.'<p>'.str_repeat(' ',$n).'A b','longar'=>$c.'<p dir=rtl>'.str_repeat('م',$n),
'rules'=>'<style>'.implode('',array_map(fn($i)=>"p:nth-child({$i}n)::first-letter{color:red}",range(1,200))).'</style>'.str_repeat('<p>W',$n),
'fdd0'=>str_repeat("\u{FDD0}",$n),'nested'=>$i.'<p>'.str_repeat('<b>',190).'x'.str_repeat('</b>',190).str_repeat(' y',$n),
'brs'=>$c.str_repeat('<p>A<br>b<br>c<br>d',$n),'tables'=>'<style>td::first-letter{float:left;font-size:30px}</style><table>'.str_repeat('<tr><td>Abc<td>Def',$n).'</table>',
};
$t=microtime(true);try{$r=Papyrus\Papyrus::html($h)->render();$w=implode(' / ',array_slice($r->warnings(),0,2));}catch(\Throwable $e){$w=get_class($e).' '.$e->getMessage();}
printf("%-11s %7d %.2fs %dMB %s\n",$k,$n,microtime(true)-$t,memory_get_peak_usage(true)>>20,substr($w,0,150));

<?php // turns cases into a data provider
ob_start(); $argv[1]=$F=__DIR__.'/all.txt'; 
$W='/home/user/papyrus/.claude/worktrees/agent-a68088351e985e5e3'; require $W.'/vendor/autoload.php';
$t = new class('x') extends Papyrus\Tests\Unit\Paged\FootnoteTestCase { function go($h,$H,$w){ $this->setUp(); return [$this->pages($h,$H,$w), $this->warnings->all()]; } };
$rows=[]; foreach (file($F) as $l) { if(trim($l)==='') continue; [$n,$H,$w,$h]=explode('|',rtrim($l,"\n"),4); [$p,$warn]=$t->go($h,(int)$H,(int)$w); $rows[]=[$n,$H,$w,$h,$p,$warn]; }
usort($rows, fn($a,$b)=>[(int)$a[0]?:99,$a[0]]<=>[(int)$b[0]?:99,$b[0]]);
$q=fn($s)=>str_contains($s,"'")?"'".str_replace("'","\\'",$s)."'":"'$s'";
foreach($rows as [$n,$H,$w,$h,$p,$warn]) { $ps='['.implode(', ',array_map(fn($x)=>$q(implode(' | ',$x)),$p)).']';
 echo "        yield ",$q($n)," => [",$q($h),", $H, $ps",$w!=200||$warn?", $w":'',$warn?', ['.implode(', ',array_map($q,$warn)).']':'',"];\n"; }
file_put_contents(__DIR__.'/provider.txt', ob_get_clean());

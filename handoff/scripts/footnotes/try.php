<?php // cases: file of "name|height|width|html" lines
$W=getenv('W') ?: '/home/user/papyrus/.claude/worktrees/agent-a68088351e985e5e3';
require $W.'/vendor/autoload.php';
$t = new class('x') extends Papyrus\Tests\Unit\Paged\FootnoteTestCase {
  function go($h,$H,$w){ $this->setUp(); return [$this->pages($h,$H,$w), $this->warnings->all(), $this->backend]; } };
foreach (file($argv[1]) as $l) { if (trim($l)===''||$l[0]=='#') continue; [$n,$H,$w,$h]=explode('|',rtrim($l,"\n"),4);
 echo "## $n ($H x $w)\n"; [$p,$warn]=$t->go($h,(int)$H,(int)$w);
 foreach($p as $i=>$x) echo '  ',$i+1,': [',implode(' | ',$x),"]\n"; foreach($warn as $x) echo "  ! $x\n"; }

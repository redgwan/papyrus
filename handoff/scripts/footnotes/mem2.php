<?php
$W='/home/user/papyrus/.claude/worktrees/agent-a68088351e985e5e3'; require $W.'/vendor/autoload.php';
$t = new class('x') extends Papyrus\Tests\Unit\Paged\FootnoteTestCase { function go($h){ $this->setUp(); return $this->document($h,500,400);} };
$n=5000; $t->go('<p>a');
$m=memory_get_usage(); $r=$t->go(str_repeat('<p>a<span class=f>note</span></p>',$n)); gc_collect_cycles(); printf("boxes %d B per note, peak %d MB\n",(memory_get_usage()-$m)/$n,memory_get_peak_usage()/1048576);
$notes=$r[0]->notes->needs->footnotes; $ids=[]; $st=[]; foreach($notes as $x){ $s=[$x->box]; while($b=array_pop($s)){ $st[spl_object_id($b->style)]=1; array_push($s,...$b->children);} } echo count($st)," styles\n";
$be=new Papyrus\Tests\Unit\Paged\RecordingBackend;

<?php
require (getenv('W')?:'/home/user/papyrus/.claude/worktrees/agent-a68088351e985e5e3').'/vendor/autoload.php';
$n=(int)$argv[1]; $l=$argv[2]??''; $h='<style>.f{float:'.($l=='plain'?'none':'footnote').'}'.($l=='nolink'?'':'').'</style>'.str_repeat('<p>a<span class=f>note</span></p>',$n);
$t=microtime(true); $r=Papyrus\Papyrus::html($h)->render(); printf("%d %s %.1fs %d MB %d pages %d bytes\n",$n,$l,microtime(true)-$t,memory_get_peak_usage()/1048576,$r->pageCount(),strlen($r->bytes()));

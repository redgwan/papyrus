<?php // php ident.php worktree > hashes
$W=$argv[1]; require $W.'/vendor/autoload.php';
use Papyrus\Papyrus; use Papyrus\Tests\Unit\Layout\FloatDocuments;
$norm=fn($b)=>md5(preg_replace(['~/(CreationDate|ModDate)\s*\([^)]*\)~','~/ID\s*\[[^\]]*\]~'],'',$b));
$out=function($n,$h,$dir) use($norm){ try { $d=Papyrus::html($h); if($dir&&method_exists($d,'basePath')) $d=$d->basePath($dir); $r=$d->render(); echo $n,' ',$norm($r->bytes()),' ',$r->pageCount(),' ',md5(implode("\n",$r->warnings())),"\n"; } catch(\Throwable $e){ echo $n,' ',get_class($e),"\n"; } };
$files=explode("\n",trim(shell_exec("cd ".escapeshellarg($W)." && find tests examples docs -name '*.html' | sort")));
foreach($files as $f) $out($f,file_get_contents("$W/$f"),dirname("$W/$f"));
for($i=1;$i<=250;$i++) $out("float$i",'<style>@page{size:300px 260px;margin:20px}'.FloatDocuments::STYLE.'</style>'.(new FloatDocuments($i))->make()[0],null);

<?php // argv: root  -> md5 of each rendered document
$R=$argv[1]; require "$R/vendor/autoload.php"; date_default_timezone_set('UTC');
$W=getenv('W'); $files=[...glob("$W/tests/EndToEnd/fixtures/*.html"),...glob("$W/tests/Visual/documents/*.html"),...glob("$W/../../../examples/*.html")];
$docs=[]; foreach($files as $f){$docs[basename($f)]=[file_get_contents($f),dirname($f)];}
if(is_dir("$W/tests/Wpt"))foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$W/tests/Wpt")) as $f)if(preg_match('/\.(html|xht)$/',$f))$docs[substr($f,strlen($W))]=[file_get_contents($f),dirname($f)];
spl_autoload_register(fn($c)=>0); 
for($i=1;$i<=150;$i++){[$h]=(new Papyrus\Tests\Unit\Layout\FloatDocuments($i,size:2+$i%7))->make();$docs["float$i"]=['<style>'.Papyrus\Tests\Unit\Layout\FloatDocuments::STYLE.'@page{size:300px '.(150+$i).'px}</style>'.$h,null];}
$docs['right']=['<style>@page{margin:2cm 1cm 1cm 3cm;@top-left{content:string(a)}}@page:left{margin:2cm 3cm 1cm 1cm}h1{string-set:a content();page-break-before:always}</style>'.str_repeat('<h1>Title</h1><p>'.str_repeat('some text ',900),6),null];
foreach($docs as $n=>[$h,$d]){try{$x=Papyrus\Papyrus::html($h,$d)->created(new DateTimeImmutable('2026-01-01'))->header('<p>H {page}/{pages}')->render();echo $n,' ',md5($x->bytes()),' ',md5(implode('|',$x->warnings())),"\n";}catch(Throwable $e){echo $n,' ',get_class($e),"\n";}}

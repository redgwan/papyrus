<?php // counts words in content streams, wherever they are
require getenv('W').'/vendor/autoload.php';
$pdf=file_get_contents('show.pdf');$c=Papyrus\Tests\EndToEnd\PdfInspector::contents($pdf);
$want=$argv[1];$hex='';foreach(str_split($want) as $ch)$hex.=$ch==='W'?'0039':sprintf('%04X',ord($ch)-ord('0')+0x12);
foreach($c as $p=>$q)if(preg_match_all('/([-\d.]+) ([-\d.]+) Td\s*\n<[0-9A-F]*'.$hex.'/',$q['content'],$m,PREG_SET_ORDER))foreach($m as $x)echo "page $p of ",count($c)," box {$q['box']} at $x[1] $x[2]\n";

<?php require getenv('W').'/vendor/autoload.php';
foreach(['ছোট','স্টিমার','क्षेत्र','“Hello”','A.B. Smith','A, b','É','E'."\u{301}".'t','…','لا تخف','IJssel','(a) x','3rd','- dash','🇧🇩 x'] as $t){
$r=[];foreach([getenv('W')] as $w){$p=Papyrus\Papyrus::html("<style>h1{font-size:10px;string-set:s '[' content(first-letter) ']'}@page{@top-left{content:string(s)}}</style><h1>$t</h1>")->render();file_put_contents('/tmp/claude-0/s/258799677505/scratchpad/dropcaps-review/cf.pdf',$p->bytes());echo $t,' => ',strtok((string)shell_exec('pdftotext '.getenv('R').'/cf.pdf -'),"\n"),"\n";}}

<?php // words and images against chromium; usage: cimg.php cases H [ST]
$s=file_get_contents('cmp1.php');
$s=str_replace('<?php','<?php $GLOBALS["bb"]=function($pdf){$f=tempnam("/tmp","b");file_put_contents($f,$pdf);$o=json_decode(shell_exec("python3 ".getenv("R")."/bb.py $f"),true)?:[];unlink($f);return $o;};',$s);
$s=str_replace('$a=$pl($r->bytes());$b=$pl(file_get_contents("$dir/$k.html.pdf"));','$a=$pl($r->bytes())+$GLOBALS["bb"]($r->bytes());$x=file_get_contents("$dir/$k.html.pdf");$b=$pl($x)+$GLOBALS["bb"]($x);',$s);
$s=str_replace('table{border-spacing:0;font-size:10px;font-family:Ahem}td{padding:0}','table{font-size:10px}h1,h2,h3{font-size:10px;font-weight:normal}b,th{font-weight:normal}pre{font:10px/10px Ahem}caption{font-size:10px}font{font-size:10px!important}',$s);$s=str_replace('body{orphans:1;widows:1;margin:0 300px;','body{orphans:1;widows:1;margin:0 200px;',$s);
file_put_contents('cimg_run.php',$s);

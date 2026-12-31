<?php require getenv('W').'/vendor/autoload.php';[$_,$f,$p]=$argv;$pdf=file_get_contents($f);use Papyrus\Tests\EndToEnd\PdfInspector as I;$q=I::pages($pdf)[$p];$H=$q['height'];
foreach($q['words'] as $w)printf("%s %.2f,%.2f - %.2f,%.2f\n",$w['text'],$w['x0']/.75-1500,$w['y0']/.75-200,$w['x1']/.75-1500,$w['y1']/.75-200);
preg_match_all('/([\d.]+ [\d.]+ [\d.]+) rg\s+((?:-?[\d.]+ -?[\d.]+ -?[\d.]+ -?[\d.]+ re\s+)+)f/',I::contents($pdf)[$p]['content'],$m,PREG_SET_ORDER);
foreach($m as $x){if($x[1]==='0 0 0')continue;$c=array_map(floatval(...),explode(' ',$x[1]));[$a,$b,$w,$h]=array_map(floatval(...),explode(' ',trim($x[2])));printf("float %d: %.2f,%.2f - %.2f,%.2f\n",round($c[1]*255)*256+round($c[2]*255),$a/.75-1500,($H-$b-$h)/.75-200,($a+$w)/.75-1500,($H-$b)/.75-200);}

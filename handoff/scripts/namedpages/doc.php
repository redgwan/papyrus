<?php require getenv('W').'/vendor/autoload.php';
$c=(new ReflectionClassConstant(Papyrus\Tests\Unit\Layout\PageWidthFuzzTest::class,'CLEAR'))->getValue();
$s=(int)$argv[1]; [$h]=(new Papyrus\Tests\Unit\Layout\FloatDocuments($s,$c,2+$s%7))->make(); echo substr($h,0,1500),"\n";
$r=new Random\Randomizer(new Random\Engine\Mt19937($s)); for($i=0;$i<6;$i++)echo 10*$r->getInt(4,30),"x",$r->getInt(21,160)," ";

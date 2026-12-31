<?php $t=fn($a,$b,$s='')=>"<div style='width:350px'><table style='$s'><tr><td>$a</td><td>$b</td></tr></table></div>";
$f=fn($x)=>"<div style='width:208px'>$x</div>";
$T=fn($s)=>"<table style='$s;width:208px'><tr><td>C1xx</td></tr></table>";
return ['nofloat'=>$t($f('A1xx')."<p>B1xx B2xx B3xx B4xx B5xx</p>",$T('')),'float'=>$t($f('A1xx')."<p>B1xx B2xx B3xx B4xx B5xx</p>",$T('float:left')),'floatR'=>$t($f('A1xx')."<p>B1xx B2xx B3xx B4xx B5xx</p>",$T('float:right')),'float-in-float'=>"<div style='width:100px'><div style='float:left'>".$T('float:right')."</div></div><p style='clear:both'>D1</p>"];

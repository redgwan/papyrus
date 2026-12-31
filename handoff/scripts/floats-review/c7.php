<?php $t=fn($a,$b,$s='')=>"<div style='width:350px'><table style='$s'><tr><td>$a</td><td>$b</td></tr></table></div>";
$f=fn($s,$x)=>"<div style='float:$s;width:208px'>$x</div>";$d=fn($x)=>"<div style='width:208px'>$x</div>";
return ['float'=>$t($f('right','A1xx').'<p>B1xx B2xx B3xx</p>',$f('right','C1xx')),'block'=>$t($d('A1xx').'<p>B1xx B2xx B3xx</p>',$d('C1xx')),
'nested-table'=>$t($f('right','A1xx').'<p>B1xx B2xx B3xx B4xx B5xx</p>',"<table style='float:right;width:208px'><tr><td>C1xx</td></tr></table>"),
'float-in-div'=>$t("<div>".$f('right','A1xx').'</div><p>B1xx B2xx B3xx</p>',$f('right','C1xx'))];

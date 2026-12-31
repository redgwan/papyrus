<?php $l=fn($n,$p='L')=>implode('<br>',array_map(fn($i)=>$p.$i,range(10,9+$n)));
$f=fn($s,$c)=>"<div style='$s'>$c</div>";
return [ // pages of 100px
'img-end'=>"<p>".$l(7)."</p>".$f('float:left;width:50px;height:50px;break-inside:avoid','F1')."<p>".$l(12,'M')."</p>",
'text-float-end'=>"<p>".$l(7)."</p>".$f('float:left;width:50px',$l(6,'F'))."<p>".$l(12,'M')."</p>",
'cols'=>$f('float:left;width:45%',$l(25,'A')).$f('float:right;width:45%',$l(13,'B')).$f('clear:both;margin-top:10px','C1')."<p>D1</p>",
'cols-ov'=>"<p>X1</p>".$f('overflow:hidden;border:1px solid;display:flow-root',$f('float:left;width:45%',$l(25,'A')).$f('float:right;width:45%',$l(13,'B')))."<p>D1</p>",
'totals'=>"<p>".$l(8)."</p>".$f('float:right;width:100px;break-inside:avoid',$l(4,'T')).$f('clear:both','').'<p>E1</p>',
'heading-float'=>"<p>".$l(8)."</p><h2 style='font:10px/10px Ahem;margin:0;break-after:avoid'>H1</h2><p>".$f('float:left;width:50px;height:30px;break-inside:avoid','F1').$l(3,'M')."</p>",
'avoid-around'=>"<p>".$l(7)."</p><div style='break-inside:avoid'>".$f('float:left;width:50px;height:40px','F1')."<p>M1</p></div><p>E1</p>",
'clear-after-split'=>"<p>".$l(7)."</p>".$f('float:left;width:50px',$l(9,'F'))."<p>M1</p><p style='clear:left'>E1</p>",
'margin-end'=>"<p>".$l(7)."</p>".$f('float:left;width:50px;height:20px;margin-bottom:15px','F1')."<p>".$l(12,'M')."</p>",
'cell'=>"<table style='width:100%'><tr><td>".$f('float:left;width:50px',$l(13,'F')).$l(4,'M')."</td><td>".$l(12,'N')."</td></tr></table>",
'rows'=>"<table style='width:100%'>".implode('',array_map(fn($i)=>"<tr><td>".$f('float:left;width:50px;height:25px',"F$i")."A$i</td><td>B$i</td></tr>",range(1,9)))."</table>",
'li'=>"<ul style='list-style:none'>".implode('',array_map(fn($i)=>"<li style='overflow:hidden;display:flow-root'>".$f('float:left;width:50px;height:30px;break-inside:avoid',"F$i")."A$i</li>",range(1,9)))."</ul>",
'forced'=>$f('float:left;width:50px',$l(15,'F'))."<p>A1</p><p style='break-before:page'>B1</p><p>C1</p>",
'last-float'=>"<p>A1</p>".$f('float:left;width:50px',$l(25,'F')),
'orph'=>"<p>".$l(8)."</p>".$f('float:left;width:50px;orphans:3;widows:2',$l(4,'F'))."<p>".$l(5,'M')."</p>",
'widow'=>"<p style='widows:3'>".$l(8).$f('float:left;width:50px;height:15px;','F1').'<br>'.$l(4,'M')."</p>",
];

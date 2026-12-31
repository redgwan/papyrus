<?php $w=fn($x)=>"<div style='width:200px'>$x</div>";
$P=$w("<div style='float:right;width:110px'>A00x A01x</div><div style='float:left;margin:0 0 10px 10px;margin-bottom:-20px;clear:right;border:1px solid;padding:4px'>A02 A03xx</div><div style='border:1px solid;padding:4px'>A05x A06x A07xxxx A08</div>");
return ['86'=>$P,'86-noclear'=>str_replace('clear:right;','',$P),'86-noneg'=>str_replace('margin-bottom:-20px;','',$P),
'86b'=>$w("<div style='float:right;width:110px;height:20px'>A00x</div><div style='padding:5px'>A05x A06x A07xxxx A08</div>"),
'86c'=>$w("<div style='float:right;width:110px;height:20px'>A00x</div><div style='float:left;width:50px;height:20px;clear:right;margin-bottom:-20px'>A02</div><div style='padding:5px'>A05x A06x A07xxxx A08</div>"),
'8'=>$w("<div style='float:left;height:40px;width:50px'>A1</div><div style='clear:both'><div style='float:left;width:70px;height:20px'>A23x</div><div style='clear:right;margin:5px 0'></div></div><div style='margin:20px 0'>A27xx</div>"),
'8b'=>$w("<div style='float:left;height:40px;width:50px'>A1</div><div style='clear:both'><div style='float:left;width:70px;height:20px'>A23x</div></div><div style='margin:20px 0'>A27xx</div>"),
'8c'=>$w("<div style='float:left;height:40px;width:50px'>A1</div><div style='clear:both'></div><div style='margin:20px 0'>A27xx</div>"),
'8d'=>$w("<div style='clear:both'><div style='float:left;width:70px;height:20px'>A23x</div><div style='clear:right;margin:5px 0'></div></div><div style='margin:20px 0'>A27xx</div>"),
'34'=>$w("<div style='float:left;width:50px;height:60px'>A1</div><div>B1</div><div style='margin:20px 0 10px;margin-top:-20px;clear:left'><div style='float:left;margin-top:-10px;clear:right'>A60</div></div><div>A63</div>"),
'34b'=>$w("<div style='float:left;width:50px;height:60px'>A1</div><div>B1</div><div style='margin:0 0 10px;clear:left'></div><div>A63</div>"),
'34c'=>$w("<div style='float:left;width:50px;height:60px'>A1</div><div>B1</div><div style='margin:10px 0 20px;clear:left'></div><div>A63</div>"),
'34d'=>$w("<div style='float:left;width:50px;height:60px'>A1</div><div>B1</div><div style='margin-top:-10px;margin-bottom:10px;clear:left'></div><div>A63</div>"),
];

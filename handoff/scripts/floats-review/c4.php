<?php $f="<div style='float:left;width:50px;height:60px'>A1</div>";
return [
'cl-mb'=>"$f<div style='clear:both;margin-bottom:20px'></div><p>B1</p>",
'cl-m'=>"$f<div style='clear:both;margin:20px 0'></div><p>B1</p>",
'cl-m-p'=>"$f<div style='clear:both;margin:20px 0'></div><p style='margin:10px 0'>B1</p>",
'cl-mb-p30'=>"$f<div style='clear:both;margin-bottom:20px'></div><p style='margin:30px 0'>B1</p>",
'cl-mt'=>"$f<div style='clear:both;margin-top:20px'></div><p>B1</p>",
'cl-mb-end'=>"<div style='border:1px solid'>$f<div style='clear:both;margin-bottom:20px'></div></div><p>B1</p>",
'cl-mb-end2'=>"<div>$f<div style='clear:both;margin-bottom:20px'></div></div><p>B1</p>",
'cl-after-text'=>"$f<p style='margin-bottom:10px'>X1</p><div style='clear:both;margin:5px 0 25px'></div><p>B1</p>",
'cl-br'=>"$f<p>X1</p><p style='clear:both;margin-bottom:20px'></p><p>B1</p>",
'cl-two'=>"$f<div style='clear:both;margin-bottom:20px'></div><div style='clear:both;margin-bottom:30px'></div><p>B1</p>",
'cl-nothing'=>"<p>X1</p><div style='clear:both;margin-bottom:20px'></div><p>B1</p>",
'cl-nested'=>"$f<div style='clear:both;margin-bottom:20px'><div style='margin:5px 0 8px'></div></div><p>B1</p>",
'cl-top'=>"<div>$f<div style='margin-top:10px'><div style='clear:both;margin-bottom:20px'></div></div></div><p>B1</p>",
];

<?php $b=fn($s,$c='')=>"<div style='$s'>$c</div>";
return [
'fblock-in-float'=>"<div style='float:left'><div style='float:left'>A1xx</div><p>B1xx B2xx</p></div>",
'cell-float-p'=>"<table><tr><td><div style='float:left;width:50px;height:30px'>A1</div><p>B1xx B2xx</p></td><td>C1</td></tr></table>",
'cell-float-text'=>"<table><tr><td><div style='float:left;width:50px;height:30px'>A1</div>B1xx B2xx</td><td>C1</td></tr></table>",
'cell-float-right-p'=>"<table><tr><td><div style='float:right;width:50px;height:30px'>A1</div><p>B1xx B2xx</p><p>D1xx D2xx D3</p></td><td>C1</td></tr></table>",
'cell-float-heading'=>"<table><tr><td><div style='float:left;width:50px;height:30px'>A1</div><div><p>B1xx B2xx</p><p>D1xx</p></div></td><td>C1</td></tr></table>",
'float-br'=>"<div style='float:left'><div style='float:left;width:50px'>A1</div>B1xx<br>B2xxxxxx</div>",
'float-ctx'=>"<div style='float:left'><div style='float:left;width:50px'>A1</div><div style='overflow:clip;display:flow-root'>B1xx B2xx</div></div>",
'float-float-clear'=>"<div style='float:left'><div style='float:left;width:50px'>A1</div><div style='float:left;clear:left'>B1xx B2</div><p style='clear:both'>C1xxxxx C2</p></div>",
'float-p-p'=>"<div style='float:left'><p>A1xx</p><div style='float:left;width:50px'>B1</div><p>C1xx</p><div style='float:right;width:50px'>D1</div><p>E1xxxxxx E2</p></div>",
'logo-in-float'=>"<div style='float:right'><div style='float:left;width:40px;height:40px'>A1</div><div><p>B1x B2x</p><p>C1x C2x C3x</p></div></div>",
'nestedtable'=>"<div style='float:left'><div style='float:left;width:50px'>A1</div><table><tr><td>B1xx B2xx</table></div>",
];

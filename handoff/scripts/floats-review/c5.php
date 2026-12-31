<?php $o=fn($x)=>"<style>ol{margin:0;padding-left:60px;list-style:none}li::marker{content:'Z9'}</style>$x"; $f="<div style='float:left;width:50px;height:25px'>A1xxx</div>";
$o=fn($x)=>"<style>ol{margin:0;padding-left:60px}</style>$x";
return ['own'=>$o("<ol><li>{$f}B1</li><li>C1</li></ol>"),'own-block-p'=>$o("<ol><li>$f<p>B1</p></li><li>C1</li></ol>"),'outside'=>$o("$f<ol><li>B1</li></ol>")];

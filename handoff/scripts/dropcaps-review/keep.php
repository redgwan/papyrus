<?php require getenv('W').'/vendor/autoload.php';
$T='Morning came slowly to the harbour town and the boats that had waited all night for the tide began to stir on their ropes while a baker opened her shutters and two gulls argued over bread.';
$C=['p'=>"<p class=c>$T</p>",'div'=>"<div class=c><p>$T</p></div>",'li'=>"<ul><li class=c>$T</li></ul>",'td'=>"<table><tr><td class=c>$T</table>",'tdmid'=>"<table><tr><td style='vertical-align:middle' class=c>$T<td>x</table>",'root'=>"<div style='display:flow-root'><p class=c>$T</p></div>",
'float'=>"<div style='float:right;width:40px;height:100px;background:#eee'></div><p class=c>$T</p>",'infl'=>"<div style='float:left'><p class=c>$T</p></div>",'bq'=>"<blockquote style='padding-top:10px;border:1px solid'><p class=c>$T</p></blockquote>",'h'=>"<h2 style='break-after:avoid'>Head</h2><p class=c>$T</p>",
'short'=>"<p class=c>Two words</p><p>$T</p>",'two'=>"<p class=c>Two words</p><p class=c>$T</p>",'colp'=>"<p class=c style='padding-top:15px;background:#eee'>$T</p>",'capspan'=>"<p><b class=q>M</b>".substr($T,1)."</p>",'br'=>"<p class=c>One<br>two<br>three<br>four<br>five</p>"];
$O=getenv('R').'/k';@mkdir($O);
foreach($C as $k=>$h) for($n=0;$n<=12;$n++){
 $s='<style>@page{size:300px 300px;margin:30px}body{margin:0;font-size:12px;line-height:20px}p,ul,li,h2,blockquote{margin:0;font-size:12px;line-height:20px;orphans:1;widows:1}td{padding:0}.c::first-letter,.q{float:left;font-size:60px;line-height:60px}</style>';
 $r=Papyrus\Papyrus::html($s.'<p>'.str_repeat('x<br>',$n).'</p>'.$h)->render();file_put_contents("$O/$k-$n.pdf",$r->bytes());}

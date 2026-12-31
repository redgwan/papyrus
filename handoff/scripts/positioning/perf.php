<?php
require getenv('ROOT').'/vendor/autoload.php';
$css='<style>body{font-size:11px} td{border:1px solid #999;padding:2px} table{border-collapse:collapse;width:100%} .f{float:left;width:80px;height:40px;background:#ccc}</style>';
$rows=static function($n){$h='<table><thead><tr><th>a</th><th>b</th><th>c</th></tr></thead>';for($i=0;$i<$n;$i++)$h.="<tr><td>row $i</td><td>some words here to <b>wrap</b> a little</td><td>".($i*7)."</td></tr>";return $h.'</table>';};
$text=static function($n){$h='';for($i=0;$i<$n;$i++)$h.="<h3>Heading $i</h3><p>Lorem ipsum <span style=\"color:red\">dolor sit</span> amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore <a href=\"#x\">et dolore</a> magna aliqua. Ut enim ad minim veniam.</p><div class=f></div><p>Quis nostrud exercitation.</p>";return $h;};
$html = match($argv[1]) { 'table' => $css.$rows(600), 'text' => $css.$text(250), 'small' => $css.'<p>Hello</p>' };
$r = Papyrus\Papyrus::html($html)->render();
if (isset($argv[2])) echo $argv[1].' '.memory_get_peak_usage(true)."\n";

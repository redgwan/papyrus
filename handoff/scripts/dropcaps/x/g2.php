<?php
require $argv[1].'/vendor/autoload.php';
$css = '<style>p::first-letter{float:left;font-size:48px;line-height:40px} [dir=rtl]::first-letter{float:right} .i::first-letter{float:none}
 .c{counter-increment:k} .c::before{content:counter(k) ". "}</style>';
foreach (['num' => '<p dir=rtl>שלום 2024 עולם</p>', 'rtllat' => '<p dir=rtl>Test محمد</p>', 'ltrar' => '<p>محمد reads books</p>', 'ltrar2' => '<p>محمد علي reads books</p>',
 'ar' => '<p dir=rtl>محمد يقرأ كتابا</p>', 'rtlnum2' => '<p dir=rtl>123 محمد كتاب</p>', 'counter' => '<p class=c>First</p>', 'counteri' => '<p class="c i">First</p>', 'bsp' => '<p><b>A </b>tree</p>',
 'nbsp' => '<p>&nbsp;Hello there</p>', 'ideo' => '<p>&#x3000;Hello there</p>', 'sc' => '<p dir=rtl class=i><b>שלום 2024</b> עולם</p>'] as $n => $h) {
  $r = Papyrus\Papyrus::html($css.$h)->render(); $r->save("$argv[2]/$n.pdf"); if ($r->warnings()) print_r($r->warnings());
}

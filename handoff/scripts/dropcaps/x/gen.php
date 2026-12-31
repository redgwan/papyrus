<?php
require $argv[1].'/vendor/autoload.php';
$css = '<style>p::first-letter{float:left;font-size:48px;line-height:40px} .i::first-letter{float:none}</style>';
$t = 'came slowly to the harbour town and the boats that had waited all night for the tide began to stir';
foreach (['latin' => "<p>Morning $t</p>", 'two' => "<p>Before it.</p><p>Morning $t</p><p>After it.</p>", 'quote' => '<p>“Come in,” she said</p>',
  'one' => '<p>A tree stood here and there</p>', 'onewrap' => '<p>One</p><p>A tree stood</p>', 'inline' => '<p class=i>Morning came</p>', 'bn' => '<p>ছোট নদীর ধারে</p>', 'hi' => '<p>स्त्री और पुरुष</p>', 'plainpath' => '<p style="letter-spacing:2px">Morning came</p>', 'div' => "<h1>Title</h1><p>Morning $t</p>"] as $n => $h) {
  Papyrus\Papyrus::html($css.$h)->render()->save("$argv[2]/$n.pdf");
}

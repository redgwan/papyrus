<?php
require $argv[1].'/vendor/autoload.php';
require $argv[1].'/tests/EndToEnd/PdfInspector.php';
foreach (['<p dir=rtl>محمد</p>', '<style>p::first-letter{color:red}</style><p dir=rtl>محمد</p>', '<p dir=rtl>م</p>'] as $h) {
  $p = Papyrus\Papyrus::html($h)->render()->bytes();
  echo Papyrus\Tests\EndToEnd\PdfInspector::contents($p)[0]['content'], "\n=====\n";
}

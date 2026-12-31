<?php
require $argv[1].'/vendor/autoload.php';
require $argv[1].'/tests/EndToEnd/PdfInspector.php';
foreach (['<p>محمد and more</p>','<style>p::first-letter{color:red}</style><p>محمد and more</p>'] as $h) {
  echo Papyrus\Tests\EndToEnd\PdfInspector::contents(Papyrus\Papyrus::html($h)->render()->bytes())[0]['content'], "\n====\n";
}

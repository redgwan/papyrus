<?php
require $argv[1].'/vendor/autoload.php';
require $argv[1].'/tests/EndToEnd/PdfInspector.php';
$h='<style>body{margin:0;font-size:12px} p::first-letter { padding: 0 15px; color:red }</style><p dir="rtl"><b>"</b>שלום</p>';
$p=Papyrus\Papyrus::html($h)->render()->bytes();
echo Papyrus\Tests\EndToEnd\PdfInspector::contents($p)[0]['content'];
print_r(Papyrus\Tests\EndToEnd\PdfInspector::pages($p)[0]['words']);

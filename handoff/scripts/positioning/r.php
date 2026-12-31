<?php
require getenv('R').'/vendor/autoload.php';
$pdf = Papyrus\Papyrus::html(file_get_contents($argv[1]))->render();
file_put_contents($argv[2], $pdf->bytes());
foreach ($pdf->warnings() as $w) echo "W: $w\n";

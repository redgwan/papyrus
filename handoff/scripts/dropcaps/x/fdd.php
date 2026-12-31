<?php
require $argv[1].'/vendor/autoload.php';
foreach (["<p>a\u{FDD0}b</p>", "<p>a\u{FFFD}b</p>", "<p>a\u{FDD1}b</p>"] as $h) {
 foreach ([null, Papyrus\PdfA::A2u] as $a) { try { $d = Papyrus\Papyrus::html($h); if ($a) $d->pdfA($a); $r = $d->render(); echo json_encode($r->warnings()), " ", trim(shell_exec("printf %s ".escapeshellarg(base64_encode($r->bytes()))." | base64 -d | pdftotext - - | od -An -tx1")), "\n"; } catch (Exception $e) { echo $e->getMessage(), "\n"; } }
}

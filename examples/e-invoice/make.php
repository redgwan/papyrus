<?php

declare(strict_types=1);

/*
 * Makes a Factur-X / ZUGFeRD invoice from any HTML file and its CII XML.
 *
 *   php examples/e-invoice/make.php [invoice.html invoice.xml "EN 16931" out.pdf]
 */

require __DIR__.'/../../vendor/autoload.php';

use Papyrus\EInvoice\FacturXProfile;
use Papyrus\Papyrus;

[$html, $xml, $profile, $out] = array_slice($argv, 1) + [
    __DIR__.'/invoice.html', __DIR__.'/factur-x.xml', 'EN 16931', 'invoice.pdf',
];
$result = Papyrus::file($html)
    ->facturX((string) file_get_contents($xml), FacturXProfile::from($profile))
    ->created(new DateTimeImmutable('2026-12-15T00:00:00Z'))
    ->render();
$result->save($out);
foreach ($result->warnings() as $warning) {
    echo "$warning\n";
}
echo "Wrote $out\n";

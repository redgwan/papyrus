<?php

declare(strict_types=1);

// Renders one table of as many rows as asked, six cells each, and prints what it cost, as JSON.

use Papyrus\Papyrus;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$rows = (int) ($argv[1] ?? 1);
$html = '<!DOCTYPE html><style>
    @page { margin: 15mm; @bottom-center { content: "Page " counter(page) " of " counter(pages) } }
    body { margin: 0; font-size: 9pt }
    table { width: 100%; border-collapse: collapse }
    th, td { border: 1px solid #999; padding: 3px 5px }
    .n { text-align: right }
    </style><title>Benchmark</title><table>
    <thead><tr><th>No</th><th>Item</th><th>Description</th><th>Quantity</th><th>Price</th><th>Amount</th></tr></thead>
    <tfoot><tr><td colspan="5">Carried over</td><td class="n">see last page</td></tr></tfoot><tbody>';
for ($row = 1; $row <= $rows; $row++) {
    $quantity = $row % 17 + 1;
    $price = $row % 230 + 0.5;
    $html .= sprintf(
        '<tr><td>%d</td><td>Item %05d</td><td>Oak board number %d, planed on both sides and oiled</td><td class="n">%d</td><td class="n">%.2f</td><td class="n">%.2f</td></tr>',
        $row, $row * 37 % 99991, $row, $quantity, $price, $quantity * $price,
    );
}
$html .= '</tbody></table>';

$start = hrtime(true);
$result = Papyrus::html($html)->render();

echo json_encode([
    'pages' => $result->pageCount(),
    'warnings' => $result->warnings(),
    'seconds' => (hrtime(true) - $start) / 1e9,
    'megabytes' => memory_get_peak_usage(true) / 1048576,
    'limit' => ini_get('memory_limit'),
]);

<?php

declare(strict_types=1);

// Renders a text report of as many pages as asked and prints what it cost, as JSON.

use Papyrus\Papyrus;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$pages = (int) ($argv[1] ?? 1);
$sentence = 'The survey of section %d, paragraph %d, found the banks stable and the water clear, with no new damage to report since the last visit in spring. ';
$html = '<!DOCTYPE html><style>
    @page { margin: 20mm; @bottom-center { content: "Page " counter(page) " of " counter(pages) } }
    body { margin: 0; font-size: 10pt; line-height: 1.4 }
    section + section { break-before: page }
    </style><title>Benchmark</title>';
for ($page = 1; $page <= $pages; $page++) {
    $html .= "<section><h1>Section $page</h1>";
    for ($paragraph = 1; $paragraph <= 8; $paragraph++) {
        $html .= '<p>'.str_repeat(sprintf($sentence, $page, $paragraph), 3).'</p>';
    }
    $html .= '</section>';
}

$start = hrtime(true);
$result = Papyrus::html($html)->render();

echo json_encode([
    'pages' => $result->pageCount(),
    'warnings' => $result->warnings(),
    'seconds' => (hrtime(true) - $start) / 1e9,
    'megabytes' => memory_get_peak_usage(true) / 1048576,
    'limit' => ini_get('memory_limit'),
]);

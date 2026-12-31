<?php

declare(strict_types=1);

/*
 * Compares pages with those Chromium prints: how many there are, their sizes, and which words stand
 * where on them. The cases are about named pages and pages of different width. A measuring tool,
 * which no test needs:
 *
 *   php tools/compare-pages.php [CASE...]
 *
 * It needs node with playwright, pdftotext, and in PAPYRUS_CHROMIUM the path of a browser if
 * playwright has none of its own. docs/adr/0028-named-pages.md explains the differences.
 */

use Papyrus\Papyrus;
use Papyrus\Tests\EndToEnd\PdfInspector;

require dirname(__DIR__).'/vendor/autoload.php';

$text = static fn (int $words, string $letter = 'w'): string => implode(' ', array_map(static fn (int $i): string => $letter.$i, range(1, $words)));
$rows = static fn (int $count, string $words): string => implode('', array_map(static fn (int $i): string => "<tr><td>r$i<td>".str_replace('#', (string) $i, $words), range(1, $count)));
$narrowLeft = '<style>@page :left { margin-left: 120px }</style>';
$sides = '<style>@page :left { @top-left { content: "L" } } @page :right { @top-left { content: "R" } }</style>';
$cases = [
    // Names
    'siblings' => '<p>one<p class=a>two<p class=a>three<p>four',
    'first' => '<p class=a>one<p>two',
    'last' => '<p>one<p class=a>two',
    'body' => '<style>body { page: a }</style><p>one<p>two',
    'html' => '<style>html { page: a }</style><p>one<p>two',
    'nested' => '<div class=a><p>one</p><div class=b><p>two</p></div><p>three</p></div><p>five',
    'auto' => '<div class=a><p>one</p><p style="page:auto">two</p></div>',
    'first child' => '<p>one</p><div class=a><p class=b>two</p><p>three</p></div>',
    'last child' => '<div class=a><p>one</p><p class=b>two</p></div><p class=b>three',
    'deep' => '<div><div><p>one</p><div><div><p class=a>two</p></div></div></div></div><p>three',
    'case' => '<p style="page:A">one<p class=a>two',
    'unknown name' => '<p>one<p style="page:zzz">two',
    'inherit' => '<div class=a><p>one</p></div><div class=a><p style="page:inherit">two</p></div>',
    'heading kept with it' => '<h1 style="break-after:avoid">h</h1><p class=a>two',
    'avoid around' => '<div style="break-inside:avoid"><p>one</p><p class=a>two</p></div>',
    'break of its own' => '<p>one<p class=a style="break-before:page">two<p class=a style="break-before:page">three',
    'empty' => '<p>one</p><div class=a></div><p>two',
    'anchor before' => '<p>one</p><section style="break-before:page"><a id=x></a><div class=a>two</div></section>',
    'inline' => '<p>one <span class=a>two</span></p><p>three',
    'float with it' => '<p>one<div class=a style="float:left">two</div><p>three',
    'inside a float' => '<p>one</p><div style="float:left"><p>two</p><p class=a>three</p></div><p>four',
    'list items' => '<ul style="list-style:none"><li>one<li class=a>two<li>three</ul>',
    'margins' => '<p style="margin-bottom:30px">one<p class=a style="margin-top:40px">two',
    'padding around' => '<div style="padding:10px;border:1px solid"><p>one</p><p class=a>two</p></div>',
    'long' => '<p>one</p><div class=a>'.$text(150).'</div><p>two',
    // Tables
    'table' => '<p>one<table class=a><tr><td>two</table><p>three',
    'caption' => '<p>one<table class=a><caption>cap</caption><tr><td>two</table><p>three',
    'row' => '<table><tr><td>one<tr class=a><td>two<tr><td>three</table>',
    'row with header' => '<table><thead><tr><th>h<tbody><tr><td>one<tr class=a><td>two<tr><td>three</table>',
    'row group' => '<table><tbody><tr><td>one<tbody class=b><tr><td>two</table>',
    'cell' => '<table><tr><td class=a>one<td>two</table><p>three',
    'inside a cell' => '<table><tr><td><p>one</p><p class=a>two</p></table>',
    // Selectors
    'name and first' => '<style>@page a:first { margin-top: 60px } @page :first { margin-top: 80px }</style><p class=a>one<p class=b>two<p class=a>three',
    'name before first' => '<style>@page :first { margin-left: 60px } @page a { margin-left: 40px }</style><p class=a>one<p>two',
    'name and side' => '<style>@page a:left { margin-left: 60px } @page a { margin-left: 40px } @page :left { margin-left: 90px }</style><p>one<p class=a>two<p class=b>three<p>four',
    'list' => '<style>@page a, b { margin-left: 60px }</style><p class=a>one<p class=b>two<p>three',
    'important' => '<style>@page a { margin-left: 60px } @page { margin-left: 40px !important }</style><p class=a>one',
    'later wins' => '<style>@page a { margin-left: 60px } @page a { margin-left: 40px }</style><p class=a>one',
    'margin boxes' => '<style>@page { @top-center { content: "all" } } @page a { @top-center { content: none } } @page b { @top-center { content: "bee" counter(page) } }</style><p>one<p class=a>two<p class=b>three',
    'page numbers' => '<style>@page { @bottom-right { content: counter(page) "/" counter(pages) } }</style><p>one<p class=a>two<p class=b>three',
    'vw' => '<style>@page :first { size: 600px 200px; margin: 0 }</style><div style="width:50vw"><div style="width:50px;margin-left:auto">x</div></div>',
    'page-orientation' => '<style>@page a { page-orientation: rotate-left }</style><p>one<p class=a>two',
    'tiny' => '<style>@page a { size: 30px 30px; margin: 5px }</style><p>one<p class=a>two',
    'large margins' => '<style>@page a { margin: 500px }</style><p>one<p class=a>two',
    'percentage margins' => '<style>@page a { margin: 10% }</style><p>one<p class=a>two',
    // Different widths
    'text' => "$narrowLeft<p>".$text(200),
    'text and orphans' => "$narrowLeft<style>p { orphans: 3; widows: 3 }</style>".implode('', array_map(static fn (string $letter): string => '<p>'.$text(33, $letter).'</p>', range('a', 'f'))),
    'justified text' => "$narrowLeft<p style=\"text-align:justify\">".$text(150),
    'centred text' => "$narrowLeft<p style=\"text-align:center\">".$text(150),
    'preformatted' => "$narrowLeft<pre style=\"margin:0;font:inherit\">".implode("\n", range(100, 130)).'</pre>',
    'percentage width' => "$narrowLeft<div style=\"width:50%\">".$text(100).'</div>',
    'percentage padding' => "$narrowLeft<div style=\"padding:0 10%\">".$text(100).'</div>',
    'items' => "$narrowLeft<ul style=\"list-style:none;padding-left:30px\"><li>".$text(60, 'a').'<li>'.$text(60, 'b').'</ul>',
    'long table' => "$narrowLeft<table>".$rows(20, 'some text here #').'</table>',
    'whole table' => "$narrowLeft<table style=\"width:100%\">".$rows(20, 'some text here #').'</table>',
    'split cell' => "$narrowLeft<table style=\"width:100%;table-layout:fixed\"><tr><td>".$text(60, 'a').'<td>'.$text(70, 'b').'</table>',
    'float left' => "$narrowLeft<div style=\"float:left;width:60px\">".$text(30, 'f').'</div>'.$text(80),
    'float right' => "$narrowLeft<div style=\"float:right;width:60px\">".$text(30, 'f').'</div>'.$text(80),
    'float of a percentage' => "$narrowLeft<div style=\"float:left;width:40%\">".$text(40, 'f').'</div>'.$text(60),
    // Sides
    'break to the left' => "$sides<p>one<p style=\"break-before:left\">two",
    'break to the right' => "$sides<p>one<p style=\"break-before:right\">two",
    'first is left' => "$sides<p style=\"break-before:left\">one<p style=\"break-before:page\">two",
    'blank' => '<style>@page :blank { @top-left { content: "BLANK" } }</style><p>one<p style="break-before:right">two',
    'right to left' => "$sides<style>html { direction: rtl }</style><p>one<p style=\"break-before:page\">two",
];
$wanted = array_slice($_SERVER['argv'], 1);
$cases = $wanted === [] ? $cases : array_intersect_key($cases, array_flip($wanted));

$font = dirname(__DIR__).'/tests/Wpt/web-platform-tests/fonts/Ahem.ttf';
$style = '<!DOCTYPE html><meta charset=utf-8><style>@page { size: 300px 200px; margin: 20px; font: 10px/20px Ahem } @page a { size: 400px 200px } @page b { size: 200px 300px }
    @font-face { font-family: Ahem; src: url(file://'.$font.') }
    body, p, h1 { margin: 0; font: 10px/20px Ahem } table { border-spacing: 0; font: inherit } td, th { vertical-align: top; text-align: left; font-weight: normal; padding: 1px }
    .a { page: a } .b { page: b }</style>';
$directory = sys_get_temp_dir().'/papyrus-pages-'.getmypid();
mkdir($directory);
$bodies = array_values($cases);
foreach ($bodies as $i => $body) {
    file_put_contents("$directory/$i.html", $style.$body);
}
passthru('node '.escapeshellarg(__DIR__.'/compare-floats.js').' '.escapeshellarg($directory));

/** @return list<string> of every page its size, and the words with the pixel each starts at */
$pages = static fn (string $pdf): array => array_map(static function (array $page): string {
    $words = array_map(static fn (array $word): string => sprintf('%s@%d,%d', $word['text'], round($word['x0'] / 0.75), round($word['y0'] / 0.75)), $page['words']);
    // Papyrus paints margin boxes and floats in another order.
    sort($words);

    return sprintf('%d×%d %s', round($page['width'] / 0.75), round($page['height'] / 0.75), implode(' ', $words));
}, PdfInspector::pages($pdf));

$same = 0;
foreach (array_map(null, array_keys($cases), $bodies) as $i => [$name, $body]) {
    $theirs = is_file("$directory/$i.html.pdf") ? $pages((string) file_get_contents("$directory/$i.html.pdf")) : ['not printed'];
    $ours = $pages(Papyrus::html($style.$body)->font('Ahem', $font)->render()->bytes());
    if ($ours === $theirs) {
        $same++;

        continue;
    }
    echo "$name\n";
    for ($page = 0; $page < max(count($ours), count($theirs)); $page++) {
        [$one, $other] = [$ours[$page] ?? 'no page', $theirs[$page] ?? 'no page'];
        echo $one === $other ? '' : sprintf("  %d Papyrus  %s\n    Chromium %s\n", $page + 1, mb_strimwidth($one, 0, 150, '…'), mb_strimwidth($other, 0, 150, '…'));
    }
}
array_map(unlink(...), glob("$directory/*") ?: []);
rmdir($directory);
echo "$same of ".count($cases)." cases are the same\n";

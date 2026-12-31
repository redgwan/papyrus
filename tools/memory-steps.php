<?php

declare(strict_types=1);

/*
 * Measures how much memory grows between two checks of Budget. It must stay well below the part
 * of memory_limit that Budget keeps free, or a document could end in PHP's own memory error.
 *
 *   php tools/memory-steps.php                   all documents below; fails if a step is too large
 *   php tools/memory-steps.php cells images      only these
 *   php tools/memory-steps.php --html='str_repeat("<p>", 90000)'
 *
 * Each document is made for 128 MB, and runs in a process of its own with more, so that a step
 * that is too large can be seen. What a call of need() announced does not count as long as the
 * function that called it runs.
 */

const MEGABYTE = 1 << 20;

/** Half of what Budget keeps free at 128 MB */
const LARGEST = 6.4;

$options = getopt('', ['html:', 'one:'], $rest);
$names = array_slice($_SERVER['argv'], $rest);
if (isset($options['html']) || isset($options['one'])) {
    measure(is_string($options['html'] ?? null) ? $options['html'] : documents()[is_string($options['one']) ? $options['one'] : '']);
    exit;
}

$failed = [];
foreach (documents() as $name => $code) {
    if ($names !== [] && ! in_array($name, $names, true)) {
        continue;
    }
    $output = (string) shell_exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-d', 'memory_limit=2G', __FILE__, "--one=$name"])).' 2>&1');
    $good = preg_match('/^largest step ([\d.]+) MB, peak ([\d.]+) MB/', $output, $match) === 1 && (float) $match[1] <= LARGEST && (float) $match[2] < 128;
    if (! $good) {
        $failed[] = $name;
    }
    printf("%s %s: %s\n", $good ? 'ok    ' : 'FAILED', $name, trim($good ? strtok($output, "\n") ?: '' : $output));
}
echo $failed === [] ? "All steps are small enough.\n" : 'FAILED: '.implode(', ', $failed)."\n";
exit($failed === [] ? 0 : 1);

/** Renders one document with a Budget that notes the memory at each check. */
function measure(string $code): void
{
    $root = dirname(__DIR__);
    $source = str_replace(
        ["check(): void\n    {", "need(int \$bytes): void\n    {", "ini_parse_quantity((string) ini_get('memory_limit'))"],
        ["check(): void\n    {\n        \\MemorySteps::note(0);", "need(int \$bytes): void\n    {\n        \\MemorySteps::note(\$bytes);", (string) (128 * MEGABYTE)],
        (string) file_get_contents("$root/src/Budget.php"),
        $count,
    );
    if ($count !== 3) {
        exit('Budget.php has changed; adapt '.__FILE__.".\n");
    }
    eval('?>'.$source);
    require "$root/vendor/autoload.php";

    $document = eval("return $code;");
    $document = is_string($document) ? Papyrus\Papyrus::html($document) : $document;
    MemorySteps::start();
    try {
        $end = $document->render()->pageCount().' pages';
    } catch (Papyrus\PapyrusException $error) {
        $end = $error->getMessage();
    }
    MemorySteps::note(0);
    $steps = array_values(MemorySteps::$steps);
    usort($steps, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
    printf("largest step %.1f MB, peak %.1f MB, %s\n", ($steps[0][0] ?? 0) / MEGABYTE, MemorySteps::$peak / MEGABYTE, mb_strimwidth($end, 0, 70, '...'));
    foreach (array_slice($steps, 0, 5) as [$size, $before, $from, $to]) {
        printf("    +%.1f MB at %.1f MB, from %s\n        to %s\n", $size / MEGABYTE, $before / MEGABYTE, $from, $to);
    }
}

final class MemorySteps
{
    /** @var array<string, array{int, int, string, string}> size, memory before it, and the two places */
    public static array $steps = [];

    public static int $peak = 0;

    private static int $before = 0;

    /** @var array<string, array{int, int, string}> up to which level need() found room, and the call it was in */
    private static array $announced = [];

    private static string $place = 'the start';

    public static function start(): void
    {
        self::$before = memory_get_usage(true);
        memory_reset_peak_usage();
    }

    public static function note(int $announced): void
    {
        $peak = memory_get_peak_usage(true);
        $size = $peak - max(self::$before, 0, ...array_column(self::$announced, 0));
        self::$peak = max(self::$peak, $peak);
        // The call of Budget comes first, and then the function that it is in.
        $calls = array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), 1);
        $depth = count($calls);
        $caller = static fn (int $level): string => ($calls[$depth - $level]['function'] ?? '').($calls[$depth - $level]['line'] ?? '');
        $large = $size > MEGABYTE;
        $place = self::place($calls, $large ? 4 : 2);
        $key = self::$place.' '.$place;
        if ($large && $size > (self::$steps[$key][0] ?? 0)) {
            self::$steps[$key] = [$size, self::$before, self::$place, $place];
        }
        self::$place = $place;
        self::$before = memory_get_usage(true);
        self::$announced = array_filter(self::$announced, static fn (array $one): bool => $one[1] < $depth && $caller($one[1]) === $one[2]);
        if ($announced > 0) {
            // One for each function that runs, as a loop calls need() many times.
            $key = ($depth - 2).' '.$caller($depth - 2);
            self::$announced[$key] = [max(self::$before + $announced, self::$announced[$key][0] ?? 0), $depth - 2, $caller($depth - 2)];
        }
        memory_reset_peak_usage();
    }

    /** @param list<array<string, mixed>> $calls */
    private static function place(array $calls, int $count): string
    {
        return implode(' < ', array_map(static fn (array $call): string => basename($call['file'] ?? '?').':'.($call['line'] ?? 0), array_slice($calls, 0, $count)));
    }
}

/** @return array<string, string> PHP code that gives the HTML, or a Papyrus\Document */
function documents(): array
{
    $style = static fn (string $css, string $body): string => '"<style>'.$css.'</style>".'.$body;
    $each = static fn (int $count, string $html): string => 'implode("", array_map(static fn ($i) => "'.$html.'", range(1, '.$count.')))';
    $image = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC';
    $tiles = "@page{size:210mm 5000mm;margin:0}div{width:99px;height:99px;background:url($image) 0 0/1px 1px}";

    return [
        'paragraphs' => 'str_repeat("<p>", 95_000)',
        'paragraphs drawn' => 'str_repeat("<p>", 58_000)',
        'paragraphs with text' => 'str_repeat("<p>x", 60_000)',
        'inline elements' => '"<p>".str_repeat("<b>x</b>", 45_000)',
        'empty inline elements' => '"<p>".str_repeat("<b></b>", 90_000)',
        'line breaks' => '"<p>".str_repeat("<br>", 95_000)',
        'rules' => 'str_repeat("<hr>", 95_000)',
        'list items' => '"<ul>".str_repeat("<li>x", 90_000)',
        'deep' => 'str_repeat(str_repeat("<div>", 150)."x".str_repeat("</div>", 150), 600)',
        'cells' => '"<table><tr>".str_repeat("<td>", 90_000)',
        'header groups' => '"<style>td{display:table-header-group}</style><table><thead>".str_repeat("<td>", 50_000)',
        'inline boxes between rows' => '"<style>b{display:block}</style><div style=\"display:table\">".str_repeat("<b></b>x<i style=\"display:table-row\"></i>", 30_000)',
        'cells drawn' => '"<table><tr>".str_repeat("<td>", 30_000)',
        'cells with collapsed borders' => '"<table style=\"border-collapse:collapse\"><tr>".str_repeat("<td style=\"border:1px solid\">", 30_000)',
        'rows' => '"<table>".str_repeat("<tr><td>x", 45_000)',
        'rows without cells' => '"<table>".str_repeat("<tr>", 90_000)',
        'spans' => '"<table>".str_repeat("<tr><td colspan=1000 rowspan=1000>x", 900)',
        'tables' => 'str_repeat("<table><caption>c<tr><th>a<td>b</table>", 15_000)',
        'header rows' => '"<table><thead>".str_repeat("<tr><th>x", 20_000)."</thead><tr><td>y</table>"',
        'one word' => '"<p>".str_repeat("a", 9_000_000)',
        'one broken word' => '"<p style=\"overflow-wrap:anywhere\">".str_repeat("a", 5_500_000)',
        'words' => '"<p>".str_repeat("word ", 1_300_000)',
        'words in a cell' => '"<table><tr><td>".str_repeat("word ", 1_100_000)',
        'words with a counter' => '"<style>@page{@bottom-center{content:counter(page) counter(pages)}}</style>".str_repeat("<p>".str_repeat("word ", 1000), 1200)',
        'lines' => '"<pre>".str_repeat("a b\n", 160_000)',
        'one line' => '"<pre>".str_repeat("a b ", 1_500_000)',
        'tabs' => '"<pre>".str_repeat("\t", 1_200_000)',
        'soft hyphens' => '"<p>".str_repeat("ab&shy;", 1_000_000)',
        'loose marks' => '"<p>".str_repeat("a \u{0301}", 1_500_000)',
        'marks' => '"<p>a".str_repeat("\u{0301}", 4_000_000)',
        'bangla' => '"<p>".str_repeat("বাংলা ", 220_000)',
        'arabic' => '"<p dir=rtl>".str_repeat("العربية ", 24_000)',
        'arabic paragraphs' => 'str_repeat("<p dir=rtl>".str_repeat("العربية ", 100), 1500)',
        'chinese' => '"<p>".str_repeat("漢字", 500_000)',
        'invalid bytes' => '"<p>".str_repeat("\xff", 9_000_000)',
        'many invalid bytes' => '"<p>".str_repeat("\xff", 25_000_000)',
        'long id' => '"<p id=\"".str_repeat("a", 9_900_000)."\"><a href=\"#x\">x</a>"',
        'long class' => '"<p class=\"".str_repeat("a ", 9_000_000)."\">x"',
        'long font family' => '"<p style=\"font-family:".str_repeat("a", 18_000_000)."\">x"',
        'long lang' => '"<p lang=\"".str_repeat("a", 9_900_000)."\">x"',
        'long title attribute' => $style('p::before{content:attr(title)}', '"<p title=\"".str_repeat("a", 9_900_000)."\">x"'),
        'long media' => '"<style media=\"".str_repeat("print,", 1_600_000)."\">p{color:red}</style><p>x"',
        'long media of a link' => '"<link rel=stylesheet href=\"data:text/css,p{}\" media=\"".str_repeat("(width),", 1_200_000)."\"><p>x"',
        'long title' => '"<title>".str_repeat("wörd ", 1_500_000)."</title>x"',
        'long address' => '"<a href=\"https://example.com/".str_repeat("x", 6_000_000)."\">x</a>"',
        'anchors' => $each(20_000, '<p id=a$i><a href=#a$i>x</a>'),
        'links' => '"<p>".'.$each(20_000, '<a href=https://example.com/$i>x</a> '),
        'headings' => 'str_repeat("<h1>x</h1>", 45_000)',
        'contents' => '"<toc>".'.$each(2_900, '<h2>h$i</h2>'),
        'counters' => $style('p{counter-increment:c}p::before{content:counters(c,\".\")}', 'str_repeat("<p>x", 40_000)'),
        'page numbers of targets' => $style('a::after{content:target-counter(attr(href),page)}', $each(15_000, '<p id=t$i><a href=#t$i>x</a>')),
        'named strings' => $style('p{string-set:s content(text)}@page{@top-left{content:string(s)}}', 'str_repeat("<p>x", 40_000)'),
        'running elements' => $style('div{position:running(h)}@page{@top-right{content:element(h)}}', 'str_repeat("<div>x</div><p>y", 20_000)'),
        'one wide running element' => $style('div{position:running(h)}@page{@top-right{content:element(h)}}', '"<div>".str_repeat("<b>x</b>", 60_000)."</div><p>y"'),
        'floats' => $style('i{float:left}', 'str_repeat("<i>x</i>", 40_000)'),
        'narrow floats' => $style('i{float:left;width:9px;height:9px}', '"<p>".str_repeat("<i></i>", 60_000)'),
        'one wide row of floats' => $style('div{width:9000000px}i{float:left;width:9px;height:9px}', '"<div>".str_repeat("<i></i>", 60_000)'),
        'text beside floats' => $style('i{float:left;width:50px;height:30px}', 'str_repeat("<i></i>".str_repeat("word ", 60), 8_000)'),
        'text beside one high float' => $style('i{float:left;width:50px;height:900000px}', '"<i></i>".str_repeat("word ", 900_000)'),
        'cleared floats' => $style('i{float:right;clear:both}', 'str_repeat("<i>x</i>", 40_000)'),
        'floats in cells' => $style('i{float:left}', '"<table>".str_repeat("<tr><td><i>x</i>y", 20_000)'),
        'gradients' => $each(12_000, '<p style=\"background:linear-gradient(red,blue {$i}px,green)\">x'),
        'borders and shadows' => 'str_repeat("<p style=\"background:red;border:1px dotted blue;border-radius:5px;box-shadow:0 0 9px red\">x", 20_000)',
        'groups' => 'str_repeat("<div style=\"opacity:.5\">x</div>", 9_900)',
        'tiles' => $style($tiles, 'str_repeat("<div></div>", 50)'),
        'tiles with a watermark' => 'Papyrus\Papyrus::html('.$style($tiles, 'str_repeat("<div></div>", 50).str_repeat("<b></b>", 30_000)').')->watermark("Draft")',
        'tiles in a group' => 'Papyrus\Papyrus::html('.$style($tiles, '"<section style=\"opacity:.5\">".str_repeat("<div></div>", 50)."</section>"').')->watermark("Draft")',
        'images' => 'str_repeat("<img src=\"'.$image.'\">", 60_000)',
        'large pictures' => 'pictures(5, 10)',
        'very large pictures' => 'pictures(3, 20)',
        'rules of a stylesheet' => '"<style>".'.$each(30_000, '.c$i{color:red;margin:{$i}px}').'."</style><p>x"',
        'selectors' => '"<style>".'.$each(9_000, 'p:nth-child({$i}n+1),div .d$i{color:red}').'."</style>".str_repeat("<p>x", 2000)',
        'selectors on many elements' => $style('p ~ p:not(:last-child){color:red}p:has(~ .q) b{color:red}', 'str_repeat("<p>", 58_000)'),
        'rules for every element' => '"<style>".str_repeat("p{color:red}", 200).'.$each(40, 'p:nth-child({$i}n){color:red}').'."</style>".str_repeat("<p>", 40_000)',
        'custom properties' => '"<style>p{".'.$each(70_000, '--v$i:$i;').'."}</style>".str_repeat("<p>x", 50)',
        'list of values' => '"<style>p{font-family:".str_repeat("a,", 90_000)."b}</style><p>x"',
        'tokens' => '"<style>p{--x:".str_repeat("a ", 240_000)."}</style><p>x"',
        'style attributes' => $each(20_000, '<p style=\"margin:{$i}px\">x'),
        'attributes' => $each(15_000, '<p a b c d e f>x'),
        'comments' => 'str_repeat("<!---->", 150_000)',
        'barcodes' => 'str_repeat("<barcode type=qr value=\"".str_repeat("a7", 1100)."\"></barcode>", 100)',
        'table with a header' => 'Papyrus\Papyrus::html("<table border=1><thead><tr><th>a<th>b</thead>".str_repeat("<tr><td>one<td>two", 9000)."</table>")->header("<b>{title}</b> {page} / {pages}")->watermark("Draft")',
        'archive' => 'Papyrus\Papyrus::html(str_repeat("<p>x <b>y</b>", 15_000))->pdfA()',
    ];
}

/** JPEG files of so many megabytes, most of it after the picture. */
function pictures(int $count, int $megabytes): Papyrus\Document
{
    $folder = sys_get_temp_dir().'/papyrus-steps-'.getmypid();
    mkdir($folder);
    $picture = imagecreatetruecolor(40, 30);
    imagejpeg($picture, "$folder/0.jpg");
    $html = '';
    for ($i = 1; $i <= $count; $i++) {
        copy("$folder/0.jpg", "$folder/$i.jpg");
        for ($j = 0; $j < $megabytes; $j++) {
            file_put_contents("$folder/$i.jpg", str_repeat("$i", MEGABYTE), FILE_APPEND);
        }
        $html .= "<img src=$i.jpg>";
    }
    register_shutdown_function(static function () use ($folder): void {
        array_map(unlink(...), glob("$folder/*") ?: []);
        rmdir($folder);
    });

    return new Papyrus\Document($html, $folder);
}

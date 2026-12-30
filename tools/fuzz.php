<?php

declare(strict_types=1);

/*
 * Renders random documents that combine many features, each in a PHP process of its own with
 * memory_limit=128M. Each must end in a PDF or a PapyrusException.
 *
 *   php tools/fuzz.php --count=100 --size=50 --seed=1    100 documents of about 50 KB
 *   php tools/fuzz.php --count=100 --wide                tens of thousands of small elements, near the memory limit
 *   php tools/fuzz.php --one=17 --size=50                document 17 alone; --html prints its source
 *
 * Checks each PDF with qpdf where that is installed.
 */

require dirname(__DIR__).'/vendor/autoload.php';

use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use Papyrus\PdfA;

const SECONDS = 180;

$options = getopt('', ['count:', 'size:', 'seed:', 'one:', 'html', 'wide']);
$number = static fn (string $name, int $default): int => is_string($options[$name] ?? null) ? (int) $options[$name] : $default;
$size = $number('size', 20);

if (isset($options['one'])) {
    mt_srand($number('one', 0) * 100_003 + $size);
    $source = isset($options['wide']) ? wide() : source($size * 1024);
    if (isset($options['html'])) {
        echo $source;
        exit;
    }
    set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
        // Not one that "@" silences.
        return (error_reporting() & $level) === 0 ? false : throw new ErrorException($message, 0, $level, $file, $line);
    });
    try {
        $document = Papyrus::html($source);
        if (one([true, false]) && ! str_contains($source, '😀')) {
            $document->pdfA(PdfA::A3b);
        }
        if (one([true, false])) {
            $document->header('<b>{title}</b> {page} / {pages}')->watermark(one(['Draft', 'ক্ষি', str_repeat('long ', 30)]));
        }
        $result = $document->render();
        fwrite(STDOUT, $result->bytes());
        fwrite(STDERR, "pdf, {$result->pageCount()} pages");
    } catch (PapyrusException $e) {
        fwrite(STDERR, 'exception, '.$e->getMessage());
    }
    exit;
}

$qpdf = trim((string) shell_exec('command -v qpdf 2>/dev/null'));
$file = tempnam(sys_get_temp_dir(), 'papyrus-fuzz') ?: exit("No temporary file.\n");
$failed = 0;
for ($seed = $number('seed', 1), $end = $seed + $number('count', 20); $seed < $end; $seed++) {
    $start = hrtime(true);
    $command = [PHP_BINARY, '-d', 'memory_limit=128M', '-d', 'display_errors=stderr', '-d', 'log_errors=0', __FILE__, "--one=$seed", "--size=$size", ...(isset($options['wide']) ? ['--wide'] : [])];
    $process = proc_open(['timeout', (string) SECONDS, ...$command], [1 => ['file', $file, 'w'], 2 => ['pipe', 'w']], $pipes);
    if ($process === false) {
        exit("Cannot start PHP.\n");
    }
    $message = trim((string) stream_get_contents($pipes[2]));
    $status = proc_close($process);
    $good = $status === 0 && preg_match('/^(?:pdf|exception), [^\n]*$/D', $message) === 1;
    if ($good && $qpdf !== '' && str_starts_with($message, 'pdf')) {
        exec("$qpdf --check ".escapeshellarg($file).' 2>&1', $output, $status);
        if ($status !== 0) {
            [$good, $message] = [false, implode("\n", $output)];
        }
        $output = [];
    }
    $failed += $good ? 0 : 1;
    printf("%s %d  %.1f s  %s\n", $good ? 'ok    ' : 'FAILED', $seed, (hrtime(true) - $start) / 1e9, mb_strimwidth($message, 0, 600, '...'));
}
unlink($file);
echo $failed === 0 ? "All ended well.\n" : "$failed FAILED\n";
exit($failed === 0 ? 0 : 1);

/**
 * @template T
 *
 * @param  non-empty-list<T>  $from
 * @return T
 */
function one(array $from): mixed
{
    return $from[mt_rand(0, count($from) - 1)];
}

function length(): string
{
    $number = one(['0', '1', '3', '12', '40', '100', '300', '-5', '0.01', '99999', '1e9', '-1e9', '1e38', '1e-9']);

    return one(['auto', "{$number}px", "{$number}px", "{$number}%", "{$number}em", "{$number}mm", "calc({$number}px * 3 - 10%)", 'var(--l)', "max(1em, {$number}pt)"]);
}

function color(): string
{
    return one(['red', '#1234', 'rgb(10 200 30 / .5)', 'transparent', 'currentColor', 'var(--c)', 'hsl(1e9 50% 50%)']);
}

function image(): string
{
    /** @var non-empty-list<string>|null $images */
    static $images = null;
    if ($images === null) {
        $images = ['<svg xmlns="http://www.w3.org/2000/svg" width="9" height="9"><circle r="4"/></svg>'];
        foreach ([[1, 1], [40, 3], [120, 90]] as [$width, $height]) {
            $picture = imagecreatetruecolor($width, $height);
            foreach (['imagepng', 'imagejpeg', 'imagegif'] as $write) {
                ob_start();
                $write($picture);
                $bytes = (string) ob_get_clean();
                $images[] = $bytes;
                if ($write === 'imagejpeg') {
                    continue; // is put into the PDF as it is, so qpdf would report the damage
                }
                $images[] = substr($bytes, 0, intdiv(strlen($bytes), 2));
                $bytes[mt_rand(0, strlen($bytes) - 1)] = chr(mt_rand(0, 255));
                $images[] = $bytes;
            }
        }
    }

    return 'data:image/'.one(['png', 'jpeg', 'gif', 'svg+xml']).';base64,'.base64_encode(one($images));
}

function declaration(): string
{
    $gradient = one(['', 'repeating-']).one(['linear', 'radial', 'conic']).'-gradient('.color().' '.length().', '.color().', '.color().')';

    return one([
        static fn (): string => one(['width', 'height', 'min-width', 'max-height', 'margin', 'margin-top', 'margin-left', 'padding', 'text-indent', 'letter-spacing', 'word-spacing', 'border-spacing', 'top', 'left', 'flex-basis', 'gap', 'column-gap', 'border-radius', 'outline-width', 'font-size', 'line-height']).':'.length(),
        static fn (): string => 'display:'.one(['block', 'inline', 'inline-block', 'table', 'table-row', 'table-cell', 'table-header-group', 'flex', 'grid', 'list-item', 'contents', 'none']),
        static fn (): string => one(['position:relative', 'position:absolute', 'position:fixed', 'position:running(r)', 'float:left', 'float:right', 'clear:both', 'overflow:hidden']),
        static fn (): string => one(['break-before', 'break-after']).':'.one(['page', 'avoid', 'left', 'right', 'auto']),
        static fn (): string => one(['break-inside:avoid', 'orphans:99', 'widows:9', 'page:wide', 'columns:3', 'direction:rtl', 'writing-mode:vertical-rl', 'box-decoration-break:clone']),
        static fn (): string => 'white-space:'.one(['pre', 'nowrap', 'pre-wrap', 'pre-line', 'break-spaces']),
        static fn (): string => one(['text-align:justify', 'text-align:center', 'word-break:break-all', 'overflow-wrap:anywhere', 'hyphens:auto', 'font-variant:small-caps', 'text-transform:uppercase', 'text-decoration:underline wavy red', 'vertical-align:super', 'unicode-bidi:bidi-override', 'font-weight:900', 'font-style:italic']),
        static fn (): string => 'border'.one(['', '-top', '-left']).':'.length().' '.one(['solid', 'double', 'dashed', 'dotted', 'groove']).' '.color(),
        static fn (): string => one(['border-collapse:collapse', 'table-layout:fixed', 'caption-side:bottom', 'empty-cells:hide', 'list-style:lower-roman inside', 'list-style:hebrew']),
        static fn (): string => 'background:'.one([color(), $gradient, 'url('.image().') '.length().' / '.length().' '.one(['repeat', 'space', 'round', 'no-repeat'])]),
        static fn (): string => 'box-shadow:'.length().' '.length().' '.length().' '.color(),
        static fn (): string => one(['opacity:.5', 'mix-blend-mode:multiply', 'filter:blur(3px)', 'clip-path:circle(40%)', 'isolation:isolate']),
        static fn (): string => 'transform:'.one(['rotate(45deg)', 'scale(1e6)', 'scale(0)', 'translate('.length().','.length().')', 'matrix(1,2,3,4,5,6)', 'skew(89.99deg)']),
        static fn (): string => one(['counter-reset:c', 'counter-increment:c 7', 'counter-set:c 2147483647', 'string-set:s content(text)', 'bookmark-level:2', '--l:var(--l)', '--l:7px', '--c:blue']),
    ])();
}

function declarations(): string
{
    $result = '';
    for ($i = mt_rand(1, 5); $i > 0; $i--) {
        $result .= declaration().one([';', ';', ' !important;']);
    }

    return $result;
}

function selector(int $level = 0): string
{
    $result = one(['p', 'div', 'td', 'b', 'li', '*', '.a', '.b', '#i7', '[title]', 'tr:nth-child(odd)', 'p:last-of-type', ':nth-last-child(3n+1)', ':empty']);
    if ($level < 2 && mt_rand(0, 2) === 0) {
        $result .= one([' ', ' > ', ' + ', ' ~ ']).selector($level + 1);
    }
    if ($level < 2 && mt_rand(0, 5) === 0) {
        $result .= one([':is(', ':not(', ':has(']).selector($level + 1).')';
    }

    return $result;
}

function sheet(): string
{
    $css = '@page { size: '.one(['A4', 'A6 landscape', '60mm 40mm', '20px 20px', '5000mm 9mm']).'; margin: '.length()
        .'; @top-left { content: string(s) element(r) } @bottom-center { content: counter(page) "/" counter(pages);'.declarations().'} }'
        .'@page :first { margin: 5mm } @page wide { size: A3 landscape }'
        .'li::before, .a::after { content: counters(c, ".") attr(title) "x"; '.declarations().'}'
        .'.b::after { content: target-counter(attr(href), page) leader(".") }';
    for ($i = mt_rand(2, 25); $i > 0; $i--) {
        $rule = selector().one(['', '', '', '::before', '::after']).' {'.declarations().'}';
        $css .= one([$rule, $rule, "@media print { $rule }", "@layer x { $rule }", "@supports (color: red) { $rule }"]);
    }

    return $css;
}

function text(): string
{
    $word = one(['word', 'বাংলা', 'ক্ষি', 'العربية', 'עברית', '漢字かな', 'हिन्दी', "e\u{301}\u{323}", '&shy;', '&nbsp;', "\u{200d}", "\u{202e}", '😀', 'A-B/C', '12.5', "\t", "\n", "\xff", '&#0;', '&lt;']);

    return str_repeat($word.one(['', ' ', ' ', ' ', "\n"]), one([1, 2, 5, 20, 100, 1000]));
}

function node(int $level, int &$left): string
{
    $left -= 60;
    if ($left < 0 || $level > 12 || mt_rand(0, 4) === 0) {
        $text = text();
        $left -= strlen($text);

        return $text;
    }
    $inside = '';
    for ($i = one([1, 1, 2, 3, 8]); $i > 0; $i--) {
        $inside .= node($level + 1, $left);
    }
    $attributes = one(['', '', ' class=a', ' class="a b"', ' id=i'.mt_rand(0, 99), ' title="t"', ' dir=rtl', ' lang=bn', ' style="'.htmlspecialchars(declarations()).'"']);
    $left -= strlen($attributes);
    $tag = one(['p', 'p', 'div', 'div', 'b', 'i', 'span', 'span', 'h1', 'h3', 'ul', 'ol', 'li', 'pre', 'blockquote', 'sup', 'table', 'table', 'tr', 'td', 'img', 'a', 'barcode', 'svg', 'hr', 'br', 'toc', 'template']);
    if ($tag === 'table') {
        $rows = '';
        for ($i = mt_rand(1, 6); $i > 0; $i--) {
            $rows .= '<tr>';
            for ($j = mt_rand(0, 5); $j > 0; $j--) {
                $span = one(['', '', '', ' colspan=2', ' rowspan=3', ' colspan=1000', ' rowspan=0', ' width=50%']);
                $rows .= one(['<td', '<td', '<th'])."$span$attributes>".node($level + 2, $left);
            }
        }

        return "<table$attributes>".one(['', '<caption>c</caption>', '<colgroup span=3>']).one(['', '<thead><tr><th>'.text().'</thead>', '<tfoot><tr><td>f</tfoot>'])."$rows</table>";
    }

    return match ($tag) {
        'img' => '<img src="'.htmlspecialchars(image()).'" width="'.mt_rand(0, 900)."\"$attributes>",
        'a' => '<a href="'.one(['#i', 'https://example.com/']).mt_rand(0, 99)."\"$attributes>$inside</a>",
        'barcode' => '<barcode type='.one(['qr', 'code128', 'ean13', 'x']).' value="'.mt_rand().'">',
        'hr', 'br', 'toc' => "<$tag$attributes>",
        // Now and then without an end tag, or with a wrong one.
        default => "<$tag$attributes>$inside".one(["</$tag>", "</$tag>", "</$tag>", "</$tag>", '', '</div>']),
    };
}

function source(int $size): string
{
    $html = '<title>t</title><style>'.sheet().'</style>';
    while ($size > 0) {
        $before = $size;
        $part = node(0, $size);
        // Many copies of a small part make the document large in other ways than many parts.
        $copies = min(one([1, 1, 3, 50, 1000]), 1 + intdiv(max(0, $size), strlen($part) + 1));
        $html .= str_repeat($part, $copies);
        $size = min($size, $before) - strlen($part) * ($copies - 1);
    }

    return $html;
}

/** The same few small elements up to the limit of 100,000, so that every list made of them is long. */
function wide(): string
{
    $html = '<title>t</title><style>'.(mt_rand(0, 1) === 0 ? sheet() : 'p, b, td { '.declarations().'}').'</style>';
    $left = (int) (100_000 * mt_rand(20, 99) / 100);
    for ($parts = mt_rand(1, 3); $parts > 0; $parts--) {
        $part = one(['<p>', '<p>x', '<hr>', '<li>x', '<b>x</b>', '<i></i>', '<br>', '<td>', '<td>x', '<tr>', '<tr><td>x', '<h2>x</h2>', '<p class=a>x <b class=b>y</b>',
            '<div><div>x</div></div>', '<p id=i7><a href=#i7>x</a>', '<p title=t style="'.htmlspecialchars(declarations()).'">x', '<table><tr><td>x</table>',
            '<img src="'.htmlspecialchars(image()).'">', '<!---->x', text()]);
        $before = one(['', '', '<div>', '<p>', '<ul>', '<table>', '<table><thead>', '<table><tr>', '<table><tr><td>', '<pre>', '<div style="'.htmlspecialchars(declarations()).'">']);
        $many = intdiv($left, $parts);
        $html .= $before.str_repeat($part, min(intdiv($many, max(1, substr_count($part, '<'))), intdiv(8_000_000, strlen($part)))).'</div></ul></table></pre>';
        $left -= $many;
    }

    return $html;
}

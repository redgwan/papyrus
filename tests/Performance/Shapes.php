<?php

declare(strict_types=1);

namespace Papyrus\Tests\Performance;

use Papyrus\Document;
use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PdfA;

/**
 * Shapes of document for measure-shapes.php. Body text holds markers Q1Z, Q2Z and so on, so that the text
 * of the PDF shows whether anything was lost or drawn twice.
 */
final class Shapes
{
    private const string WORDS = 'the survey found the river banks stable and the water clear with no new damage to report ';
    private const string FONT = __DIR__.'/../../resources/fonts/NotoSans-Regular.ttf';

    private int $markers = 0;

    /** Occurrences of each of these that the text of the PDF must have at least */
    private int $counted = 0;

    private string $letter = '';

    /**
     * @param  \Closure(self, string): Document  $build
     * @param  (\Closure(string): void)|null  $prepare  Writes input files, outside the measured process
     */
    private function __construct(public readonly string $what, private readonly \Closure $build, private readonly ?\Closure $prepare = null)
    {
    }

    public function prepare(string $dir): void
    {
        $this->prepare?->__invoke($dir);
    }

    public function document(string $dir): Document
    {
        $document = ($this->build)($this, $dir);
        file_put_contents("$dir/expected.json", json_encode([$this->markers, $this->letter, $this->counted]));

        return $document;
    }

    /**
     * @param  \Closure(list<string>): array{int, string}  $run
     * @return string|null  What is wrong with the PDF
     */
    public function check(string $dir, \Closure $run): ?string
    {
        [$status, $output] = $run(['qpdf', '--check', "$dir/out.pdf"]);
        if ($status !== 0) {
            return 'broken PDF: '.substr(trim($output), 0, 150);
        }
        [$status] = $run(['pdftotext', '-raw', "$dir/out.pdf", "$dir/out.txt"]);
        if ($status !== 0) {
            return 'pdftotext failed';
        }
        $text = (string) file_get_contents("$dir/out.txt");
        /** @var array{int, string, int} $expected */
        $expected = json_decode((string) file_get_contents("$dir/expected.json"), true);
        [$markers, $letter, $counted] = $expected;
        preg_match_all('/Q(\d+)Z/', $text, $matches);
        $found = array_count_values($matches[1]);
        $missing = $markers - count($found);
        if ($missing !== 0) {
            return "LOST CONTENT: $missing of $markers markers";
        }
        $twice = count(array_filter($found, static fn (int $times): bool => $times > 1));
        if ($twice !== 0) {
            return "$twice of $markers markers drawn twice";
        }
        if ($letter !== '' && substr_count($text, $letter) < $counted) {
            return 'LOST CONTENT: '.substr_count($text, $letter)." of $counted \"$letter\"";
        }

        return null;
    }

    private function mark(): string
    {
        return 'Q'.++$this->markers.'Z';
    }

    private function words(int $count): string
    {
        static $words = null;
        $words ??= explode(' ', trim(self::WORDS));
        $text = '';
        for ($i = 0; $i < $count; $i++) {
            $text .= $words[$i % count($words)].' ';
        }

        return $text;
    }

    /** @param \Closure(self, int): string $item */
    private function repeat(int $count, \Closure $item): string
    {
        $html = '';
        for ($i = 1; $i <= $count; $i++) {
            $html .= $item($this, $i);
        }

        return $html;
    }

    private static function html(string $body, string $css = ''): Document
    {
        return Papyrus::html("<!DOCTYPE html><style>body { margin: 0; font-size: 9pt } $css</style>$body");
    }

    private function table(int $rows, int $columns, string $css = '', bool $head = true): string
    {
        $html = '<table>';
        if ($head) {
            $html .= '<thead><tr>'.str_repeat('<th>Col</th>', $columns).'</tr></thead>';
        }
        $html .= '<tbody>';
        for ($row = 1; $row <= $rows; $row++) {
            $html .= '<tr><td>'.$this->mark().'</td>';
            for ($column = 2; $column <= $columns; $column++) {
                $html .= '<td>v'.($row * $column % 997).'</td>';
            }
            $html .= '</tr>';
        }

        return "$html</tbody></table>";
    }

    private const string TABLE_CSS = 'table { width: 100%; border-collapse: collapse } th, td { border: 1px solid #999; padding: 2px }';

    /** A PNG made without gd: a gradient, so that each image differs */
    private static function png(int $width, int $height, int $seed, bool $alpha = false): string
    {
        $data = '';
        for ($y = 0; $y < $height; $y++) {
            $row = "\0";
            for ($x = 0; $x < $width; $x++) {
                $row .= chr(($x + $seed) & 255).chr(($y + ($seed >> 8)) & 255).chr($seed * 7 & 255).($alpha ? chr($x & 255) : '');
            }
            $data .= $row;
        }
        $chunk = static fn (string $type, string $body): string => pack('N', strlen($body)).$type.$body.pack('N', crc32($type.$body));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, $alpha ? 6 : 2, 0, 0, 0))
            .$chunk('IDAT', (string) gzcompress($data)).$chunk('IEND', '');
    }

    /** @param \Closure(self): string $body */
    private static function of(string $what, \Closure $body, string $css = '', ?Limits $limits = null): self
    {
        return new self($what, static function (self $s) use ($body, $css, $limits): Document {
            $document = self::html($body($s), $css);

            return $limits === null ? $document : $document->limits($limits);
        });
    }

    /** @return array<string, self> */
    public static function all(): array
    {
        $raised = new Limits(maxPages: 100_000, maxElements: 2_000_000, maxSeconds: 900, maxTableSlots: 10_000_000);
        $shapes = [];

        // Running text
        foreach (['paragraph-1mb' => 1, 'paragraph-4mb' => 4] as $name => $megabytes) {
            $shapes[$name] = self::of("one paragraph of $megabytes MB", static fn (self $s): string => '<p>'.$s->repeat($megabytes * 1000, static fn (self $s): string => $s->mark().' '.$s->words(200)).'</p>');
        }
        $shapes['word-1mb'] = new self('one word of 1 MB, broken anywhere', static function (self $s): Document {
            [$s->letter, $s->counted] = ['x', 1_000_000];

            return self::html('<p style="overflow-wrap: anywhere">'.str_repeat('x', 1_000_000).'</p>');
        });
        $shapes['pre-100k-lines'] = self::of('one pre of 100,000 lines', static fn (self $s): string => '<pre>'.$s->repeat(100_000, static fn (self $s): string => $s->mark()." ok\n").'</pre>');
        $shapes['blocks-30k'] = self::of('30,000 short blocks', static fn (self $s): string => $s->repeat(30_000, static fn (self $s): string => '<div>'.$s->mark().'</div>'));
        $shapes['blocks-99k'] = self::of('99,000 short blocks', static fn (self $s): string => $s->repeat(99_000, static fn (self $s): string => '<p>'.$s->mark().'</p>'));
        $shapes['empty-99k'] = self::of('99,000 empty blocks', static fn (self $s): string => str_repeat('<div></div>', 99_000).'<p>'.$s->mark().'</p>');
        $shapes['deep-190'] = self::of('190 boxes deep, 3,000 paragraphs inside', static fn (self $s): string => str_repeat('<div style="padding-left:1px; border-left: 1px solid #ccc">', 190).$s->repeat(3000, static fn (self $s): string => '<p>'.$s->mark().' '.$s->words(10).'</p>').str_repeat('</div>', 190));
        $shapes['deep-many'] = self::of('400 chains of 190 boxes', static fn (self $s): string => $s->repeat(400, static fn (self $s): string => str_repeat('<div>', 190).$s->mark().str_repeat('</div>', 190)));
        $shapes['inline-30k'] = self::of('30,000 bordered inline boxes in one paragraph', static fn (self $s): string => '<p>'.$s->repeat(30_000, static fn (self $s): string => '<span style="border: 1px solid red; background: #eee">'.$s->mark().'</span> ').'</p>');
        $shapes['inline-nested'] = self::of('180 inline boxes inside one another around long text', static fn (self $s): string => '<p>'.str_repeat('<span style="border: 1px solid #ddd">', 180).$s->repeat(3000, static fn (self $s): string => $s->mark().' '.$s->words(5)).str_repeat('</span>', 180).'</p>');
        $shapes['keep-chain'] = self::of('10,000 blocks that each ask to stay with the next', static fn (self $s): string => $s->repeat(10_000, static fn (self $s): string => '<p>'.$s->mark().'</p>'), 'p { break-after: avoid; margin: 0 }');
        $shapes['keep-inside'] = self::of('3,000 paragraphs in one box with break-inside: avoid', static fn (self $s): string => '<div style="break-inside: avoid">'.$s->repeat(3000, static fn (self $s): string => '<p>'.$s->mark().' '.$s->words(20).'</p>').'</div>');
        $shapes['keep-nested'] = self::of('150 nested boxes with break-inside: avoid', static fn (self $s): string => str_repeat('<div style="break-inside: avoid">', 150).$s->repeat(1000, static fn (self $s): string => '<p>'.$s->mark().'</p>').str_repeat('</div>', 150));

        // Tables
        foreach ([1000, 5000, 10_000, 20_000] as $rows) {
            $shapes["table-{$rows}"] = self::of(number_format($rows).' rows of 6 cells', static fn (self $s): string => $s->table($rows, 6), self::TABLE_CSS);
        }
        $shapes['table-50000'] = self::of('50,000 rows of 1 cell', static fn (self $s): string => $s->table(50_000, 1, head: false), self::TABLE_CSS);
        $shapes['table-50000-raised'] = self::of('50,000 rows of 6 cells, limits raised', static fn (self $s): string => $s->table(50_000, 6), self::TABLE_CSS, $raised);
        $shapes['table-wide'] = self::of('300 rows of 40 columns', static fn (self $s): string => $s->table(300, 40), 'body { font-size: 6px } table { width: 100%; border-collapse: collapse } td, th { border: 1px solid #999 }');
        $shapes['table-nested'] = self::of('1,000 rows, each with a table inside', static fn (self $s): string => '<table>'.$s->repeat(1000, static fn (self $s): string => '<tr><td>'.$s->table(3, 3, head: false).'</td><td>'.$s->mark().'</td></tr>').'</table>', self::TABLE_CSS);
        $shapes['table-nested-deep'] = self::of('30 tables inside one another', static fn (self $s): string => str_repeat('<table><tr><td>', 30).$s->repeat(200, static fn (self $s): string => '<p>'.$s->mark().'</p>').str_repeat('</td></tr></table>', 30), self::TABLE_CSS);
        $shapes['rowspan-pages'] = self::of('50 rowspans of 100 rows, each over two pages', static fn (self $s): string => '<table>'.$s->repeat(50, static fn (self $s): string => $s->repeat(100, static fn (self $s, int $i): string => '<tr>'.($i === 1 ? '<td rowspan="100">'.$s->mark().'</td>' : '').'<td>'.$s->mark().'</td></tr>')).'</table>', self::TABLE_CSS);
        $shapes['rowspan-all'] = self::of('one cell spanning 3,000 rows, its text as long', static fn (self $s): string => '<table><tr><td rowspan="3000">'.$s->repeat(1500, static fn (self $s): string => '<p>'.$s->mark().'</p>').'</td><td>'.$s->mark().'</td></tr>'.$s->repeat(2999, static fn (self $s): string => '<tr><td>'.$s->mark().'</td></tr>').'</table>', self::TABLE_CSS);
        $shapes['cell-huge'] = self::of('one cell holding 10,000 paragraphs', static fn (self $s): string => '<table><tr><td>'.$s->repeat(10_000, static fn (self $s): string => '<p>'.$s->mark().' '.$s->words(20).'</p>').'</td></tr></table>', self::TABLE_CSS);
        $shapes['cell-text'] = self::of('one cell holding 1 MB of text', static fn (self $s): string => '<table><tr><td>'.$s->repeat(1000, static fn (self $s): string => $s->mark().' '.$s->words(200)).'</td></tr></table>', self::TABLE_CSS);

        // Styles and CSS
        $shapes['styles-inline'] = self::of('20,000 elements, each with a style of its own', static fn (self $s): string => $s->repeat(20_000, static fn (self $s, int $i): string => sprintf('<div style="color:#%06x; margin-left:%dpx; font-size:%.3Fpt">%s</div>', $i * 811 % 0xFFFFFF, $i % 40, 6 + $i / 5000, $s->mark())));
        $shapes['css-rules'] = new self('3,000 rules and 3,000 elements that use them', static function (self $s): Document {
            $css = '';
            for ($i = 1; $i <= 3000; $i++) {
                $css .= ".c$i { color: #123456; padding-left: ".($i % 30)."px; letter-spacing: 0 }\n";
            }

            return self::html($s->repeat(3000, static fn (self $s, int $i): string => "<div class=\"c$i\">{$s->mark()}</div>"), $css);
        });
        $shapes['css-huge'] = new self('1.1 MB of CSS, near the token limit', static function (self $s): Document {
            $css = str_repeat('div.a > span.b:first-child { color: red; margin: 1px 2px }'."\n", 19_000);

            return self::html('<p>'.$s->mark().'</p>', $css);
        });
        $shapes['css-too-big'] = new self('4 MB of CSS', static fn (self $s): Document => self::html('<p>'.$s->mark().'</p>', str_repeat('a { color: red }', 250_000)));
        $shapes['css-variables'] = self::of('20,000 elements using var() and calc()', static fn (self $s): string => $s->repeat(20_000, static fn (self $s, int $i): string => "<div style=\"--n: $i\">{$s->mark()}</div>"), ':root { --a: 2px } div { margin-left: calc(var(--a) * 2); padding: var(--a) }');

        // Lists, links, decoration, barcodes
        $shapes['list-30k'] = self::of('ordered list of 30,000 items', static fn (self $s): string => '<ol>'.$s->repeat(30_000, static fn (self $s): string => '<li>'.$s->mark().'</li>').'</ol>');
        $shapes['list-nested'] = self::of('90 lists inside one another, 2,000 items deepest', static fn (self $s): string => str_repeat('<ul><li>', 90).'<ul>'.$s->repeat(2000, static fn (self $s): string => '<li>'.$s->mark().'</li>').'</ul>'.str_repeat('</li></ul>', 90), 'ul { padding-left: 2px }');
        $shapes['headings-links'] = self::of('15,000 headings, each with a link to another', static fn (self $s): string => $s->repeat(15_000, static fn (self $s, int $i): string => "<h2 id=\"h$i\">{$s->mark()} <a href=\"#h".(15_001 - $i).'">see</a></h2>'));
        $note = 'span { float: footnote }';
        $shapes['footnotes'] = self::of('8,000 footnotes', static fn (self $s): string => $s->repeat(8000, static fn (self $s): string => '<p>'.$s->mark().'<span>'.$s->mark().'</span></p>'), $note);
        $shapes['footnotes-line'] = self::of('5,000 footnotes in one line', static fn (self $s): string => '<p>'.$s->mark().$s->repeat(5000, static fn (self $s): string => 'a<span>'.$s->mark().'</span>').'</p>', $note);
        $shapes['footnote-long'] = self::of('a footnote of 400,000 words', static fn (self $s): string => '<p>'.$s->mark().'<span>'.$s->repeat(2000, static fn (self $s): string => $s->mark().' '.$s->words(200)).'</span></p><p>'.$s->mark().'</p>', $note);
        $shapes['footnotes-rows'] = self::of('2,000 rows, each cell with a footnote', static fn (self $s): string => '<table>'.$s->repeat(2000, static fn (self $s): string => '<tr><td>'.$s->mark().'<span>'.$s->mark().'</span></td><td style="vertical-align: bottom">a<br>b<span>'.$s->words(20).'</span></td></tr>').'</table>', self::TABLE_CSS.$note);
        $shapes['footnotes-low'] = self::of('1,500 footnotes on pages 20px high', static fn (self $s): string => $s->repeat(1500, static fn (self $s): string => '<p>'.$s->mark().'<span>'.$s->mark().'</span></p>'), '@page { size: 300px 20px; margin: 0 } '.$note);
        $shapes['footnotes-per-page'] = self::of('5,000 footnotes, numbered anew on each page', static fn (self $s): string => $s->repeat(5000, static fn (self $s): string => '<p>'.$s->mark().'<span>'.$s->mark().'</span></p>'), '@page { counter-reset: footnote } '.$note);
        $shapes['backgrounds'] = self::of('10,000 boxes with borders, radius and background', static fn (self $s): string => $s->repeat(10_000, static fn (self $s): string => '<div style="border: 2px dashed #333; border-radius: 4px; background: #def; margin: 2px">'.$s->mark().'</div>'));
        $shapes['barcodes'] = self::of('2,000 QR codes', static fn (self $s): string => $s->repeat(2000, static fn (self $s, int $i): string => "<div>{$s->mark()} <barcode type=\"qr\" value=\"https://example.org/$i\"></barcode></div>"));

        // Images
        $shapes['images-2000'] = new self('2,000 different PNG images', static function (self $s, string $dir): Document {
            $body = $s->repeat(2000, static fn (self $s, int $i): string => "<div>{$s->mark()} <img src=\"$i.png\" width=\"40\" height=\"20\"></div>");

            return new Document("<!DOCTYPE html>$body", $dir);
        }, static function (string $dir): void {
            for ($i = 1; $i <= 2000; $i++) {
                file_put_contents("$dir/$i.png", self::png(80, 40, $i));
            }
        });
        foreach (['image-repeated' => ['one image shown 30,000 times', 30_000, 1, false], 'images-large' => ['40 images of 2000x1500 pixels', 40, 40, false], 'images-alpha' => ['30 transparent images of 800x600 pixels', 30, 30, true]] as $name => [$what, $shown, $files, $alpha]) {
            [$width, $height] = $files === 1 ? [40, 20] : ($alpha ? [800, 600] : [2000, 1500]);
            $shapes[$name] = new self($what, static function (self $s, string $dir) use ($shown, $files): Document {
                $body = $s->repeat($shown, static fn (self $s, int $i): string => "<div>{$s->mark()} <img src=\"".($i % $files).'.png" style="width: 60px"></div>');

                return new Document("<!DOCTYPE html>$body", $dir);
            }, static function (string $dir) use ($files, $width, $height, $alpha): void {
                for ($i = 0; $i < $files; $i++) {
                    file_put_contents("$dir/$i.png", self::png($width, $height, $i, $alpha));
                }
            });
        }

        // Fonts and scripts
        foreach (['fonts-40' => 40, 'fonts-200' => 200] as $name => $count) {
            $shapes[$name] = new self("$count font files in use", static function (self $s, string $dir) use ($count): Document {
                $css = '';
                for ($i = 0; $i < $count; $i++) {
                    $css .= "@font-face { font-family: f$i; src: url($i.ttf) }\n";
                }
                $body = $s->repeat($count * 5, static fn (self $s, int $i): string => '<p style="font-family: f'.($i % $count).'">'.$s->mark().' '.self::WORDS.'</p>');

                return new Document("<!DOCTYPE html><style>$css</style>$body", $dir);
            }, static function (string $dir) use ($count): void {
                for ($i = 0; $i < $count; $i++) {
                    copy(self::FONT, "$dir/$i.ttf");
                }
            });
        }
        // The counted letter is one that shaping neither reorders nor joins.
        foreach (['bangla' => ['Bangla', 'নদীর তীর স্থিতিশীল এবং পানি পরিষ্কার ছিল কোনো ক্ষতি হয়নি ', 'ন', 3], 'hindi' => ['Hindi', 'नदी के किनारे स्थिर और पानी साफ़ था कोई नया नुकसान नहीं हुआ ', 'न', 6]] as $name => [$script, $sentence, $letter, $per]) {
            $shapes["$name-long"] = new self("$script, 2,000 paragraphs", static function (self $s) use ($sentence, $letter, $per): Document {
                [$s->letter, $s->counted] = [$letter, 2000 * 5 * $per];

                return self::html($s->repeat(2000, static fn (self $s): string => '<p>'.$s->mark().' '.str_repeat($sentence, 5).'</p>'));
            });
            $shapes["$name-paragraph"] = new self("$script, one paragraph of 1 MB", static function (self $s) use ($sentence, $letter, $per): Document {
                $times = intdiv(1_000_000, strlen($sentence));
                [$s->letter, $s->counted] = [$letter, $times * $per];

                return self::html('<p>'.str_repeat($sentence, $times).'</p>');
            });
            $shapes["$name-table"] = self::of("$script, 3,000 rows", static fn (self $s): string => '<table>'.$s->repeat(3000, static fn (self $s): string => '<tr><td>'.$s->mark().'</td><td>'.$sentence.'</td></tr>').'</table>', self::TABLE_CSS);
        }

        // Pages
        $shapes['pages-counted'] = new self('2,000 pages with header, footer and page counts', static function (self $s): Document {
            return self::html($s->repeat(2000, static fn (self $s): string => '<section><p>'.$s->mark().' '.$s->words(80).'</p></section>'), 'section + section { break-before: page } @page { @bottom-right { content: counter(page) " / " counter(pages) } }')
                ->header('<div>Report, page {page} of {pages}</div>')->footer('<div>Confidential {page}/{pages}</div>');
        });
        $shapes['pages-5001'] = self::of('5,001 forced page breaks', static fn (self $s): string => str_repeat('<div style="break-after: page">.</div>', 5001));
        $shapes['pdfa-long'] = new self('PDF/A-2b, 300 pages', static fn (self $s): Document => self::html($s->repeat(3000, static fn (self $s): string => '<p>'.$s->mark().' '.$s->words(40).'</p>'))->pdfA(PdfA::A2b));
        $shapes['pdfa-table'] = new self('PDF/A-2b, table of 5,000 rows', static fn (self $s): Document => self::html($s->table(5000, 6), self::TABLE_CSS)->pdfA(PdfA::A2b));

        // Import
        $source = static function (string $dir): void {
            $html = '<!DOCTYPE html>'.str_repeat('<div style="break-after: page">Imported page '.str_repeat(self::WORDS, 20).'</div>', 500);
            file_put_contents("$dir/in.pdf", Papyrus::html($html)->render()->bytes());
        };
        $shapes['import-append'] = new self('appends a PDF of 500 pages twice', static fn (self $s, string $dir): Document => self::html('<p>'.$s->mark().'</p>')->append("$dir/in.pdf")->append("$dir/in.pdf"), $source);
        $shapes['import-letterhead'] = new self('letterhead and watermark on 1,000 pages', static fn (self $s, string $dir): Document => self::html($s->repeat(1000, static fn (self $s): string => '<p style="break-after: page">'.$s->mark().'</p>'))->letterhead("$dir/in.pdf")->watermark('DRAFT'), $source);
        $shapes['import-documents'] = new self('appends 30 rendered documents', static function (self $s): Document {
            $document = self::html('<p>'.$s->mark().'</p>');
            for ($i = 0; $i < 30; $i++) {
                $document->append(self::html($s->repeat(200, static fn (self $s): string => '<p>'.$s->mark().' '.$s->words(30).'</p>')));
            }

            return $document;
        });

        return $shapes;
    }
}

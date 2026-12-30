<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Html;

use Dom\HTMLDocument;
use Papyrus\Budget;
use Papyrus\Html\MarkupGuard;
use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MarkupGuardTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function hostile(): iterable
    {
        $open = '';
        for ($i = 0; $i < 99; $i++) {
            $open .= "<b id=$i>";
        }
        $blocks = str_repeat('<p>x</p>', 20_000);
        $bomb = "<p>$open</p>$blocks";

        yield 'reopened formatting' => [$bomb];
        yield 'few reopened formatting' => ['<p><b><i><u></p>'.str_repeat('<p>x</p>', 40_000)];
        yield 'comment in annotation-xml style' => ['<math><annotation-xml encoding="text/html"><style><!--</style></annotation-xml></math>'.$bomb];
        yield 'end tags in annotation-xml style' => ["<p>$open<math><annotation-xml encoding=\"text/html\"><style>".str_repeat('</b>', 99)."</style></annotation-xml></math></p>$blocks"];
        yield 'self-closing style in ignored svg' => ['<select><svg><style/></select>'.$bomb];
        yield 'end tags behind a marker' => ["<p>$open<object></p>".str_repeat('</b>', 99).'</object>'.$blocks];
        yield 'cells outside a table' => [str_repeat('<td><b><i><u></td>', 30).$blocks];
        yield 'buttons' => [$open.str_repeat('<button>x', 20_000)];
        yield 'end tags that add elements' => [str_repeat('</p>', 200_000)];
        yield 'quotes in a tag' => [str_repeat('<p """""""""""""""""""">', 6000)];
        yield 'slashes in a tag' => [str_repeat('<p'.str_repeat('/', 100).'>', 1100)];
        yield 'attributes without spaces' => [str_repeat('<p a=""b=""c=""d=""e="">', 20_000)];
        yield 'many attributes' => [str_repeat('<p a b c d e f g h>', 25_000)];
        yield 'control characters' => [str_repeat("\x01", 200_000)];
        yield 'many elements' => [str_repeat('<p></p>', 100_001)];
    }

    #[Test]
    #[DataProvider('hostile')]
    public function hostile_markup_is_refused(string $html): void
    {
        $this->expectException(PapyrusException::class);

        MarkupGuard::check($html, new Limits());
    }

    /** Elements whose text the parser may or may not read as markup. */
    #[Test]
    public function no_tag_is_left_in_comments_or_raw_text(): void
    {
        $inside = str_repeat('<b id=1>', 3);
        foreach (['<!--%s-->', '<style>%s</style>', '<textarea>%s</textarea>', '<title>%s</title>', '<script>%s</script>',
            '<iframe>%s</iframe>', '<xmp>%s</xmp>', '<plaintext>%s', '<svg><![CDATA[%s]]></svg>', '<style>%s', '<!-- %s'] as $form) {
            self::assertStringNotContainsString('<b', MarkupGuard::check(sprintf($form, $inside), new Limits()), $form);
        }
    }

    #[Test]
    public function rewriting_keeps_the_meaning(): void
    {
        $html = '<!DOCTYPE html><title>a <b> &amp; c</title><style><!-- p::after { content: "</p><!--" } --></style>'
            .'<textarea>1 <i> 2</textarea><xmp>'."\n".'<em>&amp;</xmp><p><!-- x -->y</p><svg><title/></svg><p>z';
        $document = HTMLDocument::createFromString(MarkupGuard::check($html, new Limits()), LIBXML_NOERROR, 'UTF-8');

        self::assertSame('a <b> & c', $document->title);
        self::assertSame(' p::after { content: "\3c /p>\3c !--" } -->', $document->querySelector('style')?->textContent);
        self::assertSame('1 <i> 2', $document->querySelector('textarea')?->textContent);
        self::assertSame("\n<em>&amp;", $document->querySelector('pre')?->textContent);
        self::assertSame(['y', 'z'], array_map(
            static fn ($p): string => (string) $p->textContent,
            iterator_to_array($document->querySelectorAll('p'), false),
        ));
    }

    #[Test]
    public function linked_files_do_not_show_up_in_warnings(): void
    {
        $directory = sys_get_temp_dir().'/papyrus-guard-'.bin2hex(random_bytes(6));
        mkdir($directory);
        file_put_contents("$directory/config.php", '<?php $password = "hunter2";');
        file_put_contents("$directory/site.css", 'hunter2 { color red } p { colr: red; width hunter2; x: } } hunter2');

        try {
            $html = '<link rel=stylesheet href=config.php><link rel=stylesheet href="config.php?.css">'
                .'<link rel=stylesheet href="site.css?v=2"><p>x';
            $warnings = implode("\n", Papyrus::html($html, $directory)->render()->warnings());
        } finally {
            unlink("$directory/config.php");
            unlink("$directory/site.css");
            rmdir($directory);
        }

        self::assertStringNotContainsString('hunter2', $warnings);
        self::assertStringContainsString('ending in .css', $warnings);
        self::assertStringContainsString('"colr"', $warnings);
        self::assertStringContainsString('linked stylesheet', $warnings);
    }

    public function testCommentsInOrdinaryTextAreCheap(): void
    {
        $row = "<!-- row -->\n<tr><td class=a>abc def</td> <!-- x --> <td>1234</br>5</b></td></tr>\n";
        $page = '<html><body><!-- a -->'.str_repeat('<p>Some text<!-- c --> <b>more</b> text</p>', 500).'</body></html>'."\n";
        $html = '<table>'.str_repeat($row, 3000).'</table>'.str_repeat($page, 8).str_repeat('text <!-- c -->', 5000);

        self::assertNotSame('', Budget::run(0, static fn (): string => MarkupGuard::check($html, new Limits())));
    }
}

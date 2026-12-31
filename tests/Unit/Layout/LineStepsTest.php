<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Layout;

use Papyrus\Layout\Box;
use Papyrus\Layout\Line;
use Papyrus\Layout\LineBuilder;
use Papyrus\Layout\LineRoom;
use Papyrus\Pdf\PhpPdfFont;
use Papyrus\Tests\Unit\Html\HtmlTestCase;
use Papyrus\Text\FontRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Breaking one line at a time must give the lines that breaking the whole block gives. */
final class LineStepsTest extends HtmlTestCase
{
    /** @return iterable<string, array{string}> */
    public static function texts(): iterable
    {
        $latin = 'The survey of the river found its banks stable and the water clear, with nothing new to report. ';
        yield 'plain' => ['<p>'.str_repeat($latin, 4).'</p>'];
        yield 'indented and justified' => ['<p style="text-align: justify; text-indent: 30px">'.str_repeat($latin, 4).'</p>'];
        yield 'inline boxes' => ['<p>'.str_repeat('The <b>survey of <i>the river</i></b> <span style="padding: 0 5px; margin-left: 4px; vertical-align: 3px">found its banks</span> stable<sup>2</sup> ', 8).'</p>'];
        yield 'one long word' => ['<p style="overflow-wrap: anywhere">short '.str_repeat('0123456789', 30).' and <b>'.str_repeat('abc<i>def</i>', 20).'</b> after</p>'];
        yield 'long words that may not break' => ['<p>short '.str_repeat('0123456789', 10).' word '.str_repeat('0123456789', 9).' end</p>'];
        yield 'soft hyphens and breaks' => ['<p>'.str_repeat("Donau\u{AD}dampf\u{AD}schiff\u{AD}fahrt<br>auf der Donau ", 6).'<br></p>'];
        yield 'preserved white space' => ['<pre style="white-space: pre-wrap">'."  a\tb   c\n\n".str_repeat('more   words  ', 20)."\nend</pre>"];
        yield 'Bangla with dandas' => ['<p>'.str_repeat('আমার সোনার বাংলা। আমি তোমায় ভালোবাসি। <b>চিরদিন</b> তোমার আকাশ, তোমার বাতাস। ', 6).'</p>'];
        yield 'Hindi with dandas' => ['<p>'.str_repeat('भारत एक देश है। abc । <i>नदी के किनारे</i> स्थिर हैं॥ ', 6).'</p>'];
        yield 'dandas that begin lines' => ['<p style="font-family: serif">'.str_repeat('বাংলা<br>। ਪੰਜਾਬੀ<br>। हिन्दी<br>। ', 3).'</p>'];
        yield 'right to left' => ['<p dir="rtl">'.str_repeat('سافر العالم <b>إلى Cairo in 1920</b> ثم عاد שלום ', 8).'</p>'];
        yield 'mixed directions, justified' => ['<p style="text-align: justify">'.str_repeat('The word שלום עולם means <span dir="rtl">peace, سلام</span> here. ', 8).'</p>'];
    }

    #[Test]
    #[DataProvider('texts')]
    public function the_lines_are_those_of_the_whole_block(string $html): void
    {
        $block = $this->block($html);
        foreach ([40.0, 137.0, 300.0, 5000.0] as $width) {
            $builder = $this->builder();
            $lines = $builder->lines($block, $width);
            self::assertNotSame([], $lines);
            self::same($lines, $builder->steps($builder->text($block, $width))->lines(), "$width px");
        }
    }

    #[Test]
    #[DataProvider('texts')]
    public function breaking_can_start_again_at_every_line(string $html): void
    {
        $block = $this->block($html);
        foreach ([40.0, 137.0, 300.0] as $width) {
            $builder = $this->builder();
            $text = $builder->text($block, $width);
            $found = [];
            $steps = $builder->steps($text);
            while (($position = $steps->position()) !== null) {
                $steps = $builder->steps($text, $position);
                $line = $steps->next(new LineRoom($width));
                if ($line === null) {
                    break;
                }
                $found[] = $line;
                self::assertSame(count($found) === count($builder->lines($block, $width)), $steps->isDone());
            }
            self::same($builder->lines($block, $width), $found, "$width px");
        }
    }

    #[Test]
    public function each_line_can_have_a_room_of_its_own(): void
    {
        $steps = (new LineBuilder(new FakeFonts))->steps(
            (new LineBuilder(new FakeFonts))->text($this->block('<p style="font-size: 10px; overflow-wrap: anywhere">aa bb cc abcdefghij dd</p>'), 100.0),
        );
        $texts = [];
        foreach ([new LineRoom(50.0, 7.0), new LineRoom(20.0), new LineRoom(30.0), new LineRoom(40.0), new LineRoom(100.0)] as $room) {
            $line = $steps->next($room);
            self::assertNotNull($line);
            $texts[] = [$line->items[0]->x, implode('', array_column($line->items, 'text'))];
        }

        self::assertSame([[7.0, 'aa bb'], [0.0, 'cc'], [0.0, 'abc'], [0.0, 'defg'], [0.0, 'hij dd']], $texts);
        self::assertNull($steps->next(new LineRoom(100.0)));
        self::assertNull($steps->position());
    }

    private function builder(): LineBuilder
    {
        return new LineBuilder(new FontRegistry($this->warnings, static fn (string $source, bool $isBytes): PhpPdfFont => PhpPdfFont::load($source, $isBytes)));
    }

    private function block(string $html): Box
    {
        return $this->build($html)->children[0]->children[0];
    }

    /**
     * @param  list<Line>  $expected
     * @param  list<Line>  $found
     */
    private static function same(array $expected, array $found, string $message): void
    {
        self::assertEquals(array_map(self::read(...), $expected), array_map(self::read(...), $found), $message);
    }

    /** @return list<mixed> without the boxes themselves, which are large to compare */
    private static function read(Line $line): array
    {
        $result = [round($line->height, 6), round($line->baseline, 6)];
        foreach ($line->items as $item) {
            $result[] = [spl_object_id($item->box), round($item->x, 6), round($item->width, 6), $item->baselineShift, $item->text, $item->rtl];
        }
        foreach ($line->boxes as $area) {
            $result[] = [spl_object_id($area->box), round($area->x, 6), round($area->width, 6), round($area->y, 6), $area->isFirst, $area->isLast];
        }

        return $result;
    }
}

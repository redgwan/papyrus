<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit;

use Dom\HTMLDocument;
use Papyrus\Budget;
use Papyrus\Css\Matcher;
use Papyrus\Css\Token;
use Papyrus\Css\Tokenizer;
use Papyrus\Css\VariableBudget;
use Papyrus\Css\Variables;
use Papyrus\Css\VariableScope;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Html\LooseMarks;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\BoxNotes;
use Papyrus\Layout\InlineCollector;
use Papyrus\Layout\TableGrid;
use Papyrus\Limits;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\Document;
use Papyrus\Style\ComputedStyle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What takes much memory at once asks for it first. PHP itself has room for each of these, as
 * the limit is above what Budget leaves free, so nothing but Budget can stop them.
 */
final class BudgetTest extends TestCase
{
    private const int MEGABYTE = 1 << 20;

    /** @return iterable<string, array{\Closure(): \Closure, int}> what makes the work, and the megabytes left for it */
    public static function large(): iterable
    {
        $tokens = static fn (int $count): array => array_fill(0, $count, new Token('ident', 'a', 'a'));
        yield 'the elements in document order' => [static function (): \Closure {
            $matcher = new Matcher(HTMLDocument::createFromString(str_repeat('<p>', 60_000), LIBXML_NOERROR));

            return static fn () => $matcher->find(Tokenizer::tokenize('p ~ :empty'));
        }, 11];
        yield 'a text' => [static function (): \Closure {
            $block = self::block([self::text(str_repeat('ab ', 500_000))]);

            return static fn () => InlineCollector::collect($block, 100.0);
        }, 4];
        yield 'a value with var()' => [static function () use ($tokens): \Closure {
            $value = [new Token('function', 'var(', 'var'), new Token('ident', '--x', '--x'), new Token(')', ')'), ...$tokens(6000)];

            return static fn () => (new Variables([], new VariableScope, new Warnings, new VariableBudget(1_000_000)))->substitute($value);
        }, 3];
        yield 'many custom properties' => [static function (): \Closure {
            $many = [];
            for ($i = 0; $i < 20_000; $i++) {
                $many["--$i"] = [];
            }
            $scope = new VariableScope($many);

            return static fn () => $scope->with(array_fill_keys(array_map(static fn (int $i): string => "--x$i", range(1, 200)), []), new VariableBudget(1_000_000));
        }, 1];
        yield 'many tokens from var()' => [static fn (): \Closure => static fn () => (new VariableBudget(1_000_000))->chargeUse(10_000), 5];
        yield 'marks' => [static function (): \Closure {
            $loose = self::block([]);
            $loose->notes = new BoxNotes;
            $loose->notes->loose = true;
            $loose->notes->marks = array_fill(0, 20_000, ['id', 'a', '']);
            $root = self::block([$loose, self::block([self::text('x')])]);

            return static fn () => LooseMarks::place($root);
        }, 5];
        yield 'cells' => [static function (): \Closure {
            $row = self::block([]);
            for ($i = 0; $i < 30_000; $i++) {
                $row->children[] = self::block([]);
            }
            $table = self::block([self::block([$row])]);

            return static fn () => new TableGrid($table, new Limits);
        }, 1];
    }

    /** @param \Closure(): \Closure $prepare */
    #[DataProvider('large')]
    public function testMemoryIsAskedForFirst(\Closure $prepare, int $megabytes): void
    {
        $work = $prepare();
        [$message, $grown] = self::withRoomFor($work, $megabytes);

        self::assertSame('The document needs more memory than memory_limit allows.', $message);
        // It stopped before it took much more than it was given.
        self::assertLessThan(max($megabytes, 4), $grown);
    }

    public function testALongWarningIsNotCopied(): void
    {
        $long = str_repeat("a\xFF", 3 * self::MEGABYTE);
        $warnings = new Warnings;
        [, $grown] = self::withRoomFor(static fn () => $warnings->add($long), 20);

        self::assertLessThan(1, $grown);
    }

    /** Soft shadows and patterns inside a group take many drawing instructions. */
    public function testTheGroupsOfAFinishedPageAreCompressed(): void
    {
        $page = (new Document)->addPage();
        $page->beginGroup();
        for ($i = 0; $i < 1000; $i++) {
            $page->fillRect(0, 0, 10, 10, 1, 0, 0);
        }
        $page->endGroup(null);
        $size = strlen($page->groups()['Grp1']);
        $page->finish();

        self::assertGreaterThan(10_000, $size);
        self::assertSame($size, $page->unpackedSize());
        self::assertLessThan($size / 10, strlen($page->groups()['Grp1']));
    }

    /** @return array{string, float} the message of the exception, and by how many megabytes memory grew at most */
    private static function withRoomFor(\Closure $work, int $megabytes): array
    {
        gc_collect_cycles();
        gc_mem_caches();
        $before = memory_get_usage(true);
        $free = $before + $megabytes * self::MEGABYTE;
        $limit = ini_get('memory_limit');
        // Budget keeps 8 MB or a tenth free.
        ini_set('memory_limit', (string) max($free + 8 * self::MEGABYTE, (int) ceil($free / 0.9)));
        memory_reset_peak_usage();
        try {
            Budget::run(0, static function () use ($work): bool {
                $work();

                return true;
            });
            $message = '';
        } catch (PapyrusException $error) {
            $message = $error->getMessage();
        } finally {
            $grown = (memory_get_peak_usage(true) - $before) / self::MEGABYTE;
            ini_set('memory_limit', (string) $limit);
        }

        return [$message, $grown];
    }

    /** @param list<Box> $children */
    private static function block(array $children): Box
    {
        static $style = new ComputedStyle(display: 'block');
        $box = new Box(BoxKind::Block, $style);
        $box->children = $children;

        return $box;
    }

    private static function text(string $text): Box
    {
        $box = new Box(BoxKind::Text, new ComputedStyle);
        $box->text = $text;

        return $box;
    }
}

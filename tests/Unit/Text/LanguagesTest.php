<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text;

use Papyrus\BookWord;
use Papyrus\PapyrusException;
use Papyrus\Text\Languages;
use Papyrus\Tools\LanguageCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/LanguageCheck.php';

/** Walks the data files of all languages and says in plain words what is wrong with one. */
final class LanguagesTest extends TestCase
{
    private const string ROOT = __DIR__.'/../../..';

    /** @return iterable<string, array{string}> */
    public static function files(): iterable
    {
        foreach (glob(self::ROOT.'/src/Text/languages/*.php') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[Test]
    #[DataProvider('files')]
    public function the_file_is_well_formed(string $file): void
    {
        self::assertMatchesRegularExpression('/^[a-z]{2,3}(-hant)?\.php$/D', basename($file), 'Name the file by the language code, such as bn.php.');
        self::assertSame([], LanguageCheck::problems($file), basename($file));
    }

    /** @return iterable<string, array{string, string}> the file and what is said about it */
    public static function broken(): iterable
    {
        $bangla = (string) file_get_contents(self::ROOT.'/src/Text/languages/bn.php');
        $edit = static fn (string $from, string $to): string => str_replace($from, $to, $bangla);

        yield 'byte order mark' => ["\u{FEFF}".$bangla, 'byte order mark'];
        yield 'text before' => ["\n".$bangla, 'must begin with <?php'];
        yield 'parse error' => [$edit("'ভূমিকা',", "'ভূমিকা'"), 'PHP cannot read the file'];
        yield 'no return' => [$edit('return [', '$words = ['), 'gives nothing back'];
        yield 'doubled key' => [$edit("'contents' =>", "'index' => 'x',\n        'contents' =>"), '"index" is written twice'];
        yield 'missing entry' => [$edit("'native' => 'বাংলা',", ''), '"native" is missing'];
        yield 'no number' => [$edit("'অধ্যায় {n}'", "'অধ্যায়'"), 'words: "chapter" needs {n} once'];
        yield 'unknown word' => [$edit("'contents' =>", "'chaptr' =>"), 'words: "chaptr" is not a word Papyrus knows'];
        yield 'normal form' => [$edit('সূচিপত্র', "\u{09DF}"), 'words: "contents" is not in the normal form NFC'];
        yield 'format' => [$edit("'digits' => 'bengali'", "'digits' => 'bangla'"), 'digits: "bangla" is not a number format'];
        yield 'pair needed' => [$edit("'অধ্যায় {n}'", "'{n}. অধ্যায়'"), "write ['word', 'pattern']"];
    }

    #[Test]
    #[DataProvider('broken')]
    public function problems_are_told_in_plain_words(string $code, string $said): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'papyrus');
        file_put_contents($file, $code);
        $problems = LanguageCheck::problems($file);
        unlink($file);

        self::assertStringContainsString($said, implode("\n", $problems));
    }

    #[Test]
    public function the_bangla_words_are_the_ones_a_reader_approved(): void
    {
        $approved = ['volume' => 'খণ্ড', 'part' => 'পর্ব', 'chapter' => 'অধ্যায়', 'section' => 'অনুচ্ছেদ', 'appendix' => 'পরিশিষ্ট',
            'annex' => 'সংযুক্তি', 'figure' => 'চিত্র', 'table' => 'সারণি', 'note' => 'টীকা', 'page' => 'পৃষ্ঠা', 'contents' => 'সূচিপত্র',
            'foreword' => 'মুখবন্ধ', 'preface' => "প্রাক্\u{200C}কথন", 'introduction' => 'ভূমিকা', 'dedication' => 'উৎসর্গ',
            'acknowledgements' => 'কৃতজ্ঞতা স্বীকার', 'conclusion' => 'উপসংহার', 'bibliography' => 'গ্রন্থপঞ্জি', 'glossary' => 'শব্দকোষ',
            'index' => 'নির্ঘণ্ট'];

        self::assertCount(20, $approved);
        foreach (BookWord::cases() as $word) {
            self::assertSame($approved[$word->value], $word->in('bn'), $word->name);
            if ($word->takesNumber()) {
                self::assertSame("{$approved[$word->value]} {n}", $word->pattern('bn'), $word->name);
            }
        }
        self::assertTrue(Languages::get('bn')['checked']);
    }

    #[Test]
    public function the_issue_form_asks_for_the_same_words(): void
    {
        $form = (string) file_get_contents(self::ROOT.'/.github/ISSUE_TEMPLATE/language.yml');
        self::assertSame(1, preg_match('/value: \|\n((?: {8}.*\n)+)/', $form, $m));
        preg_match_all('/^ {8}([A-Za-z]+)( \{n\})?:/m', $m[1] ?? '', $lines, PREG_SET_ORDER);

        self::assertSame(
            array_map(static fn (BookWord $w): array => [$w->name, $w->takesNumber()], BookWord::cases()),
            array_map(static fn (array $line): array => [$line[1], isset($line[2])], $lines),
        );
    }

    #[Test]
    public function the_table_of_languages_is_up_to_date(): void
    {
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(self::ROOT.'/tools/languages.php').' --check 2>&1', $output, $status);

        self::assertSame(0, $status, implode("\n", $output));
    }

    #[Test]
    public function words_are_read_and_numbered_in_the_order_of_the_language(): void
    {
        self::assertSame('অধ্যায়', BookWord::Chapter->in('bn'));
        self::assertSame('অধ্যায় ১', BookWord::Chapter->numbered(1, 'bn-BD'));
        self::assertSame('পরিশিষ্ট ক', BookWord::Appendix->numbered(1, 'bn'));
        self::assertSame('সংযুক্তি ক', BookWord::Annex->numbered(1, 'bn'));
        self::assertSame('পরিশিষ্ট অ', BookWord::Appendix->numbered(1, 'bn', 'bengali-vowels'));
        self::assertSame('第3章', BookWord::Chapter->numbered(3, 'zh'));
        self::assertSame('章', BookWord::Chapter->in('ja'));
        self::assertSame('제2장', BookWord::Chapter->numbered(2, 'KO'));
        self::assertSame('3. Bölüm', BookWord::Chapter->numbered(3, 'tr'));
        self::assertSame('第1節', BookWord::Section->numbered(1, 'zh-TW'));
        self::assertSame('第1节', BookWord::Section->numbered(1, 'zh-Hans-HK'));
        self::assertSame('第1節', BookWord::Section->numbered(1, 'zh-Hant-CN'));
        self::assertSame('Appendix B', BookWord::Appendix->numbered(2, 'en_GB'));
        self::assertSame('সূচিপত্র', BookWord::Contents->in('bn'));
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function mistakes(): iterable
    {
        yield 'language' => [static fn (): string => BookWord::Chapter->in('xx'), 'Unknown language "xx"'];
        yield 'path' => [static fn (): string => BookWord::Chapter->in('../bn'), 'Unknown language'];
        yield 'format' => [static fn (): string => BookWord::Chapter->numbered(1, 'bn', 'bangla'), 'Unknown number format "bangla"'];
        yield 'bullet' => [static fn (): string => BookWord::Chapter->numbered(1, 'bn', 'disc'), 'Unknown number format'];
        yield 'no number' => [static fn (): string => BookWord::Index->numbered(1, 'bn'), 'takes no number'];
        yield 'word left out' => [static fn (): string => BookWord::Annex->in('ml'), 'no word for "annex" in Malayalam'];
    }

    /** @param \Closure(): mixed $call */
    #[Test]
    #[DataProvider('mistakes')]
    public function mistakes_are_exceptions(\Closure $call, string $message): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage($message);

        $call();
    }

    #[Test]
    public function the_table_says_of_each_language_whether_a_reader_checked_it(): void
    {
        $table = (string) file_get_contents(self::ROOT.'/docs/languages-table.md');
        foreach (Languages::codes() as $code) {
            // Loading a malformed file would end the run before its plain message is shown.
            self::assertSame([], LanguageCheck::problems(self::ROOT."/src/Text/languages/$code.php"));
            $checked = Languages::get($code)['checked'] ? 'yes' : 'no';

            self::assertMatchesRegularExpression("/^\\| `$code` \\|[^|]+\\| $checked \\|/m", $table);
        }
    }
}

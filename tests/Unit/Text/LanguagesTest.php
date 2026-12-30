<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Text;

use Papyrus\BookWord;
use Papyrus\PapyrusException;
use Papyrus\Style\CounterFormat;
use Papyrus\Text\Languages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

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
        self::assertSame([], self::problems(require $file), basename($file));
    }

    #[Test]
    public function problems_are_told_in_plain_words(): void
    {
        $data = require self::ROOT.'/src/Text/languages/bn.php';
        $data['words']['chapter'] = 'অধ্যায়';
        $data['words']['chaptr'] = 'x {n}';
        $data['words']['contents'] = "\u{09AF}\u{09BC} \u{09DF}";
        $data['digits'] = 'bangla';
        unset($data['native']);
        $said = implode("\n", self::problems($data));

        foreach (['"native" is missing', 'words: "chapter" needs {n} once', 'words: "chaptr" is not a word Papyrus knows',
            'words: "contents" is not in the normal form NFC', 'digits: "bangla" is not a number format'] as $problem) {
            self::assertStringContainsString($problem, $said);
        }
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private static function problems(array $data): array
    {
        $problems = [];
        foreach (['name' => 'string', 'native' => 'string', 'checked' => 'boolean', 'digits' => 'string', 'formats' => 'array', 'unsure' => 'array', 'words' => 'array'] as $key => $type) {
            if (! isset($data[$key]) || gettype($data[$key]) !== $type) {
                $problems[] = "\"$key\" is missing or is not a $type";
            }
        }
        foreach (array_diff(array_keys($data), ['name', 'native', 'checked', 'digits', 'formats', 'unsure', 'words']) as $key) {
            $problems[] = "\"$key\" is not an entry of a language file";
        }
        $formats = (array) ($data['formats'] ?? []);
        foreach (['digits' => $data['digits'] ?? 'decimal', ...$formats] as $key => $format) {
            try {
                CounterFormat::check(is_string($format) ? $format : '?');
            } catch (PapyrusException) {
                $problems[] = "$key: \"".(is_string($format) ? $format : '?').'" is not a number format';
            }
        }
        foreach ([...array_keys($formats), ...(array) ($data['unsure'] ?? [])] as $key) {
            if (BookWord::tryFrom((string) $key) === null) {
                $problems[] = "formats and unsure: \"$key\" is not a word Papyrus knows";
            }
        }
        foreach ((array) ($data['words'] ?? []) as $key => $entry) {
            $word = BookWord::tryFrom((string) $key);
            if ($word === null) {
                $problems[] = "words: \"$key\" is not a word Papyrus knows";

                continue;
            }
            $texts = (array) $entry;
            $pattern = $texts[is_array($entry) ? 1 : 0] ?? null;
            if (is_array($entry) && (! $word->takesNumber() || count($entry) !== 2)) {
                $problems[] = "words: \"$key\" is a pair; only a word with a number may be [word, pattern]";
            } elseif (! is_string($pattern) || array_filter($texts, static fn (mixed $t): bool => ! is_string($t) || trim($t) !== $t || $t === '') !== []) {
                $problems[] = "words: \"$key\" is empty or starts or ends with a space";
            } elseif (substr_count($pattern, '{n}') !== ($word->takesNumber() ? 1 : 0)) {
                $problems[] = "words: \"$key\" ".($word->takesNumber() ? 'needs {n} once' : 'takes no number');
            } elseif ($word->takesNumber() && ! is_array($entry) && preg_match('/^(\{n\} ?\p{L}[^{}]*|[^{}]*[\p{L}\p{M}] ?\{n\})$/u', $pattern) !== 1) {
                $problems[] = "words: \"$key\": the word cannot be told from the pattern; write ['word', 'pattern']";
            } elseif (class_exists(\Normalizer::class) && ! array_all($texts, static fn (string $t): bool => \Normalizer::isNormalized($t))) {
                $problems[] = "words: \"$key\" is not in the normal form NFC";
            }
        }

        return $problems;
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
    public function only_bangla_is_checked_by_a_reader(): void
    {
        self::assertSame(['bn'], array_values(array_filter(Languages::codes(), static fn (string $code): bool => Languages::get($code)['checked'])));
    }
}

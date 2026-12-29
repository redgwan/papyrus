<?php

declare(strict_types=1);

namespace Papyrus\Tests\Wpt;

use PHPUnit\Framework\TestCase;

/** The chosen web-platform-tests give what tests/Wpt/tests.txt says they give (docs/adr/0020). */
final class WptTest extends TestCase
{
    public function testTheChosenTestsGiveWhatTheListSays(): void
    {
        if (! Pages::available()) {
            if ((string) getenv('CI') !== '') {
                self::fail('The web-platform-tests need pdftoppm (poppler-utils).');
            }
            self::markTestSkipped('The web-platform-tests need pdftoppm (poppler-utils).');
        }
        $runner = new Runner(TestList::ROOT);
        $changes = [];
        foreach (TestList::read() as $path => $expected) {
            $result = $runner->run($path);
            if ($result->outcome->value !== $expected) {
                $changes[] = "$expected -> {$result->outcome->value} $path {$result->detail}";
            }
        }

        self::assertSame(
            [],
            $changes,
            "Tests no longer give what the list says. A new failure is a regression; if every change\n"
            ."is intended, run: php tools/wpt.php --update",
        );
    }

    public function testTheResultsTableMatchesTheList(): void
    {
        self::assertSame(TestList::report(TestList::read()), file_get_contents(TestList::REPORT), 'Run php tools/wpt.php --update');
    }
}

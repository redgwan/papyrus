<?php

declare(strict_types=1);

namespace Papyrus\Tests\Wpt;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No chosen web-platform-test stopped passing or began to end in an error (docs/adr/0020).
 * Other changes are printed only, so that a merged feature does not break CI.
 */
#[Group('wpt')]
final class WptTest extends TestCase
{
    public function testNoPassIsLost(): void
    {
        if (! Pages::available()) {
            if ((string) getenv('CI') !== '') {
                self::fail('The web-platform-tests need pdftoppm (poppler-utils).');
            }
            self::markTestSkipped('The web-platform-tests need pdftoppm (poppler-utils).');
        }
        $runner = new Runner(TestList::ROOT);
        $regressions = $other = [];
        foreach (TestList::read() as $path => $listed) {
            $result = $runner->run($path);
            $now = $result->outcome->value;
            if ($now !== $listed) {
                $change = "$listed -> $now $path {$result->detail}";
                if (TestList::isRegression($listed, $now)) {
                    $regressions[] = $change;
                } else {
                    $other[] = $change;
                }
            }
        }
        if ($other !== []) {
            fwrite(STDERR, "\nwpt: outcomes that differ from the list, to take in with php tools/wpt.php --update:\n".implode("\n", $other)."\n");
        }

        self::assertSame([], $regressions, 'Tests stopped passing or began to end in an error.');
    }
}

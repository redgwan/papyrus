<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Effects;

use Papyrus\Papyrus;
use Papyrus\PdfResult;
use PHPUnit\Framework\TestCase;

abstract class EffectsTestCase extends TestCase
{
    /** A 400x400px page whose body starts at (0, 0). */
    protected const string PAGE = '@page { size: 400px 400px; margin: 0 } body { margin: 0 } ';

    protected static function render(string $css, string $body = '<div></div>'): PdfResult
    {
        return Papyrus::html('<style>'.self::PAGE.$css.'</style>'.$body)
            ->created(new \DateTimeImmutable('2026-01-01T00:00:00Z'))->render();
    }

    /** Everything the streams of a PDF hold, unpacked, in the order of the file. */
    protected static function streams(PdfResult $result): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $result->bytes(), $matches);

        return implode("\n", array_map(static function (string $data): string {
            $plain = @gzuncompress($data);

            return $plain === false ? $data : $plain;
        }, $matches[1]));
    }
}

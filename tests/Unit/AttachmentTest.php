<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit;

use Papyrus\Attachment;
use Papyrus\Limits;
use Papyrus\Papyrus;
use Papyrus\PapyrusException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Attachment::class)]
final class AttachmentTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function badNames(): iterable
    {
        foreach (['', '.', '..', '../a', 'a/b', 'a\\b', "a\0b", "a\nb", "a\u{202E}b", "\xFF", str_repeat('n', 256)] as $i => $name) {
            yield "name $i" => [$name];
        }
    }

    #[DataProvider('badNames')]
    public function testNamesThatReadersCouldNotSaveSafelyAreRefused(string $name): void
    {
        $this->expectException(PapyrusException::class);
        new Attachment($name, '');
    }

    public function testTypeMustBeAMimeType(): void
    {
        $this->expectException(PapyrusException::class);
        new Attachment('a', '', 'text/x >> /JS');
    }

    public function testLimitsAreChecked(): void
    {
        foreach ([
            'maxAttachments' => Papyrus::html('x')->limits(new Limits(maxAttachments: 1))->attach(new Attachment('a', ''))->attach(new Attachment('b', '')),
            'maxAttachmentBytes' => Papyrus::html('x')->limits(new Limits(maxAttachmentBytes: 3))->attach(new Attachment('a', 'long')),
            'Two attachments' => Papyrus::html('x')->attach(new Attachment('a', ''))->attach(new Attachment('a', '')),
        ] as $message => $document) {
            try {
                $document->render();
                self::fail($message);
            } catch (PapyrusException $error) {
                self::assertStringContainsString($message, $error->getMessage());
            }
        }
    }
}

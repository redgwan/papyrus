<?php

declare(strict_types=1);

namespace Papyrus\Tests\Wpt;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The runner on small tests of our own, above all that it gives no undeserved pass. */
final class RunnerTest extends TestCase
{
    private const string BOX = '<div style="width:100px;height:50px;background:green"></div>';

    /** A green pixel, to draw the same box as an image */
    private const string PIXEL = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNgaGAAAAEEAIFw9selAAAAAElFTkSuQmCC';

    private string $folder;

    protected function setUp(): void
    {
        if (! Pages::available()) {
            self::markTestSkipped('pdftoppm (poppler-utils) is missing');
        }
        $this->folder = sys_get_temp_dir().'/papyrus-wpt-test-'.bin2hex(random_bytes(8));
        mkdir("{$this->folder}/css", 0700, true);
    }

    protected function tearDown(): void
    {
        if (isset($this->folder)) {
            array_map(unlink(...), glob("{$this->folder}/css/*") ?: []);
            rmdir("{$this->folder}/css");
            rmdir($this->folder);
        }
    }

    /** @return iterable<string, array{Outcome, string, string}> */
    public static function reftests(): iterable
    {
        $match = '<link rel="match" href="ref.html">';
        $mismatch = '<link rel="mismatch" href="ref.html">';
        $moved = '<div style="margin-left:1px;width:100px;height:50px;background:green"></div>';
        $divided = '<div style="width:100px;height:25px;background:green"></div><div style="width:100px;height:25px;background:green"></div>';

        yield 'the same' => [Outcome::Pass, $match.self::BOX, self::BOX];
        yield 'drawn in two parts' => [Outcome::Pass, $match.self::BOX, $divided];
        yield 'off by a pixel' => [Outcome::Fail, $match.self::BOX, $moved];
        yield 'another colour' => [Outcome::Fail, $match.self::BOX, str_replace('green', '#080', self::BOX)];
        yield 'mismatch of different pages' => [Outcome::Pass, $mismatch.self::BOX, $moved];
        yield 'mismatch of equal pages' => [Outcome::Fail, $mismatch.self::BOX, self::BOX];
        yield 'both blank' => [Outcome::Blank, $match.'<div></div>', '<p></p>'];
        // Both sides lose the space and look alike.
        yield 'both ignore a property' => [Outcome::Unsupported, $match.'<div style="word-spacing:9px">a</div>', '<div style="word-spacing:9px">a</div>'];
        yield 'the reference ignores a property' => [Outcome::Unsupported, $match.'a', '<div style="word-spacing:9px">a</div>'];
        yield 'needs a script' => [Outcome::Unsupported, $match.self::BOX.'<script>x()</script>', self::BOX];
        yield 'no reference' => [Outcome::Unsupported, self::BOX, self::BOX];
        yield 'a missing reference' => [Outcome::Error, '<link rel="match" href="none.html">'.self::BOX, self::BOX];
    }

    #[DataProvider('reftests')]
    public function testReftest(Outcome $expected, string $test, string $reference): void
    {
        $result = $this->runWith('test.html', $test, $reference);

        self::assertSame($expected, $result->outcome, $result->detail);
    }

    public function testAnImageAndAFillAtOnePlaceAreAlike(): void
    {
        // At a height of a fraction of a pixel, where pdftoppm rounds the two differently.
        $above = '<div style="height:10.4px"></div>';
        $image = $above.'<img style="display:block;width:100px;height:50px" src="'.self::PIXEL.'">';

        $result = $this->runWith('test.html', '<link rel="match" href="ref.html">'.$above.self::BOX, $image);

        self::assertSame(Outcome::Pass, $result->outcome, $result->detail);
    }

    public function testXhtmlIsReadAsXhtmlMeansIt(): void
    {
        $style = '<style type="text/css"><![CDATA[ div { width: 100px; height: 50px; background: green } ]]></style>';

        $result = $this->runWith('test.xht', '<link rel="match" href="ref.html" />'.$style.'<div /><p>a</p>', '<style>div { width: 100px; height: 50px; background: green }</style><div></div><p>a</p>');

        self::assertSame(Outcome::Pass, $result->outcome, $result->detail);
    }

    /** @return iterable<string, array{Outcome, string}> */
    public static function sizes(): iterable
    {
        $box = 'style="width:100px;height:50px;border:5px solid;margin-left:20px"';

        yield 'right' => [Outcome::Pass, "<div class=c $box data-expected-width=110 data-expected-height=60 data-offset-x=28 data-expected-client-width=100></div>"];
        yield 'wrong' => [Outcome::Fail, "<div class=c $box data-expected-width=100></div>"];
        yield 'a child of the selected' => [Outcome::Fail, '<div class=c><div data-expected-height=3></div></div>'];
        yield 'what cannot be checked' => [Outcome::Unsupported, "<div class=c $box data-expected-margin-left=20></div>"];
        yield 'no box of its own' => [Outcome::Unsupported, '<div class=c><span data-expected-width=1>a</span></div>'];
        yield 'nothing stated' => [Outcome::Unsupported, '<div class=c></div>'];
        yield 'a warning' => [Outcome::Unsupported, '<div class=c style="word-spacing:9px" data-expected-width=1></div>'];
    }

    #[DataProvider('sizes')]
    public function testStatedSizes(Outcome $expected, string $body): void
    {
        $scripts = '<script src="/resources/testharness.js"></script><script src="/resources/check-layout-th.js"></script>';

        $result = $this->runWith('test.html', $scripts.'<body onload="checkLayout(\'.c\')">'.$body, '');

        self::assertSame($expected, $result->outcome, $result->detail);
    }

    public function testOtherScriptsExcludeASizeTest(): void
    {
        $body = '<script src="/resources/check-layout-th.js"></script><div class=c data-expected-width=1></div><script>grow(); checkLayout(".c")</script>';

        self::assertSame('needs JavaScript', $this->runWith('test.html', $body, '')->detail);
    }

    public function testOnlyALostPassOrANewErrorIsARegression(): void
    {
        self::assertTrue(TestList::isRegression('pass', 'unsupported'));
        self::assertTrue(TestList::isRegression('fail', 'error'));
        self::assertFalse(TestList::isRegression('fail', 'pass'));
        self::assertFalse(TestList::isRegression('unsupported', 'fail'));
        self::assertFalse(TestList::isRegression('error', 'error'));
    }

    public function testATestMayTakeAwayTheBodyMargin(): void
    {
        $test = '<link rel="match" href="ref.html"><style>body { margin: 0 }</style>'.self::BOX;

        self::assertSame(Outcome::Fail, $this->runWith('test.html', $test, self::BOX)->outcome);
    }

    public function testWithoutItsCssATestIsAnotherPage(): void
    {
        file_put_contents("{$this->folder}/css/test.html", '<link rel="match" href="ref.html">'.self::BOX.'<p>a</p>');
        file_put_contents("{$this->folder}/css/ref.html", self::BOX.'<p>a</p>');
        $runner = new Runner($this->folder);

        self::assertSame(Outcome::Pass, $runner->run('css/test.html')->outcome);
        self::assertSame(Outcome::Fail, $runner->run('css/test.html', bare: true)->outcome);
    }

    private function runWith(string $name, string $test, string $reference): Result
    {
        file_put_contents("{$this->folder}/css/$name", "<!DOCTYPE html>$test");
        file_put_contents("{$this->folder}/css/ref.html", "<!DOCTYPE html>$reference");

        return (new Runner($this->folder))->run("css/$name");
    }
}

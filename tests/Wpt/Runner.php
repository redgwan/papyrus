<?php

declare(strict_types=1);

namespace Papyrus\Tests\Wpt;

use Papyrus\Limits;
use Papyrus\Papyrus;

/** Runs one test of web-platform-tests with Papyrus, without a browser (docs/adr/0020). */
final class Runner
{
    /** The window in which WPT draws a reftest */
    private const array SCREEN = [800, 600];

    /** The paper and margin with which WPT prints one, in CSS pixels */
    private const array PAPER = [480, 288, 48];

    public function __construct(private readonly string $root)
    {
    }

    /** @param bool $bare Whether to drop the test's own CSS; its reference keeps it */
    public function run(string $path, bool $bare = false): Result
    {
        try {
            $test = new Source($this->root, $path);
            $excluded = $test->excluded();
            if ($excluded !== null) {
                return new Result(Outcome::Unsupported, $excluded);
            }
            $selectors = $test->layoutSelectors();
            if ($bare) {
                $test = $test->withoutCss();
            }
            if ($selectors !== []) {
                return (new LayoutCheck(...self::SCREEN))->run($test, $selectors, $this->ahem($test));
            }

            return $this->reftest($test);
        } catch (\Throwable $e) {
            return new Result(Outcome::Error, $e::class.': '.$e->getMessage());
        }
    }

    private function reftest(Source $test): Result
    {
        $references = $test->references();
        if ($references === []) {
            return new Result(Outcome::Unsupported, 'names no reference');
        }
        $print = $test->isPrint();
        [$pages, $warnings] = $this->render($test, $print);
        if ($warnings !== []) {
            return new Result(Outcome::Unsupported, $warnings[0]);
        }
        $blank = Pages::blank($pages);
        [$difference, $pixels] = $test->fuzziness();

        // One of the "match" references suffices; every "mismatch" reference must differ.
        $matched = null;
        $failed = null;
        foreach ($references as [$match, $path]) {
            $reference = new Source($this->root, $path);
            if (preg_match('~<script\b~i', $reference->html) === 1) {
                return new Result(Outcome::Unsupported, 'the reference needs JavaScript');
            }
            [$other, $warnings] = $this->render($reference, $print);
            if ($warnings !== []) {
                return new Result(Outcome::Unsupported, 'reference: '.$warnings[0]);
            }
            [$largest, $count] = Pages::difference($pages, $other);
            if ($match) {
                $same = $count === 0 || ($largest <= $difference && $count <= $pixels);
                $matched = $matched || $same;
                $failed ??= $same ? null : ($count === PHP_INT_MAX ? 'the page count or size differs' : "differs from $path");
            } elseif ($count === 0) {
                return new Result($blank ? Outcome::Blank : Outcome::Fail, "no different from $path");
            }
        }
        if ($matched === false) {
            return new Result(Outcome::Fail, (string) $failed);
        }

        return $blank ? new Result(Outcome::Blank, 'nothing was drawn') : new Result(Outcome::Pass);
    }

    /** @return array{list<string>, list<string>} The pages as pictures, and Papyrus's warnings */
    private function render(Source $source, bool $print): array
    {
        [$width, $height] = $print ? self::PAPER : self::SCREEN;
        $margin = $print ? self::PAPER[2].'px' : '0';
        $document = Papyrus::html($source->document(), $this->root)
            ->page([$width.'px', $height.'px'], margin: $margin)
            ->limits(new Limits(maxPages: Pages::MAX_PAGES, maxSeconds: 20));
        $ahem = $this->ahem($source);
        if ($ahem !== null) {
            $document->font('Ahem', $ahem);
        }
        $result = $document->render();

        return $result->warnings() !== [] ? [[], $result->warnings()] : [Pages::draw($result->bytes()), []];
    }

    /** WPT's test font, whose glyphs are squares of the font size. */
    private function ahem(Source $source): ?string
    {
        $path = "{$this->root}/fonts/Ahem.ttf";

        return $source->usesAhem() && is_file($path) ? $path : null;
    }
}

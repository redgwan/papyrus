<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Effects;

use Papyrus\Paint\Matrix;
use Papyrus\Style\Length;
use PHPUnit\Framework\Attributes\Test;

final class TransformTest extends EffectsTestCase
{
    private const string BOX = 'div { width: 100px; height: 50px; background: red } ';

    #[Test]
    public function functionsApplyAboutTheOrigin(): void
    {
        $centre = [new Length(0, 50), new Length(0, 50)];
        $matrix = Matrix::of([['translate', [new Length(0, 100), new Length(5)]], ['rotate', [90.0]]], $centre, 0, 0, 100, 50);

        // The centre only moves; the top left corner turns about it first.
        self::assertEqualsWithDelta([150.0, 30.0], $matrix->apply(50, 25), 1e-9);
        self::assertEqualsWithDelta([175.0, -20.0], $matrix->apply(0, 0), 1e-9);
    }

    #[Test]
    public function theDrawingAndTheLinkMoveButNothingElseDoes(): void
    {
        $body = '<div><a href="https://example.com/">x</a></div><p>after</p>';
        $plain = self::render(self::BOX, $body);
        $moved = self::render(self::BOX.'div { transform: translate(20px, 40px) }', $body);

        self::assertSame([], $moved->warnings());
        $streams = self::streams($moved);
        // 20px right and 40px down, in points.
        self::assertStringContainsString("q\n1 0 0 1 15 -30 cm\n", $streams);
        self::assertSame(self::rect($plain->bytes())[0] + 15.0, self::rect($moved->bytes())[0]);
        self::assertEqualsWithDelta(self::rect($plain->bytes())[1] - 30.0, self::rect($moved->bytes())[1], 0.01);
    }

    #[Test]
    public function aRotatedLinkCoversItsNewPlace(): void
    {
        $css = 'p { width: 100px; margin: 0; line-height: 20px } a { font-size: 10px } div { width: 100px; height: 100px; transform: rotate(90deg) }';
        [$x1, $y1, $x2, $y2] = self::rect(self::render($css, '<div><p><a href="https://example.com/">link</a></p></div>')->bytes());

        self::assertGreaterThan($x2 - $x1, $y2 - $y1);
    }

    #[Test]
    public function flattenedBoxesAreNotShownAndRunawaysWarn(): void
    {
        $flat = self::render(self::BOX.'div { transform: scale(0) }', '<div>x</div>');
        self::assertSame([], $flat->warnings());
        self::assertStringNotContainsString('1 0 0 rg', self::streams($flat));

        foreach (['matrix(1e11, 0, 0, 1e11, 0, 0)', 'scale(1e7) scale(1e7)', 'translate(1e11px)'] as $transform) {
            $result = self::render(self::BOX."div { transform: $transform }");
            self::assertStringContainsString('too far', implode(' ', $result->warnings()), $transform);
        }
    }

    #[Test]
    public function nestingIsLimited(): void
    {
        $result = self::render('div { transform: rotate(1deg) }', str_repeat('<div>', 80).'x'.str_repeat('</div>', 80));

        self::assertSame(20, preg_match_all('/ cm\n/', self::streams($result)));
        self::assertStringContainsString('maxTransformDepth', implode(' ', $result->warnings()));
    }

    #[Test]
    public function wrongAndThreeDimensionalValuesWarn(): void
    {
        foreach (['rotate(10px)', 'translate(1, 2)', 'scale()', 'translate3d(1px,1px,1px)', 'foo(1)', 'rotate(1deg,2deg)'] as $value) {
            self::assertNotSame([], self::render(self::BOX."div { transform: $value }")->warnings(), $value);
        }
    }

    /** @return array{float, float, float, float} of the only link */
    private static function rect(string $pdf): array
    {
        self::assertSame(1, preg_match_all('/\/Rect \[([-\d.]+) ([-\d.]+) ([-\d.]+) ([-\d.]+)\]/', $pdf, $m));

        return [(float) $m[1][0], (float) $m[2][0], (float) $m[3][0], (float) $m[4][0]];
    }
}

<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Css;

use Papyrus\Css\Cascade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(Cascade::class)]
final class CascadePerformanceTest extends CascadeTestCase
{
    #[Test]
    public function twentyThousandElementsAndTwoHundredRules(): void
    {
        $body = '';
        for ($i = 0; $i < 5000; $i++) {
            $body .= '<div class="c'.($i % 100).'"><p class="d'.($i % 50).'">a <span>b</span> <em>c</em></p></div>';
        }
        $css = '';
        for ($i = 0; $i < 100; $i++) {
            $css .= ".c$i { margin-left: {$i}px } .c$i p { color: rgb($i, 0, 0); padding: 1px 2px }";
        }

        $start = hrtime(true);
        $this->load($body, $css);
        $styles = [];
        foreach ($this->document->querySelectorAll('*') as $element) {
            self::assertInstanceOf(\Dom\Element::class, $element);
            $parent = $element->parentElement;
            $styles[spl_object_id($element)] = [$element, $this->cascade->style($element, $parent === null ? null : $styles[spl_object_id($parent)][1])];
        }
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertGreaterThanOrEqual(20_000, count($styles));
        // The target is 3 s; the margin allows for slow or instrumented CI machines.
        self::assertLessThan(10.0, $seconds);
    }
}

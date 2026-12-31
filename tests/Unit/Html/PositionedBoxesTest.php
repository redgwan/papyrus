<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Html;

use Papyrus\Layout\BoxKind;
use Papyrus\Style\Length;
use PHPUnit\Framework\Attributes\Test;

/** The boxes and styles of position, z-index and inline-block. */
final class PositionedBoxesTest extends HtmlTestCase
{
    #[Test]
    public function a_positioned_box_leaves_a_holder_where_it_stood(): void
    {
        $body = $this->body('<p>a <span style="position:absolute">b</span> c</p>');

        self::assertSame("block[block['a ' positioned[block['b']] ' c']]", self::tree($body));
    }

    #[Test]
    public function an_inline_block_stands_in_its_line_and_a_relative_box_stays_what_it_was(): void
    {
        $body = $this->body('<p><span style="display:inline-block">a</span><span style="position:relative">b</span></p>');

        self::assertSame("block[block[atomic[block['a']] inline['b']]]", self::tree($body));
        self::assertTrue($body->children[0]->notes->positions ?? false);
    }

    #[Test]
    public function offsets_and_z_index_stand_in_the_placement(): void
    {
        $body = $this->body('<div style="position:relative;inset:1px 2px 3px auto;z-index:-4">a</div>');
        $placement = $body->children[0]->style->placement;

        self::assertSame(['relative', -4], [$placement?->position, $placement?->zIndex]);
        self::assertEquals([new Length(1), new Length(2), new Length(3), null], $placement?->offsets);
    }

    #[Test]
    public function the_root_keeps_nothing_positioned_for_a_document_without_it(): void
    {
        $root = $this->build('<p style="float:left">a</p>');

        self::assertFalse($root->notes->positions ?? false);
        self::assertSame(BoxKind::Block, $root->kind);
    }
}

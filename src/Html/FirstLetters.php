<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Papyrus\Budget;
use Papyrus\Css\Cascade;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Layout\Box;
use Papyrus\Layout\BoxKind;
use Papyrus\Layout\BoxNotes;
use Papyrus\Limits;
use Papyrus\Style\Color;
use Papyrus\Style\ComputedStyle;
use Papyrus\Style\Length;
use Papyrus\Style\Placement;
use Papyrus\Style\Side;
use Papyrus\Text\Bidi\Unicode;
use Papyrus\Text\FirstLetter;
use Papyrus\Text\GlyphRun;

/**
 * Gives ::first-letter its boxes, once the text of the tree is whole: an inline box around the letter,
 * or a float. Blocks are handed over inner ones first, so the nearest one with a rule wins.
 */
final class FirstLetters
{
    private const string SPACES = " \t\r\n\f";

    /** Boxes looked at in one document, for each element it may have */
    private const int WORK = 20;

    /** @var list<array{Box, Box, ?string}> The text boxes met: parent, text and link around it */
    private array $slots = [];

    private string $text = '';

    /** The letter is complete, and the text that follows it is looked for */
    private bool $isAfterLetter = false;

    /** @var array{int, int, bool}|null */
    private ?array $found = null;

    /** @var \SplObjectStorage<Box, null> Boxes that are part of a first letter already */
    private \SplObjectStorage $taken;

    /** @var \SplObjectStorage<Box, null> Text boxes whose text is not known yet */
    private \SplObjectStorage $unknown;

    private int $work = 0;

    /** @var \WeakMap<ComputedStyle, ComputedStyle> */
    private \WeakMap $holders;

    /**
     * @param  \Closure(ComputedStyle, array<string, mixed>): ComputedStyle  $restyle
     */
    public function __construct(
        private readonly Cascade $cascade,
        private readonly Warnings $warnings,
        private readonly Limits $limits,
        private readonly \Closure $restyle,
        private readonly ?InitialLetter $initials = null,
    ) {
        $this->taken = new \SplObjectStorage();
        $this->unknown = new \SplObjectStorage();
        $this->holders = new \WeakMap();
    }

    /** A box whose text is filled in later: a first letter cannot be looked for in it. */
    public function unknown(Box $text): void
    {
        $this->unknown->offsetSet($text);
    }

    /** @return bool Whether it made a float */
    public function apply(Box $block, Element $element): bool
    {
        Budget::check();
        $this->slots = [];
        $this->text = '';
        $this->found = null;
        $this->isAfterLetter = false;
        $this->walk($block, null);
        $found = $this->found;
        $slots = $this->slots;
        $this->slots = [];
        if ($found === null || $found[1] < 0) {
            return false;
        }
        [$start, $end, $open] = $found;

        // The parts of the letter: slot, and the bytes of its text that belong to it.
        $parts = [];
        $rest = null;
        $at = 0;
        foreach ($slots as $slot) {
            $text = $slot[1]->text;
            $length = strlen($text);
            $from = max(0, $start - $at);
            $to = min($length, $end - $at);
            if ($to > $from) {
                $parts[] = [$slot, $from, $to];
            }
            if ($rest === null && $end - $at < $length && strspn($text, self::SPACES, max(0, $end - $at)) < $length - max(0, $end - $at)) {
                $rest = $slot[1];
            }
            $at += $length;
        }
        $styles = [];
        foreach ($parts as [$slot]) {
            $style = $this->cascade->firstLetter($element, $slot[1]->style);
            if ($style === null) {
                return false;
            }
            $styles[] = $style;
        }
        if ($parts === []) {
            return false;
        }

        $letter = substr($this->text, $start, $end - $start);
        $following = substr($this->text, $end, 64);
        $raise = 0.0;
        $strut = [0.0, 0.0];
        $initial = $styles[0]->placement?->initialLetter;
        if ($initial !== null && $this->initials !== null) {
            $text = $parts[0][0][1]->style;
            // A joined letter is wider than the letter alone: it is measured as it is drawn.
            $joiner = $rest !== null && self::joins($letter, $following) ? GlyphRun::JOINER : '';
            [$fontSize, $lineHeight, $margins, $raise] = $this->initials->measure(
                $block->style, $text, $styles[0], self::transform($letter, $styles[0]->textTransform).$joiner, $following, $initial,
            );
            // It stands at the start side of its paragraph, whatever "float" says.
            $side = $block->style->direction === 'rtl' ? Side::Right : Side::Left;
            $first = $styles[0];
            foreach ($styles as $i => $style) {
                $sized = ['fontSize' => $fontSize, 'lineHeight' => $lineHeight];
                $styles[$i] = ($this->restyle)($style, $style === $first
                    ? $sized + $margins + ['display' => 'block', 'placement' => Placement::of(null, $side, $style->placement?->clear, false)]
                    : $sized);
            }
            $strut = $raise > 0 ? $this->initials->strut($block->style, $text, $raise) : $strut;
        }
        $isFloat = $this->build($parts, $styles, $rest, $letter, $following);
        if ($raise > 0) {
            $this->raise($parts[0][0], $strut);
        }

        return $isFloat;
    }

    /**
     * Goes through the first formatted line in the order of the document.
     *
     * @return bool false when nothing further on can belong to the first letter
     */
    private function walk(Box $parent, ?string $link): bool
    {
        foreach ($parent->children as $child) {
            if (++$this->work > self::WORK * $this->limits->maxElements) {
                $this->warnings->add('Left out ::first-letter in places: it was looked for too often (Limits::$maxElements)');
                $this->found = null;

                return false;
            }
            if ($this->taken->offsetExists($child)) {
                return false;
            }
            Budget::check();
            switch ($child->kind) {
                case BoxKind::Float:
                    break;
                case BoxKind::Text:
                    if ($this->unknown->offsetExists($child)) {
                        return false;
                    }
                    $preserved = in_array($child->style->whiteSpace, ['pre', 'pre-wrap', 'pre-line'], true);
                    $spaces = $child->style->whiteSpace === 'pre-line' ? " \t\r\f" : " \t\r\n\f";
                    if ($this->text === '' && ! in_array($child->style->whiteSpace, ['pre', 'pre-wrap'], true)
                        && strspn($child->text, $spaces) === strlen($child->text)) {
                        break;
                    }
                    $this->slots[] = [$parent, $child, $link];
                    $this->text .= mb_strcut($child->text, 0, 2 * FirstLetter::WINDOW, 'UTF-8');
                    if ($this->isAfterLetter) {
                        if (strspn($child->text, self::SPACES) < strlen($child->text)) {
                            return false;
                        }
                        break;
                    }
                    $this->found = FirstLetter::find($this->text, $preserved, $child->style->language);
                    if ($this->found === null || strlen($this->text) > FirstLetter::WINDOW
                        || strlen($child->text) > 2 * FirstLetter::WINDOW) {
                        return false;
                    }
                    if (! $this->found[2]) {
                        // The word may go on in another element, after the space that ends this one.
                        $end = $this->found[1];
                        if (strspn($this->text, self::SPACES, $end) < strlen($this->text) - $end) {
                            return false;
                        }
                        $this->isAfterLetter = true;
                    }
                    break;
                case BoxKind::Inline:
                    if ($child->style->display !== 'inline' || ! $this->walk($child, $child->link ?? $link)) {
                        return false;
                    }
                    break;
                case BoxKind::Block:
                    // A table has no first line of its own, and a block after text is another line.
                    if ($this->text !== '' || $child->style->display === 'table' || $child->style->display === 'inline-block'
                        || ! $this->walk($child, $child->link ?? $link) || $this->text !== '') {
                        return false;
                    }
                    break;
                default:
                    // A picture or a line break comes before any letter.
                    return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{array{Box, Box, ?string}, int, int}>  $parts
     * @param  list<ComputedStyle>  $styles
     * @param  string  $letter  The whole first letter
     * @param  string  $following  The first bytes that follow it
     */
    private function build(array $parts, array $styles, ?Box $rest, string $letter, string $following): bool
    {
        $style = $styles[0];
        $isFloat = $style->placement?->float !== null;
        $last = count($parts) - 1;
        $letters = [];
        foreach ($parts as $i => [[, $box], $from, $to]) {
            $text = new Box(BoxKind::Text, $isFloat && $styles[$i] === $style ? $style : $styles[$i]);
            $text->text = substr($box->text, $from, $to - $from);
            $letters[] = $text;
        }

        // Cursive letters keep the form they have in the word, and so does the rest of it.
        if ($rest !== null && self::joins($letter, $following)) {
            $notes = $letters[$last]->notes = new BoxNotes;
            $notes->joinsAfter = true;
            $rest->notes ??= new BoxNotes;
            $rest->notes->joinsBefore = true;
        }
        // A float, or a letter much larger than its word, is read apart from it by readers that go by
        // places: then it is read with the text it began, so that the word stays whole.
        $isApart = $rest !== null && ($isFloat || abs($style->fontSize - $rest->style->fontSize) > 0.5);
        if ($isApart
            && $style->visible && $style->color->alpha > 0 && $style->fontSize > 0
            && $rest->style->visible && $rest->style->color->alpha > 0 && $rest->style->fontSize > 0) {
            foreach ($letters as $text) {
                $notes = $text->notes ??= new BoxNotes;
                $notes->isUnread = true;
            }
            $notes = $rest->notes ??= new BoxNotes;
            $notes->readBefore = self::transform($letter, $style->textTransform)
                .(strspn($following, self::SPACES) > 0 ? ' ' : '');
        }

        $boxes = [];
        foreach ($letters as $i => $text) {
            $boxes[] = $isFloat ? $text : $this->inline($styles[$i], $text, $i === 0, $i === $last);
        }
        if ($isFloat) {
            $block = new Box(BoxKind::Block, $style);
            $block->link = $parts[0][0][2];
            foreach ($boxes as $i => $text) {
                $block->children[] = $styles[$i] === $style ? $text : $this->inline($styles[$i], $text, false, false);
            }
            $notes = $block->notes = new BoxNotes;
            $notes->isDropCap = true;
            $float = new Box(BoxKind::Float, $this->holders[$parts[0][0][1]->style] ??= $this->holder($parts[0][0][1]->style));
            $float->children = [$block];
            $this->taken->offsetSet($float);
            $boxes = [$float];
        }

        foreach (array_reverse($parts, true) as $i => [[$parent, $box], $from, $to]) {
            $new = [];
            if ($from > 0) {
                $new[] = self::cut($box, 0, $from);
            }
            if (! $isFloat) {
                $new[] = $boxes[$i];
                $this->taken->offsetSet($boxes[$i]);
            } elseif ($i === 0) {
                $new[] = $boxes[0];
            }
            $index = array_search($box, $parent->children, true);
            if ($to < strlen($box->text)) {
                $box->text = substr($box->text, $to);
                $new[] = $box;
            }
            array_splice($parent->children, (int) $index, 1, $new);
        }

        return $isFloat;
    }

    /**
     * Puts an empty inline box beside a raised letter, which makes the first line as much higher
     * as the letter stands above it.
     *
     * @param  array{Box, Box, ?string}  $slot  Where the letter began
     * @param  array{float, float}  $strut  Line height and shift
     */
    private function raise(array $slot, array $strut): void
    {
        [$parent, $text] = $slot;
        foreach ($parent->children as $i => $child) {
            if ($child->kind !== BoxKind::Float || ! ($child->children[0]->notes->isDropCap ?? false)) {
                continue;
            }
            $strut = new Box(BoxKind::Inline, ($this->restyle)($this->holder($text->style), [
                'lineHeight' => $strut[0], 'baselineShift' => $strut[1], 'verticalAlign' => 'baseline', 'textDecoration' => [],
                'backgroundColor' => new Color(0, 0, 0, 0), 'backgroundImage' => [null], 'boxShadow' => [],
                'borderTopWidth' => 0.0, 'borderBottomWidth' => 0.0,
                'paddingTop' => new Length(0), 'paddingBottom' => new Length(0),
            ]));
            array_splice($parent->children, $i + 1, 0, [$strut]);

            return;
        }
    }

    private static function cut(Box $box, int $from, int $length): Box
    {
        $cut = new Box(BoxKind::Text, $box->style);
        $cut->text = substr($box->text, $from, $length);

        return $cut;
    }

    /** An inline box around a part; only the first and last part keep the sides at their ends. */
    private function inline(ComputedStyle $style, Box $text, bool $first, bool $last): Box
    {
        $cut = [];
        [$start, $end] = $style->direction === 'rtl' ? ['Right', 'Left'] : ['Left', 'Right'];
        if (! $first) {
            $cut += ["margin$start" => new Length(0), "padding$start" => new Length(0), "border{$start}Width" => 0.0];
        }
        if (! $last) {
            $cut += ["margin$end" => new Length(0), "padding$end" => new Length(0), "border{$end}Width" => 0.0];
        }
        $box = new Box(BoxKind::Inline, $cut === [] && $style->display === 'inline' ? $style : ($this->restyle)($style, $cut + ['display' => 'inline', 'placement' => null]));
        $box->children = [$text];

        return $box;
    }

    /** The style of what stands for the float in the text. */
    private function holder(ComputedStyle $parent): ComputedStyle
    {
        $zero = new Length(0);

        return ($this->restyle)($parent, [
            'display' => 'inline', 'marginLeft' => $zero, 'marginRight' => $zero, 'paddingLeft' => $zero,
            'paddingRight' => $zero, 'borderLeftWidth' => 0.0, 'borderRightWidth' => 0.0, 'placement' => null,
        ]);
    }

    /** Whether the letter is joined to what follows it in the same word. */
    private static function joins(string $letter, string $rest): bool
    {
        $type = static function (array $characters): string {
            foreach ($characters as $character) {
                $type = Unicode::joiningType((int) mb_ord($character, 'UTF-8'));
                // Marks do not come between two letters.
                if ($type !== 'T') {
                    return $type;
                }
            }

            return 'U';
        };

        return in_array($type(array_reverse(mb_str_split($letter, 1, 'UTF-8'))), ['D', 'L', 'C'], true)
            && in_array($type(mb_str_split(mb_strcut($rest, 0, 64, 'UTF-8'), 1, 'UTF-8')), ['D', 'R', 'C'], true);
    }

    private static function transform(string $text, string $transform): string
    {
        return match ($transform) {
            'uppercase', 'capitalize' => mb_strtoupper($text, 'UTF-8'),
            'lowercase' => mb_strtolower($text, 'UTF-8'),
            default => $text,
        };
    }
}

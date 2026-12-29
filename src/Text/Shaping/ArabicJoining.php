<?php

declare(strict_types=1);

namespace Papyrus\Text\Shaping;

use Papyrus\Text\Bidi\Unicode;

/**
 * Chooses the joining form of each Arabic letter, so that the font's features for it apply.
 * Follows the state machine of HarfBuzz's hb-ot-shaper-arabic, without its Syriac states.
 *
 * @internal
 */
final class ArabicJoining
{
    private const COLUMNS = ['U' => 0, 'L' => 1, 'R' => 2, 'D' => 3, 'C' => 3];

    /** For each state and joining type: the new form of the letter before, the form of this one, the next state */
    private const STATES = [
        // The letter before does not join what follows.
        [['', '', 0], ['', 'isol', 2], ['', 'isol', 1], ['', 'isol', 2]],
        [['', '', 0], ['', 'isol', 2], ['', 'isol', 1], ['', 'isol', 2]],
        // It does, and stands alone so far.
        [['', '', 0], ['', 'isol', 2], ['init', 'fina', 1], ['init', 'fina', 3]],
        // It does, and joins the one before it.
        [['', '', 0], ['', 'isol', 2], ['medi', 'fina', 1], ['medi', 'fina', 3]],
    ];

    /** @param array<string, int> $masks Mask bit of each form's feature that the font has */
    public static function apply(Buffer $buffer, array $masks): void
    {
        /** @var array<int, string> $forms */
        $forms = [];
        $state = 0;
        $previous = -1;
        foreach ($buffer->glyphs as $i => $glyph) {
            $type = Unicode::joiningType($glyph->character);
            // Marks and other transparent characters do not come between two letters.
            if ($type === 'T') {
                continue;
            }
            [$before, $form, $state] = self::STATES[$state][self::COLUMNS[$type] ?? 0];
            if ($before !== '' && $previous >= 0) {
                $forms[$previous] = $before;
            }
            $forms[$i] = $form;
            $previous = $i;
        }
        foreach ($forms as $i => $form) {
            $buffer->glyphs[$i]->mask |= $masks[$form] ?? 0;
        }
    }
}

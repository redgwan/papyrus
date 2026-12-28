<?php

declare(strict_types=1);

namespace Papyrus\Text;

/** Where a line may wrap. A practical subset of UAX #14; white-space modes are up to the caller. */
final class LineBreakOpportunities
{
    public const string MARK = "\x01";

    private const string CJK = '\p{Han}\p{Hiragana}\p{Katakana}\x{3000}-\x{303F}\x{30FC}\x{FF00}-\x{FF60}\x{FFFC}';

    /** Characters that may not end a line */
    private const string OPENING = '\(\[{“‘「『（【〔《〈［｛';

    /** Characters that may not start a line */
    private const string CLOSING = '\)\]},.:;!?%”’、。，．：；！？」』）】〕》〉］｝・ー々ゝゞヽヾぁぃぅぇぉっゃゅょゎァィゥェォッャュョヮ…‥';

    /**
     * Returns the text with MARK inserted wherever a line may break.
     * The text must be valid UTF-8 without the MARK byte.
     */
    public static function mark(string $text): string
    {
        $glue = '\x20\n\x{00A0}\x{2060}';
        $pattern = '/(?<=\x20)(?![\x20\n])'
            .'|(?<=\x{200B})(?![\x20\n\x{200B}])'
            .'|(?<=[^\x20\n\x{00AD}]\x{00AD})(?![\x20\n])'
            .'|\p{L}\p{M}*[\-\x{2010}\x{2013}\x{2014}]+\K(?=\p{L})'
            .'|(?<!['.$glue.self::OPENING.'])(?<=[\s\S])(?:(?<=['.self::CJK.'])|(?=['.self::CJK.']))'
            .'(?=[\s\S])(?!['.$glue.'\x{200B}\x{00AD}\p{M}'.self::CLOSING.'])/u';

        return preg_replace($pattern, self::MARK, $text) ?? $text;
    }
}

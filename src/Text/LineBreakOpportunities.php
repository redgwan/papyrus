<?php

declare(strict_types=1);

namespace Papyrus\Text;

/** Where a line may wrap. A practical subset of UAX #14; white-space modes are up to the caller. */
final class LineBreakOpportunities
{
    public const string MARK = "\x01";

    /**
     * The sc: properties leave out Script_Extensions, which newer Unicode versions give to marks such as
     * U+00B7 and U+0323. The CJK punctuation and symbols shared between scripts are listed instead.
     */
    private const string CJK = '\p{sc:Han}\p{sc:Hiragana}\p{sc:Katakana}\x{2FF0}-\x{303F}\x{3099}-\x{309C}\x{30A0}'
        .'\x{30FB}\x{30FC}\x{3190}-\x{319F}\x{31C0}-\x{31E5}\x{31EF}\x{3220}-\x{3247}\x{3280}-\x{32B0}\x{32C0}-\x{32CB}'
        .'\x{32FF}\x{3358}-\x{3370}\x{337B}-\x{337F}\x{33E0}-\x{33FE}\x{FE45}\x{FE46}\x{FF00}-\x{FF65}\x{FF70}\x{FF9E}'
        .'\x{FF9F}\x{FFFC}\x{1D360}-\x{1D371}\x{1F250}\x{1F251}';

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

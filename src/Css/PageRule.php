<?php

declare(strict_types=1);

namespace Papyrus\Css;

final readonly class PageRule
{
    /** The pseudo-classes; :nth() comes with a and b of "an+b" */
    private const string PSEUDO = '/^(?:left|right|first|blank|nth\((-?\d+)n([+-]\d+)\))$/D';

    /** Larger numbers match no other page */
    private const int MAX_NTH = 1_000_000;

    /**
     * @param  string  $pseudo  Pseudo-classes without the first colon, such as '', 'first' or 'blank:left'
     * @param  list<Declaration>  $declarations
     * @param  array<string, list<Declaration>>  $marginBoxes
     * @param  string  $name  Of the pages, empty for all
     */
    public function __construct(public string $pseudo, public array $declarations, public array $marginBoxes, public string $name = '')
    {
    }

    /**
     * Reads one page selector.
     *
     * @param  list<Token>  $tokens
     * @return array{string, string}|null name and pseudo-classes; null when it is not one
     */
    public static function selector(array $tokens): ?array
    {
        $name = '';
        if (($tokens[0] ?? null)?->type === 'ident') {
            $name = $tokens[0]->value;
            array_shift($tokens);
        }
        $text = '';
        foreach ($tokens as $token) {
            $text .= $token->type === 'ws' ? ' ' : strtolower($token->raw);
        }
        if ($text === '') {
            return [$name, ''];
        }
        if ($text[0] !== ':' || strlen($text) > 200) {
            return null;
        }
        $pseudos = [];
        foreach (explode(':', substr($text, 1)) as $pseudo) {
            if (preg_match('/^nth\( ?(odd|even|([+-]?\d*)n(?: ?([+-]) ?(\d+))?|([+-]?\d+)) ?\)$/D', $pseudo, $match, PREG_UNMATCHED_AS_NULL) === 1) {
                [$a, $b] = match (true) {
                    $match[1] === 'odd' => [2, 1],
                    $match[1] === 'even' => [2, 0],
                    $match[5] !== null => [0, (int) $match[5]],
                    default => [(int) (in_array($match[2], ['', '+', '-'], true) ? $match[2].'1' : $match[2]), (int) ($match[3].($match[4] ?? '0'))],
                };
                $within = static fn (int $number): int => max(-self::MAX_NTH, min(self::MAX_NTH, $number));
                $pseudo = sprintf('nth(%dn%+d)', $within($a), $within($b));
            }
            if (preg_match(self::PSEUDO, $pseudo) !== 1) {
                return null;
            }
            $pseudos[] = $pseudo;
        }

        return [$name, implode(':', $pseudos)];
    }

    /** Whether it is about a kind of page that only few documents have. */
    public function isSpecial(): bool
    {
        return $this->name !== '' || ! in_array($this->pseudo, ['', 'first', 'left', 'right'], true);
    }

    /** Whether the place of a page in the document matters, beyond its side and being the first. */
    public function counts(): bool
    {
        return str_contains($this->pseudo, 'nth(');
    }

    public function matches(string $name, int $number, bool $isLeft, bool $isBlank): bool
    {
        if ($this->name !== '' && $this->name !== $name) {
            return false;
        }
        foreach ($this->pseudo === '' ? [] : explode(':', $this->pseudo) as $pseudo) {
            $matches = match ($pseudo) {
                'first' => $number === 1,
                'left' => $isLeft,
                'right' => ! $isLeft,
                'blank' => $isBlank,
                default => self::isNth($pseudo, $number),
            };
            if (! $matches) {
                return false;
            }
        }

        return true;
    }

    private static function isNth(string $pseudo, int $number): bool
    {
        preg_match(self::PSEUDO, $pseudo, $match);
        $a = (int) ($match[1] ?? 0);
        $rest = $number - (int) ($match[2] ?? 0);

        return $a === 0 ? $rest === 0 : $rest % $a === 0 && intdiv($rest, $a) >= 0;
    }

    /**
     * The three numbers of CSS Paged Media 3, "Cascading in the page context".
     *
     * @return array{int, int, int}
     */
    public function specificity(): array
    {
        $sides = $others = 0;
        foreach ($this->pseudo === '' ? [] : explode(':', $this->pseudo) as $pseudo) {
            if ($pseudo === 'left' || $pseudo === 'right') {
                $sides++;
            } else {
                $others++;
            }
        }

        return [$this->name === '' ? 0 : 1, $others, $sides];
    }
}

<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Limits;
use Papyrus\PapyrusException;

/**
 * Looks over the markup before the HTML parser does. The parser has no limits of its own: it takes
 * quadratic time on deep nesting or huge tags, reopening unclosed formatting tags lets a few
 * kilobytes grow into millions of elements, and each error or comment costs memory. Nesting is
 * only estimated here; HtmlLoader checks the real depth of the parsed document.
 */
final class MarkupGuard
{
    private const int MIN_DEPTH = 1000;

    private const int MAX_REOPENED = 100;

    private const int MAX_ATTRIBUTES = 1000;

    /** Comments, doctypes, processing instructions and tags with a bad name */
    private const int MAX_ODDITIES = 100_000;

    private const int MAX_REFERENCES = 500_000;

    /** Groups: comment, CDATA, other bogus comment, slash, tag name, attributes */
    private const string TOKEN = '~<(?:(!--)|(!\[CDATA\[)|([!?]|/(?![a-zA-Z]))|(/?+)([a-zA-Z][^\t\n\f\r />]*+)'
        .'((?:[\t\n\f\r /]++|[^\t\n\f\r />][^\t\n\f\r />=]*+'
        .'(?:[\t\n\f\r ]*+=[\t\n\f\r ]*+(?:"[^"]*+"?+|\'[^\']*+\'?+|[^\t\n\f\r >]++)?+)?+)*+)>?+)~';

    /** Start tags that end SVG and MathML content */
    private const array BREAKOUT = [
        'b', 'big', 'blockquote', 'body', 'br', 'center', 'code', 'dd', 'div', 'dl', 'dt', 'em', 'embed', 'h1', 'h2',
        'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'i', 'img', 'li', 'listing', 'menu', 'meta', 'nobr', 'ol', 'p', 'pre',
        'ruby', 's', 'small', 'span', 'strong', 'strike', 'sub', 'sup', 'table', 'tt', 'u', 'ul', 'var',
    ];

    /** Elements of SVG and MathML whose content is HTML again */
    private const array HTML_POINTS = ['foreignobject', 'desc', 'title', 'mi', 'mo', 'mn', 'ms', 'mtext'];

    private const array VOID = [
        'area', 'base', 'basefont', 'bgsound', 'br', 'col', 'embed', 'frame', 'hr', 'image', 'img', 'input',
        'keygen', 'link', 'meta', 'param', 'source', 'track', 'wbr', 'html', 'head', 'body',
    ];

    private const array RAW = ['script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes'];

    private const array FORMATTING = ['a', 'b', 'big', 'code', 'em', 'font', 'i', 'nobr', 's', 'small', 'strike', 'strong', 'tt', 'u'];

    private const array BLOCKS = [
        'address', 'article', 'aside', 'blockquote', 'center', 'details', 'dialog', 'dir', 'div', 'dl', 'fieldset',
        'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hgroup', 'main',
        'menu', 'nav', 'ol', 'p', 'pre', 'search', 'section', 'summary', 'ul', 'li', 'dd', 'dt', 'hr', 'table',
    ];

    /** Elements that an end tag cannot close through */
    private const array SCOPES = ['table', 'td', 'th', 'caption', 'template', 'object', 'marquee', 'applet'];

    /** @var list<string> Open elements, outermost first, as "name\0attributes" */
    private array $stack = [];

    /** @var array<string, int> */
    private array $open = [];

    /** @var array<string, array<string, int>> Formatting tags the parser will reopen: name => attributes => count */
    private array $reopened = [];

    private int $reopenedTotal = 0;

    private int $oddities = 0;

    private function __construct()
    {
    }

    public static function check(string $html, Limits $limits): void
    {
        (new self())->scan($html, $limits);
    }

    private function scan(string $html, Limits $limits): void
    {
        // A "<" that starts nothing and a NUL are parser errors too.
        $this->odd((int) preg_match_all('~<(?![a-zA-Z!?/])~', $html) + substr_count($html, "\0"));
        if (preg_match_all('~&(?:#[a-zA-Z0-9]*+|[a-zA-Z0-9]++;)~', $html) > self::MAX_REFERENCES) {
            throw new PapyrusException('The document has too many character references.');
        }
        $maxDepth = max(self::MIN_DEPTH, $limits->maxDepth * 5);
        $elements = 0;
        $offset = 0;
        while (preg_match(self::TOKEN, $html, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $offset = $match[0][1] + strlen($match[0][0]);
            if (! isset($match[5])) {
                $this->odd(1);
                $end = match (true) {
                    $match[1][0] !== '' => $this->commentEnd($html, $offset),
                    $match[2][0] !== '' && $this->foreign() => $this->after($html, ']]>', $offset),
                    default => $this->after($html, '>', $offset),
                };
                if ($end === null) {
                    return;
                }
                $offset = $end;

                continue;
            }
            $name = str_replace("\0", "\u{FFFD}", strtolower($match[5][0]));
            $attributes = $match[6][0];
            if ($match[4][0] === '/') {
                if (trim($attributes) !== '') {
                    $this->odd(1);
                }
                if ($name === 'p' || $name === 'br') {
                    $this->breakOut();
                }
                $this->close($name);

                continue;
            }
            if (++$elements > $limits->maxElements) {
                throw new PapyrusException("The document has more than {$limits->maxElements} elements.");
            }
            if (strlen($attributes) > self::MAX_ATTRIBUTES * 2
                && preg_match_all('~[^\s/=]++(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s"\']++))?+~', $attributes) > self::MAX_ATTRIBUTES) {
                throw new PapyrusException('An element has too many attributes.');
            }
            if (in_array($name, self::BREAKOUT, true) || ($name === 'font' && preg_match('~\b(?:color|face|size)\b~i', $attributes) === 1)) {
                $this->breakOut();
            }
            $foreign = $name === 'svg' || $name === 'math' || $this->foreign();
            if (! $foreign) {
                if ($name === 'plaintext') {
                    return;
                }
                if (in_array($name, self::RAW, true)) {
                    $end = $this->rawEnd($html, $name, $offset);
                    if ($end === null) {
                        return;
                    }
                    $offset = $end;

                    continue;
                }
                if (in_array($name, self::VOID, true)) {
                    continue;
                }
                $this->implied($name);
            } elseif (str_ends_with($attributes, '/') && preg_match('~=[\t\n\f\r ]*+[^\t\n\f\r "\'>]*+/$~', $attributes) !== 1) {
                continue;
            }
            $this->stack[] = $name."\0".(in_array($name, self::FORMATTING, true) ? $attributes : '');
            $this->open[$name] = ($this->open[$name] ?? 0) + 1;
            if (count($this->stack) > $maxDepth) {
                throw new PapyrusException("The document is nested more than {$limits->maxDepth} elements deep.");
            }
        }
        if (preg_last_error() !== PREG_NO_ERROR) {
            throw new PapyrusException('The document markup is too malformed to read.');
        }
    }

    private function odd(int $count): void
    {
        $this->oddities += $count;
        if ($this->oddities > self::MAX_ODDITIES) {
            throw new PapyrusException('The document markup is too malformed to read.');
        }
    }

    /** Where the text goes on after the next $closer, or null if there is none. */
    private function after(string $html, string $closer, int $offset): ?int
    {
        $end = strpos($html, $closer, $offset);

        return $end === false ? null : $end + strlen($closer);
    }

    private function commentEnd(string $html, int $offset): ?int
    {
        // "<!-->" and "<!--->" are whole comments.
        foreach (['>', '->'] as $short) {
            if (substr_compare($html, $short, $offset, strlen($short)) === 0) {
                return $offset + strlen($short);
            }
        }
        if (preg_match('/--!?>/', $html, $match, PREG_OFFSET_CAPTURE, $offset) !== 1) {
            return null;
        }

        return $match[0][1] + strlen($match[0][0]);
    }

    /** Where the end tag of a raw text element starts. */
    private function rawEnd(string $html, string $name, int $offset): ?int
    {
        // In a script, "<!--" followed by "<script" hides the next "</script".
        $pattern = $name === 'script' ? '~<!--|-->|</?script(?=[\t\n\f\r />])~i' : "~</$name(?=[\\t\\n\\f\\r />])~i";
        $state = 0;
        while (preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$token, $at] = $match[0];
            if (str_starts_with($token, '</')) {
                if ($state < 2) {
                    return $at;
                }
                $state = 1;
            } elseif ($token === '<!--') {
                $state = max($state, 1);
            } elseif ($token === '-->') {
                $state = 0;
            } elseif ($state === 1) {
                $state = 2;
            }
            // The dashes of "<!--" may also end the comment.
            $offset = $at + ($token === '<!--' ? 2 : strlen($token));
        }

        return null;
    }

    /** Whether the innermost open element is SVG or MathML content. */
    private function foreign(): bool
    {
        if (($this->open['svg'] ?? 0) + ($this->open['math'] ?? 0) === 0) {
            return false;
        }
        for ($i = count($this->stack) - 1; $i >= 0; $i--) {
            $name = strstr($this->stack[$i], "\0", true);
            if ($name === 'svg' || $name === 'math') {
                return true;
            }
            if (in_array($name, self::HTML_POINTS, true)) {
                return false;
            }
        }

        return false;
    }

    private function breakOut(): void
    {
        while ($this->foreign()) {
            $this->open[(string) strstr((string) array_pop($this->stack), "\0", true)]--;
        }
    }

    /** The end tags that a start tag implies. */
    private function implied(string $name): void
    {
        if (in_array($name, self::BLOCKS, true)) {
            $this->popUntil(['p'], [...self::SCOPES, 'button']);
        }
        match ($name) {
            'li' => $this->popUntil(['li'], [...self::SCOPES, 'ul', 'ol', 'menu']),
            'dd', 'dt' => $this->popUntil(['dd', 'dt'], [...self::SCOPES, 'dl']),
            'tr' => $this->popUntil(['tr'], ['table', 'template']),
            'td', 'th' => $this->popUntil(['td', 'th'], ['tr', 'table', 'template']),
            'tbody', 'thead', 'tfoot' => $this->popUntil(['tbody', 'thead', 'tfoot'], ['table', 'template']),
            'option' => $this->popUntil(['option'], ['select', 'optgroup', 'datalist']),
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => $this->popUntil(['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], [...self::BLOCKS, ...self::SCOPES]),
            default => null,
        };
    }

    private function close(string $name): void
    {
        if (($this->open[$name] ?? 0) === 0) {
            $this->odd(1);
            $last = array_key_last($this->reopened[$name] ?? []);
            if ($last !== null) {
                $this->reopenedTotal--;
                if (--$this->reopened[$name][$last] === 0) {
                    unset($this->reopened[$name][$last]);
                }
            }

            return;
        }
        if (in_array($name, self::FORMATTING, true)) {
            // Only the formatting element itself goes, whatever is open inside it.
            for ($i = count($this->stack) - 1; $i >= 0; $i--) {
                if (str_starts_with($this->stack[$i], "$name\0")) {
                    array_splice($this->stack, $i, 1);
                    $this->open[$name]--;

                    return;
                }
            }
        }
        $barriers = match (true) {
            in_array($name, ['table', 'tr', 'tbody', 'thead', 'tfoot'], true) => ['template'],
            in_array($name, self::SCOPES, true) => ['table', 'template'],
            in_array($name, self::BLOCKS, true) => self::SCOPES,
            default => [...self::BLOCKS, ...self::SCOPES],
        };
        $this->popUntil([$name], $barriers);
    }

    /**
     * Closes the innermost of the targets and everything inside it, unless a barrier comes first.
     *
     * @param  list<string>  $targets
     * @param  list<string>  $barriers
     */
    private function popUntil(array $targets, array $barriers): void
    {
        if (! array_any($targets, fn (string $target): bool => ($this->open[$target] ?? 0) > 0)) {
            return;
        }
        for ($i = count($this->stack) - 1; ; $i--) {
            if ($i < 0) {
                return;
            }
            $name = strstr($this->stack[$i], "\0", true);
            if (in_array($name, $targets, true)) {
                break;
            }
            if (in_array($name, $barriers, true)) {
                return;
            }
        }
        // A cell or caption takes its unclosed formatting with it.
        $marked = false;
        foreach (array_splice($this->stack, $i) as $entry) {
            [$name, $attributes] = explode("\0", $entry, 2);
            $this->open[$name]--;
            $marked = $marked || in_array($name, ['td', 'th', 'caption', 'template', 'object', 'marquee', 'applet'], true);
            // The parser keeps at most three identical ones, and never two links.
            if (! $marked && $name !== 'a' && $name !== 'nobr' && in_array($name, self::FORMATTING, true)
                && ($this->reopened[$name][$attributes] ?? 0) < 3) {
                $this->reopened[$name][$attributes] = ($this->reopened[$name][$attributes] ?? 0) + 1;
                if (++$this->reopenedTotal > self::MAX_REOPENED) {
                    throw new PapyrusException('The document leaves too many formatting tags unclosed.');
                }
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Budget;
use Papyrus\Limits;
use Papyrus\PapyrusException;

/**
 * Looks over the markup before the HTML parser does. The parser has no limits of its own: it takes
 * quadratic time on deep nesting or huge tags, reopening unclosed formatting tags lets a few
 * kilobytes grow into millions of elements, and each error or comment costs memory. Nesting is
 * only estimated here; HtmlLoader checks the real depth of the parsed document.
 *
 * The guard cannot know for sure how the parser reads comments and the text of elements such as
 * <style>. So it rewrites them to hold no markup, and the parser sees no tag that was not checked.
 */
final class MarkupGuard
{
    private const int MIN_DEPTH = 1000;

    private const int MAX_REOPENED = 100;

    private const int MAX_ATTRIBUTES = 1000;

    /** Open formatting elements that may be copied without being counted */
    private const int FREE_FORMATTING = 2;

    /** Elements that the parser may add when an end tag splits a formatting element */
    private const int SPLIT_COST = 3;

    /** Comments, doctypes, processing instructions, bad tags and other parser errors */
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

    /** Attributes that the parser reads without an error */
    private const string CLEAN_ATTRIBUTES = '~\G(?>[\t\n\f\r ]++(?:[^\t\n\f\r />="\'<]++'
        .'(?:[\t\n\f\r ]*+=[\t\n\f\r ]*+(?:"[^"]*+"|\'[^\']*+\'|[^\t\n\f\r >"\'<=`]++(?:=[^\t\n\f\r >"\'<=`]*+)?+)(?![^\t\n\f\r />]))?+)?+)*+/?+$~';

    /** Bytes of an attribute that is a name, number or short text; styles, addresses and data may be longer */
    private const int MAX_VALUE = 50_000;

    private const string LONG_VALUE = '~(?<![^\s"\'/])(?:id|name|lang|dir|type|rel|media|align|valign|bgcolor|color|size|face|width|height|border|alt|value|error'
        .'|start|span|colspan|rowspan|cellpadding|cellspacing|data-toc)\s*+=\s*+(?:"[^"]{50000}|\'[^\']{50000}|[^\s"\'>]{50000})~i';

    /** Start tags that may close elements that are open */
    private const array CLOSERS = [
        ...self::BLOCKS, 'a', 'body', 'button', 'caption', 'col', 'colgroup', 'frameset', 'head', 'html', 'input',
        'listing', 'math', 'nobr', 'optgroup', 'option', 'plaintext', 'rb', 'rp', 'rt', 'rtc', 'select', 'svg',
        'tbody', 'td', 'textarea', 'tfoot', 'th', 'thead', 'tr', 'xmp',
    ];

    /** Elements that hide the formatting tags opened before them */
    private const array MARKERS = ['td', 'th', 'caption', 'template', 'object', 'marquee', 'applet'];

    /** Elements that an end tag cannot close through */
    private const array SCOPES = ['table', 'td', 'th', 'caption', 'template', 'object', 'marquee', 'applet'];

    /** Start tags that the parser ignores outside tables */
    private const array TABLE_PARTS = ['tbody', 'thead', 'tfoot', 'tr', 'td', 'th', 'col', 'colgroup', 'caption'];

    /** Start tags that the parser may ignore, or whose elements it may put into the head */
    private const array ELSEWHERE = [
        'html', 'head', 'body', 'frameset', 'frame', 'form', 'base', 'basefont', 'bgsound', 'link', 'meta', 'title',
        'style', 'script', 'noscript', 'noframes', 'template',
    ];

    /** @var list<string> Open elements, outermost first, as "name\0attributes" */
    private array $stack = [];

    /** @var array<string, int> */
    private array $open = [];

    /** @var array<string, array<string, int>> Formatting tags the parser will reopen: name => attributes => count */
    private array $reopened = [];

    private int $reopenedTotal = 0;

    private int $oddities = 0;

    /** Memory that PHP's parser takes for an element with its text, as measured with PHP 8.4 */
    private const int ELEMENT_BYTES = 850;

    /** The same for an attribute or comment */
    private const int HALF_BYTES = 350;

    /** The same for a text */
    private const int NODE_BYTES = 850;

    private int $elements = 0;

    /** Attributes and comments */
    private int $halves = 0;

    /** Comments and stray end tags, which may each leave a text of its own behind them */
    private int $nodes = 0;

    private int $longest = 0;

    /** Bytes of text in tables, but in no cell */
    private int $loose = 0;

    /** Bytes of text since the last element or comment that surely parts it */
    private int $together = 0;

    /** Bytes that the parser copies to put text together */
    private int $joined = 0;

    /** Behind the end of the body comments no longer part its text. */
    private bool $ended = false;

    /** Whether there was text or a start tag since reopened elements were last counted */
    private bool $progress = false;

    /** The markup for the parser, up to $copied in the original */
    private string $output = '';

    private int $copied = 0;

    private function __construct()
    {
    }

    /** The markup to give to the parser. */
    public static function check(string $html, Limits $limits): string
    {
        return (new self())->scan($html, $limits);
    }

    private function scan(string $html, Limits $limits): string
    {
        // A "<" that starts nothing and a NUL are parser errors too.
        $this->odd((int) preg_match_all('~<(?![a-zA-Z!?/])~', $html) + substr_count($html, "\0"));
        // So are control characters, noncharacters and "&amp" without its ";".
        $this->odd((int) preg_match_all('~[\x01-\x08\x0B\x0E-\x1F\x7F]|\xC2[\x80-\x9F]|\xEF(?:\xB7[\x90-\xAF]|\xBF[\xBE\xBF])'
            .'|[\xF0-\xF4][\x8F\x9F\xAF\xBF]\xBF[\xBE\xBF]|&(?:amp|lt|gt|quot|nbsp|copy|reg)(?![;=a-zA-Z0-9])|&#(?![xX]?[0-9a-fA-F]++;)~', $html));
        if (preg_match_all('~&(?:#[a-zA-Z0-9]*+|[a-zA-Z0-9]++;)~', $html) > self::MAX_REFERENCES) {
            throw new PapyrusException('The document has too many character references.');
        }
        $maxDepth = max(self::MIN_DEPTH, $limits->maxDepth * 5);
        $offset = 0;
        while (preg_match(self::TOKEN, $html, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            Budget::check();
            $at = $match[0][1];
            if (strspn($html, "\t\n\f\r ", $offset, $at - $offset) < $at - $offset) {
                $this->progress = true;
                $this->ended = false;
            }
            $this->join($html, $offset, $at - $offset);
            $this->longest = max($this->longest, $at - $offset);
            $offset = $at + strlen($match[0][0]);
            if (! isset($match[5])) {
                $this->odd(1);
                $this->halves++;
                $this->nodes++;
                if (! $this->ended) {
                    $this->together = 0;
                }
                $this->count(0, $limits);
                $offset = $this->comment($html, $at, $offset, $match[1][0] !== '', ($match[2][0] ?? '') !== '');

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
                    if (($this->open['select'] ?? 0) === 0) {
                        $this->together = 0;
                    }
                    // Without an open one, these end tags add an element.
                    if ($name === 'br' || ($this->open['p'] ?? 0) === 0) {
                        $this->count(1, $limits);
                    }
                }
                $this->ended = $this->ended || $name === 'body' || $name === 'html';
                if (($this->open[$name] ?? 0) === 0) {
                    // Takes memory for the error.
                    $this->halves++;
                    $this->nodes++;
                }
                $this->close($name, $limits);
                if (! in_array($name, self::FORMATTING, true)) {
                    $this->reopen($limits);
                }

                continue;
            }
            $this->count(1, $limits);
            if ($this->isAdded($name)) {
                $this->together = 0;
                $this->ended = false;
            }
            if ($attributes !== '') {
                if (preg_match(self::CLEAN_ATTRIBUTES, $attributes) !== 1) {
                    $this->odd((int) preg_match_all('~["\'<=`/]~', (string) preg_replace('~[\t\n\f\r ]++[^\t\n\f\r />="\'<]++(?:="[^"]*+"|=\'[^\']*+\')?+(?=[\t\n\f\r ]|/?$)~', '', $attributes)));
                }
                $count = (int) preg_match_all('~[^\s/=]++(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s"\']++))?+~', $attributes);
                if ($count > self::MAX_ATTRIBUTES) {
                    throw new PapyrusException('An element has too many attributes.');
                }
                $this->longest = max($this->longest, strlen($attributes));
                if (strlen($attributes) > self::MAX_VALUE && preg_match(self::LONG_VALUE, $attributes) === 1) {
                    throw new PapyrusException('An attribute is too long.');
                }
                // An attribute costs the parser about half as much memory as an element.
                $this->halves += $count;
                $this->count(0, $limits);
            }
            if (in_array($name, self::BREAKOUT, true) || ($name === 'font' && preg_match('~\b(?:color|face|size)\b~i', $attributes) === 1)) {
                $this->breakOut();
            }
            $foreign = $name === 'svg' || $name === 'math' || $this->foreign();
            $closed = str_ends_with($attributes, '/') && preg_match('~=[\t\n\f\r ]*+[^\t\n\f\r "\'>]*+/$~', $attributes) !== 1;
            if (in_array($name, self::CLOSERS, true)) {
                $this->reopen($limits);
            }
            $this->progress = true;
            // Raw text is rewritten even in SVG and MathML, where the parser may not be.
            if (in_array($name, self::RAW, true) || $name === 'plaintext') {
                $offset = $this->raw($html, $name, $at, $offset, $foreign && $closed);

                continue;
            }
            if (! $foreign) {
                if (in_array($name, self::VOID, true)) {
                    continue;
                }
                $this->implied($name);
            } elseif ($closed) {
                continue;
            }
            // "annotation-xml" holds HTML when it says so.
            if ($name === 'annotation-xml' && stripos($attributes, 'encoding') !== false) {
                $name = 'foreignobject';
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

        $this->longest = max($this->longest, strlen($html) - $offset);
        $markup = $this->copied === 0 ? $html : $this->output.substr($html, $this->copied);
        // The parser cannot be stopped once it runs.
        Budget::need($this->elements * self::ELEMENT_BYTES + $this->halves * self::HALF_BYTES + $this->nodes * self::NODE_BYTES + $this->joined + 2 * strlen($markup));
        // The parser puts three bytes in place of an invalid one.
        Budget::expectValue(mb_check_encoding($markup, 'UTF-8') ? $this->longest : 3 * $this->longest);

        return $markup;
    }

    /**
     * The parser puts text that directly follows other text together with it, and may copy both
     * for that. Between them may stand what it ignores or puts elsewhere: it moves text that
     * stands in a table, but in no cell, in front of the table.
     */
    private function join(string $html, int $start, int $length): void
    {
        if ($length === 0) {
            return;
        }
        if (($this->open['table'] ?? 0) > 0 && strspn($html, "\t\n\f\r ", $start, $length) < $length && $this->isOutsideCells()) {
            $this->joined += $this->loose;
            $this->loose += $length;
        }
        $this->joined += $this->together;
        $this->together += $length;
    }

    /** Whether a start tag always adds an element where it stands. */
    private function isAdded(string $name): bool
    {
        return match (true) {
            // Closed by the first tag that does not belong into it, or that tag is ignored.
            ($this->open['select'] ?? 0) > 0 => $name === 'option' || $name === 'optgroup',
            in_array($name, self::TABLE_PARTS, true) => ($this->open['table'] ?? 0) > 0 && ($this->open['template'] ?? 0) === 0,
            default => ! in_array($name, self::ELSEWHERE, true),
        };
    }

    private function isOutsideCells(): bool
    {
        for ($i = count($this->stack) - 1; $i >= 0; $i--) {
            $name = strstr($this->stack[$i], "\0", true);
            if (in_array($name, ['td', 'th', 'caption'], true)) {
                return false;
            }
            if (in_array($name, ['table', 'tr', 'tbody', 'thead', 'tfoot', 'colgroup'], true)) {
                return true;
            }
        }

        return false;
    }

    private function count(int $elements, Limits $limits): void
    {
        $this->elements += $elements;
        if ($this->elements + intdiv($this->halves, 2) > $limits->maxElements) {
            throw new PapyrusException("The document has more than {$limits->maxElements} elements, "
                .'counting reopened formatting tags, and attributes and comments as half each.');
        }
    }

    /**
     * After an element closes, the parser may copy the formatting elements that were open in it
     * into what follows. Counts them as if it always does.
     */
    private function reopen(Limits $limits): void
    {
        if (! $this->progress) {
            return;
        }
        $this->progress = false;
        $open = 0;
        foreach (self::FORMATTING as $name) {
            $open += $this->open[$name] ?? 0;
        }
        $this->count($this->reopenedTotal + max(0, $open - self::FREE_FORMATTING), $limits);
    }

    /** Puts $text in place of the original from $start to $end. */
    private function replace(string $html, int $start, int $end, string $text): void
    {
        $this->output .= substr($html, $this->copied, $start - $this->copied).$text;
        $this->copied = $end;
    }

    /** Empties a comment or anything read like one, and returns where the markup goes on. */
    private function comment(string $html, int $at, int $offset, bool $comment, bool $cdata): int
    {
        if ($cdata && $this->foreign()) {
            $close = strpos($html, ']]>', $offset);
            $end = $close === false ? strlen($html) : $close + 3;
            $text = substr($html, $offset, ($close === false ? $end : $close) - $offset);
            self::needToEscape($text);
            $this->replace($html, $at, $end, htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE));

            return $end;
        }
        $end = ($comment ? $this->commentEnd($html, $offset) : $this->after($html, '>', $offset)) ?? strlen($html);
        if ($comment || substr_compare($html, '<!doctype', $at, 9, true) !== 0) {
            $this->replace($html, $at, $end, '<!---->');
        }

        return $end;
    }

    /**
     * Removes all markup from the text of a raw text element, and returns where its end tag is.
     * A tag that closes itself gets an end tag, so that it is empty however it is read.
     */
    private function raw(string $html, string $name, int $at, int $offset, bool $closed): int
    {
        if ($closed) {
            $this->replace($html, $offset - 2, $offset, "></$name>");

            return $offset;
        }
        $end = $name === 'plaintext' ? strlen($html) : ($this->rawEnd($html, $name, $offset) ?? strlen($html));
        $this->longest = max($this->longest, $end - $offset);
        $text = substr($html, $offset, $end - $offset);
        self::needToEscape($text);
        // "xmp" and "plaintext" cannot hold escaped text, so they become "pre".
        if ($name === 'xmp' || $name === 'plaintext') {
            $this->replace($html, $at, $at + 1 + strlen($name), '<pre');
            $newline = str_starts_with($text, "\n") || str_starts_with($text, "\r") ? "\n" : '';
            $this->replace($html, $offset, $end, $newline.htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE).'</pre>');

            $after = $this->after($html, '>', $end) ?? strlen($html);
            $this->replace($html, $end, $after, '');

            return $after;
        }
        $safe = match ($name) {
            'textarea', 'title' => str_replace('<', '&lt;', $text),
            // A CSS escape reads as "<" in a string. "<!--" around a whole sheet is dropped.
            'style' => (string) preg_replace(['~^(\s*+)<!--~', '~<(?=[a-zA-Z!/?])~'], ['$1', '\\\\3c '], $text),
            default => '',
        };
        if ($safe !== $text) {
            $this->replace($html, $offset, $end, $safe);
        }

        return $end;
    }

    /** Escaped text can be five times as long, and is copied before the parser gets it. */
    private static function needToEscape(string $text): void
    {
        Budget::need(3 * (strlen($text) + 4 * substr_count($text, '&') + 3 * substr_count($text, '<') + 3 * substr_count($text, '>')));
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
        if ($name === 'button') {
            $this->popUntil(['button'], self::SCOPES);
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

    private function close(string $name, Limits $limits): void
    {
        if (($this->open[$name] ?? 0) === 0) {
            $this->odd(1);
            $last = array_key_last($this->reopened[$name] ?? []);
            // Behind a marker the parser ignores the end tag.
            if ($last !== null && ! array_any(self::MARKERS, fn (string $marker): bool => ($this->open[$marker] ?? 0) > 0)) {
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
                    if ($i < count($this->stack) - 1) {
                        $this->count(self::SPLIT_COST, $limits);
                    }
                    array_splice($this->stack, $i, 1);
                    $this->open[$name]--;

                    return;
                }
                if (in_array(strstr($this->stack[$i], "\0", true), self::SCOPES, true)) {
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
        foreach (array_splice($this->stack, $i) as $entry) {
            [$name, $attributes] = explode("\0", $entry, 2);
            $this->open[$name]--;
            // The parser keeps at most three identical ones, and one link. A marker does not
            // drop them here: the parser may have ignored the tag that the guard took for one.
            if (in_array($name, self::FORMATTING, true)
                && ($this->reopened[$name][$attributes] ?? 0) < ($name === 'a' || $name === 'nobr' ? 1 : 3)) {
                $this->reopened[$name][$attributes] = ($this->reopened[$name][$attributes] ?? 0) + 1;
                if (++$this->reopenedTotal > self::MAX_REOPENED) {
                    throw new PapyrusException('The document leaves too many formatting tags unclosed.');
                }
            }
        }
    }
}

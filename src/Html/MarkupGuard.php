<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Papyrus\Limits;
use Papyrus\PapyrusException;

/**
 * Looks over the markup before the HTML parser does. The parser has no limits of its own: it takes
 * quadratic time on deep nesting or huge tags, and reopening unclosed formatting tags lets a few
 * kilobytes grow into millions of elements. Nesting is only estimated here; HtmlLoader checks the
 * real depth of the parsed document.
 */
final class MarkupGuard
{
    private const int MIN_DEPTH = 1000;

    private const int MAX_REOPENED = 100;

    private const int MAX_ATTRIBUTES = 1000;

    private const string TOKEN = '~<(?:!--|(/?+)([a-zA-Z][^\s/>]*+)((?:[^>=]++|=(?:\s*+(?:"[^"]*+"?+|\'[^\']*+\'?+))?+)*+)>?+)~';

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

    private function __construct()
    {
    }

    public static function check(string $html, Limits $limits): void
    {
        (new self())->scan($html, $limits);
    }

    private function scan(string $html, Limits $limits): void
    {
        $maxDepth = max(self::MIN_DEPTH, $limits->maxDepth * 5);
        $elements = 0;
        $offset = 0;
        while (preg_match(self::TOKEN, $html, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $offset = $match[0][1] + strlen($match[0][0]);
            if (! isset($match[2])) {
                $end = strpos($html, '-->', $offset - 2);
                if ($end === false) {
                    return;
                }
                $offset = $end + 3;

                continue;
            }
            $name = strtolower($match[2][0]);
            $attributes = $match[3][0];
            if ($match[1][0] === '/') {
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
            if ($name === 'plaintext') {
                return;
            }
            if (in_array($name, self::RAW, true)) {
                $end = stripos($html, "</$name", $offset);
                if ($end === false) {
                    return;
                }
                $offset = $end;

                continue;
            }
            $foreign = $name === 'svg' || $name === 'math' || ($this->open['svg'] ?? 0) + ($this->open['math'] ?? 0) > 0;
            if (in_array($name, self::VOID, true) || ($foreign && str_ends_with($attributes, '/'))) {
                continue;
            }
            $this->implied($name);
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

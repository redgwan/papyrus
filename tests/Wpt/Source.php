<?php

declare(strict_types=1);

namespace Papyrus\Tests\Wpt;

/**
 * One file of web-platform-tests, read as text: what kind of test it is, and its HTML made
 * fit for Papyrus. Nothing in it is ever run.
 */
final readonly class Source
{
    /** Scripts that only compare stated sizes, which LayoutCheck does in PHP instead */
    private const array HARNESS = ['testharness.js', 'testharnessreport.js', 'check-layout-th.js'];

    private const string VOID = 'area|base|br|col|embed|hr|img|input|link|meta|param|source|track|wbr';

    public string $html;

    public function __construct(public string $root, public string $path, ?string $html = null)
    {
        if ($html !== null) {
            $this->html = $html;

            return;
        }
        $html = @file_get_contents("$root/$path");
        if ($html === false) {
            throw new \RuntimeException("Cannot read $path");
        }
        if (preg_match('/\.(xht|xhtml|xml)$/', $path) === 1) {
            $html = self::fromXhtml($html);
        }
        $this->html = $html;
    }

    /** @return list<array{bool, string}> Whether it must match, and the reference's path */
    public function references(): array
    {
        $references = [];
        foreach ($this->tags('link') as $tag) {
            $rel = strtolower(self::attribute($tag, 'rel') ?? '');
            $href = self::attribute($tag, 'href');
            if (($rel === 'match' || $rel === 'mismatch') && $href !== null) {
                $references[] = [$rel === 'match', $this->resolve($href) ?? $href];
            }
        }

        return $references;
    }

    /**
     * The selectors given to checkLayout(), when that is all the scripting the test does.
     *
     * @return list<string>
     */
    public function layoutSelectors(): array
    {
        if (! str_contains($this->html, 'check-layout-th.js')) {
            return [];
        }
        $call = '/checkLayout\(\s*([\'"])((?:(?!\1).)*)\1\s*(?:,\s*(?:true|false)\s*)?\)\s*;?/';
        preg_match_all('~<script\b([^>]*)>(.*?)</script\s*>~is', $this->html, $scripts, PREG_SET_ORDER);
        foreach ($scripts as [, $attributes, $body]) {
            $src = self::attribute("<script $attributes>", 'src');
            if ($src !== null ? ! in_array(basename($src), self::HARNESS, true) : trim((string) preg_replace($call, '', $body)) !== '') {
                return [];
            }
        }
        preg_match_all($call, $this->html, $calls);

        return array_values(array_unique($calls[2]));
    }

    /** Why the test cannot be run without a browser, or null. */
    public function excluded(): ?string
    {
        if (preg_match('/\.sub\.|-manual\.|-crash\.|\.tentative\./', $this->path) === 1) {
            return 'needs a server, a person or is tentative';
        }
        foreach ($this->tags('meta') as $tag) {
            if (strtolower(self::attribute($tag, 'name') ?? '') === 'flags'
                && preg_match('/\b(?:interact|animated|userstyle|dom|speech)\b/', self::attribute($tag, 'content') ?? '') === 1) {
                return 'needs a browser feature named in its flags';
            }
        }
        if (preg_match('~<script\b|reftest-wait~i', $this->html) === 1 && $this->layoutSelectors() === []) {
            return 'needs JavaScript';
        }

        return null;
    }

    /** A print test is drawn on the pages that WPT prints on, others on its 800 x 600 window. */
    public function isPrint(): bool
    {
        return str_starts_with($this->path, 'css/printing/')
            || preg_match('/-print(?:-ref)?\.[a-z]+$/', $this->path) === 1
            || preg_match('~name=.?flags[^>]*\bpaged\b~i', $this->html) === 1;
    }

    /** @return array{int, int} The largest difference of a channel and count of pixels that <meta name=fuzzy> allows */
    public function fuzziness(): array
    {
        foreach ($this->tags('meta') as $tag) {
            if (strtolower(self::attribute($tag, 'name') ?? '') !== 'fuzzy') {
                continue;
            }
            $content = preg_replace('/^[^;=]*:|maxDifference=|totalPixels=|\s/', '', self::attribute($tag, 'content') ?? '') ?? '';
            if (preg_match('/^(?:\d+-)?(\d+);(?:\d+-)?(\d+)$/', $content, $match) === 1) {
                return [(int) $match[1], (int) $match[2]];
            }
        }

        return [0, 0];
    }

    public function usesAhem(): bool
    {
        return stripos($this->html, 'ahem') !== false;
    }

    /** The HTML without its stylesheets and style attributes, to see whether a pass needs them. */
    public function withoutCss(): self
    {
        $html = preg_replace('~<style\b[^>]*>.*?</style\s*>|<link\b[^>]*rel\s*=\s*["\']?stylesheet[^>]*>~is', '', $this->html) ?? '';

        return new self($this->root, $this->path, preg_replace('~\sstyle\s*=\s*(?:"[^"]*"|\'[^\']*\')~i', '', $html) ?? '');
    }

    /**
     * The HTML with every URL written from the root of the tests, which is Papyrus's base
     * directory, and the body margin of a browser. The Ahem stylesheet is left out: the runner
     * registers the font itself.
     */
    public function document(): string
    {
        $html = preg_replace('~<link\b[^>]*ahem\.css[^>]*>~i', '', $this->html) ?? '';
        // Tests are written for a browser's page margin, which Papyrus does not have. First in the
        // document, so that the test's own rules win.
        $html = preg_replace('~^(\s*<!DOCTYPE[^>]*>)?~i', '$0<style>:where(body) { margin: 8px }</style>', $html, 1) ?? '';
        $html = preg_replace_callback('~<(?:img|link)\b[^>]*>~i', function (array $tag): string {
            if (preg_match('~rel\s*=\s*["\']?(?:mis)?match~i', $tag[0]) === 1) {
                return $tag[0];
            }

            return preg_replace_callback(
                '~(\s(?:src|href)\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s>"\']+)~i',
                fn (array $m): string => $m[1].'"'.$this->rootRelative(trim($m[2], '"\'')).'"',
                $tag[0],
            ) ?? $tag[0];
        }, $html) ?? '';

        return preg_replace_callback(
            '~url\(\s*("[^"]*"|\'[^\']*\'|[^)\'"\s]*)\s*\)~i',
            fn (array $m): string => 'url("'.$this->rootRelative(trim($m[1], '"\'')).'")',
            $html,
        ) ?? '';
    }

    /**
     * The files this one needs: images, stylesheets and what they name.
     *
     * @return list<string>
     */
    public function resources(): array
    {
        preg_match_all('~<(?:img|link)\b[^>]*?\s(?:src|href)\s*=\s*["\']?([^"\'\s>]+)|url\(\s*["\']?([^"\')\s]+)~i', $this->html, $found, PREG_SET_ORDER);
        $files = [];
        foreach ($found as $match) {
            // Only the group that matched is the last one.
            $path = $this->resolve((string) end($match));
            if ($path !== null && is_file("{$this->root}/$path") && preg_match('/\.(css|png|jpe?g|gif|svg|ttf|otf|woff2?)$/i', $path) === 1) {
                $files[$path] = true;
            }
        }

        return array_keys($files);
    }

    /** A URL of this file as a path from the root, or null for data:, remote and empty URLs. */
    private function resolve(string $url): ?string
    {
        $url = substr($url, 0, strcspn($url, '?#'));
        if ($url === '' || preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $url) === 1) {
            return null;
        }
        $parts = str_starts_with($url, '/') || dirname($this->path) === '.' ? [] : explode('/', dirname($this->path));
        foreach (explode('/', $url) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '.' && $part !== '') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    private function rootRelative(string $url): string
    {
        return $this->resolve($url) ?? $url;
    }

    /** @return list<string> */
    private function tags(string $name): array
    {
        preg_match_all("~<$name\\b[^>]*>~i", $this->html, $tags);

        return $tags[0];
    }

    private static function attribute(string $tag, string $name): ?string
    {
        if (preg_match('~\s'.$name.'\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))~i', $tag, $match) !== 1) {
            return null;
        }

        // Exactly one of the three groups holds the value.
        return html_entity_decode(implode('', array_slice($match, 1)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Papyrus reads HTML, where CDATA marks and self-closed elements mean something else. */
    private static function fromXhtml(string $html): string
    {
        $html = preg_replace('~<\?xml[^>]*\?>|<!\[CDATA\[|\]\]>~', '', $html) ?? '';

        // svg:svg is SVG in XML and an unknown element, silently empty, in HTML.
        $html = preg_replace('~<(/?)(?:svg|math|m|mml):~', '<$1', $html) ?? '';

        return preg_replace('~<(?!(?:'.self::VOID.')\b)([a-zA-Z][\w-]*)((?:\s+[^\s=/>]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'))?)*)\s*/>~', '<$1$2></$1>', $html) ?? '';
    }
}

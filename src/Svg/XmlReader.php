<?php

declare(strict_types=1);

namespace Papyrus\Svg;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;

/**
 * A reader for the XML of an SVG file, small on purpose: it knows no document types, so no
 * entity is ever declared, expanded or fetched, and it keeps its own stack, so that no depth
 * of nesting can exhaust PHP's.
 *
 * @internal
 */
final class XmlReader
{
    private const string SVG = 'http://www.w3.org/2000/svg';

    private const int MAX_ATTRIBUTES = 200;

    private const string NAME = '[A-Za-z_:\x80-\xFF][A-Za-z0-9_:.\-\x80-\xFF]*+';

    private const string TAG = '~\G<('.self::NAME.')~';

    private const string ATTRIBUTE = '~\G[ \t\r\n]++('.self::NAME.')[ \t\r\n]*+=[ \t\r\n]*+(?:"([^"<]*+)"|\'([^\'<]*+)\')~';

    private const string END = '~\G</('.self::NAME.')[ \t\r\n]*+>~';

    private const string CORRUPT = 'corrupt SVG: the XML is not well-formed';

    public function __construct(private readonly Warnings $warnings)
    {
    }

    /**
     * The tree of the root <svg>, with elements of other namespaces left out.
     *
     * @param  int  $maxElements  Elements of any namespace
     * @param  int  $count  Is set to the number of elements read
     *
     * @throws SvgRefused
     */
    public function read(string $xml, int $maxElements, int $maxDepth, int &$count): Node
    {
        $xml = $this->decode($xml);
        $length = strlen($xml);
        $offset = 0;
        $count = 0;
        $root = null;
        /** @var list<array{string, Node|null}> $open Name as written, and the node if it is kept */
        $open = [];
        /** @var array<string, true> $prefixes Those that stand for SVG */
        $prefixes = [];
        while ($offset < $length) {
            Budget::check();
            $at = strpos($xml, '<', $offset);
            if ($at === false) {
                break;
            }
            if ($at > $offset) {
                $this->text($open, substr($xml, $offset, $at - $offset), true);
            }
            if (substr_compare($xml, '<!--', $at, 4) === 0) {
                $offset = $this->after($xml, '-->', $at + 4);
            } elseif (substr_compare($xml, '<![CDATA[', $at, 9) === 0) {
                $offset = $this->after($xml, ']]>', $at + 9);
                $this->text($open, substr($xml, $at + 9, $offset - $at - 12), false);
            } elseif (substr_compare($xml, '<?', $at, 2) === 0) {
                $offset = $this->after($xml, '?>', $at + 2);
            } elseif (substr_compare($xml, '<!', $at, 2) === 0) {
                $offset = $this->doctype($xml, $at + 2);
            } elseif (preg_match(self::END, $xml, $match, 0, $at) === 1) {
                $last = array_pop($open);
                if ($last === null || $last[0] !== $match[1]) {
                    throw new SvgRefused(self::CORRUPT);
                }
                $offset = $at + strlen($match[0]);
                if ($open === []) {
                    break;
                }
            } elseif (preg_match(self::TAG, $xml, $match, 0, $at) === 1) {
                if (++$count > $maxElements) {
                    throw new SvgRefused('it has too many elements (Limits::$maxSvgElements or $maxTotalSvgElements)');
                }
                $name = $match[1];
                $offset = $at + strlen($match[0]);
                $attributes = $this->attributes($xml, $offset);
                preg_match('~\G[ \t\r\n]*+(/?)>~', $xml, $close, 0, $offset);
                if ($close === []) {
                    throw new SvgRefused(self::CORRUPT);
                }
                $offset += strlen($close[0]);
                if ($root === null) {
                    foreach ($attributes as $key => $value) {
                        if (str_starts_with($key, 'xmlns:') && $value === self::SVG) {
                            $prefixes[substr($key, 6)] = true;
                        }
                    }
                }
                $colon = strpos($name, ':');
                $local = $colon === false ? $name : (isset($prefixes[substr($name, 0, $colon)]) ? substr($name, $colon + 1) : null);
                $parent = $open === [] ? null : $open[count($open) - 1][1];
                $node = null;
                if ($local !== null && ($root === null || $parent !== null)) {
                    $node = new Node($local, Node::bounded($local, self::kept($attributes), $this->warnings));
                    if ($root === null) {
                        if ($local !== 'svg') {
                            throw new SvgRefused('the root element is not <svg>');
                        }
                        $root = $node;
                    } else {
                        $parent->children[] = $node;
                    }
                } elseif ($root === null) {
                    throw new SvgRefused('the root element is not <svg>');
                }
                if ($close[1] === '') {
                    $open[] = [$name, $node];
                    if (count($open) > $maxDepth) {
                        throw new SvgRefused('it is nested too deep (Limits::$maxSvgDepth)');
                    }
                } elseif ($open === []) {
                    break;
                }
            } else {
                throw new SvgRefused(self::CORRUPT);
            }
        }
        if ($root === null || $open !== []) {
            throw new SvgRefused(self::CORRUPT);
        }

        return $root;
    }

    /** UTF-8, whatever the file says it is in. */
    private function decode(string $xml): string
    {
        $encoding = match (substr($xml, 0, 2)) {
            "\xFF\xFE" => 'UTF-16LE',
            "\xFE\xFF" => 'UTF-16BE',
            default => null,
        };
        if ($encoding !== null) {
            Budget::need(3 * strlen($xml));
            $xml = mb_convert_encoding(substr($xml, 2), 'UTF-8', $encoding);
        } elseif (preg_match('~^<\?xml[^>]{0,200}?encoding\s*=\s*["\'](iso-8859-1|latin1|windows-1252)["\']~i', $xml, $match) === 1) {
            Budget::need(3 * strlen($xml));
            $xml = mb_convert_encoding($xml, 'UTF-8', strtolower($match[1]) === 'windows-1252' ? 'Windows-1252' : 'ISO-8859-1');
        }
        if (str_starts_with($xml, "\xEF\xBB\xBF")) {
            $xml = substr($xml, 3);
        }

        return mb_check_encoding($xml, 'UTF-8') ? $xml : mb_scrub($xml, 'UTF-8');
    }

    private function after(string $xml, string $closer, int $offset): int
    {
        $end = strpos($xml, $closer, $offset);
        if ($end === false) {
            throw new SvgRefused(self::CORRUPT);
        }

        return $end + strlen($closer);
    }

    /** Skips "<!DOCTYPE ...>", with its quoted strings and internal subset, unread. */
    private function doctype(string $xml, int $offset): int
    {
        $length = strlen($xml);
        $depth = 0;
        while ($offset < $length) {
            Budget::check();
            $offset += strcspn($xml, '"\'[]<>', $offset);
            if ($offset >= $length) {
                break;
            }
            $char = $xml[$offset];
            if ($char === '"' || $char === "'") {
                $offset = $this->after($xml, $char, $offset + 1);

                continue;
            }
            if (substr_compare($xml, '<!--', $offset, 4) === 0) {
                $offset = $this->after($xml, '-->', $offset + 4);

                continue;
            }
            if (substr_compare($xml, '<!ENTITY', $offset, 8) === 0) {
                $this->warnings->add('SVG: entities declared in a DOCTYPE are not read');
            }
            $depth += $char === '[' ? 1 : ($char === ']' ? -1 : 0);
            $offset++;
            if ($char === '>' && $depth <= 0) {
                return $offset;
            }
        }

        throw new SvgRefused(self::CORRUPT);
    }

    /** @return array<string, string> */
    private function attributes(string $xml, int &$offset): array
    {
        $attributes = [];
        while (preg_match(self::ATTRIBUTE, $xml, $match, 0, $offset) === 1) {
            Budget::check();
            $offset += strlen($match[0]);
            if (count($attributes) >= self::MAX_ATTRIBUTES) {
                throw new SvgRefused('an element has too many attributes');
            }
            $value = $match[3] ?? $match[2] ?? '';
            if (str_contains($value, '&')) {
                $value = $this->references($value);
            }
            $attributes[$match[1]] = $value;
        }

        return $attributes;
    }

    /**
     * Without namespaces, but for the ones SVG uses.
     *
     * @param  array<string, string>  $attributes
     * @return array<string, string>
     */
    private static function kept(array $attributes): array
    {
        $kept = [];
        foreach ($attributes as $name => $value) {
            if ($name === 'xlink:href') {
                $kept['href'] ??= $value;
            } elseif ($name === 'xml:space' || ! str_contains($name, ':')) {
                $kept[$name] = $value;
            }
        }

        return $kept;
    }

    /** @param list<array{string, Node|null}> $open */
    private function text(array $open, string $text, bool $references): void
    {
        if ($open === []) {
            return;
        }
        $node = $open[count($open) - 1][1];
        if ($node === null || ! in_array($node->name, ['text', 'tspan', 'style', 'a', 'textPath'], true)) {
            return;
        }
        if ($references && str_contains($text, '&')) {
            $text = $this->references($text);
        }
        $node->addText($text);
    }

    /** Only the five entities of XML and numbered characters: nothing else is declared. */
    private function references(string $text): string
    {
        return (string) preg_replace_callback('~&(#x[0-9a-fA-F]{1,6}|#\d{1,7}|[^#;&\s<][^;&\s<]{0,63});~', function (array $match): string {
            $name = $match[1];
            if ($name[0] === '#') {
                $code = $name[1] === 'x' ? (int) hexdec(substr($name, 2)) : (int) substr($name, 1);

                return (string) mb_chr($code, 'UTF-8');
            }
            $known = ['amp' => '&', 'lt' => '<', 'gt' => '>', 'quot' => '"', 'apos' => "'"][$name] ?? null;
            if ($known === null) {
                $this->warnings->add('SVG: entities other than the five of XML are not read');
            }

            return $known ?? '';
        }, $text);
    }
}

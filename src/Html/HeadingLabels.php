<?php

declare(strict_types=1);

namespace Papyrus\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Papyrus\BookWord;
use Papyrus\Budget;
use Papyrus\Css\Matcher;
use Papyrus\Diagnostics\Warnings;
use Papyrus\PapyrusException;
use Papyrus\Text\Languages;

/**
 * Numbers the headings that Document::numberHeadings() names. It marks each element and writes
 * the CSS that shows the label, so that the label is ordinary generated content with an ordinary
 * counter. The rules go with the default stylesheet: any rule of the author wins.
 */
final class HeadingLabels
{
    private const string MARK = 'data-papyrus-label';

    /** @var \SplObjectStorage<Element, string> the counter that each marked element counts */
    public readonly \SplObjectStorage $elements;

    /** @var array<string, true> */
    private array $counters = [];

    /** @var array<string, int> CSS declarations => the value of the mark that gets them */
    private array $rules = [];

    private function __construct()
    {
        $this->elements = new \SplObjectStorage();
    }

    /**
     * @param  list<HeadingSetting>  $settings  of two that match one element, the later one wins
     * @param  string|null  $language  for elements with no lang attribute around them
     */
    public static function apply(HTMLDocument $document, array $settings, ?string $language, Warnings $warnings): self
    {
        $labels = new self();
        foreach ($document->querySelectorAll('['.self::MARK.']') as $element) {
            $element->removeAttribute(self::MARK);
        }
        /** @var \SplObjectStorage<Element, HeadingSetting> $matches */
        $matches = new \SplObjectStorage();
        $matcher = new Matcher($document);
        foreach ($settings as $setting) {
            $found = false;
            foreach (SelectorLookup::all($matcher, $setting->query) as $element) {
                Budget::check();
                $found = true;
                $matches[$element] = $setting;
            }
            if (! $found) {
                $warnings->add('Numbered no heading: nothing matches the selector "'.mb_strimwidth($setting->selector, 0, 80, '...', 'UTF-8').'"');
            }
        }
        $free = [];
        foreach ($matches as $element) {
            Budget::check();
            $setting = $matches[$element];
            $tag = $setting->language ?? self::language($element) ?? $language;
            $format = $setting->format;
            // A lang attribute that Papyrus has no words for: the document's language stands in.
            $needed = $setting->word instanceof BookWord || $format === null;
            if ($needed && $setting->language === null && $tag !== null && $tag !== $language && ! Languages::has($tag)) {
                if ($language !== null && Languages::has($language)) {
                    $warnings->add('Numbered headings: no words for the language "'.mb_strimwidth($tag, 0, 40, '...', 'UTF-8').'" of a lang attribute; used "'.$language.'"');
                    $tag = $language;
                }
            }
            if ($setting->word instanceof BookWord) {
                $tag ??= throw new PapyrusException('numberHeadings() needs a language: give one, or set the lang attribute.');
                $pattern = $setting->word->pattern($tag);
                $format ??= $setting->word->format($tag);
                $counter = 'papyrus-'.$setting->word->value;
            } else {
                $pattern = $setting->word;
                // A pattern of one's own needs a language only for its digits.
                $format ??= $tag !== null && Languages::has($tag) ? BookWord::Chapter->format($tag) : 'decimal';
                $free[$pattern] ??= count($free) + 1;
                $counter = 'papyrus-heading-'.$free[$pattern];
            }
            [$before, $after] = explode('{n}', $pattern, 2);
            // The space at the end parts the label from the title in bookmarks and references.
            $rule = 'content:'.self::string($before)." counter($counter,$format) ".self::string("$after ")
                .($setting->inline ? '' : ';display:block;break-after:avoid');
            $element->setAttribute(self::MARK, (string) ($labels->rules[$rule] ??= count($labels->rules)));
            $labels->elements[$element] = $counter;
            $labels->counters[$counter] = true;
        }

        return $labels;
    }

    public function css(): string
    {
        $css = '';
        foreach ($this->rules as $declarations => $mark) {
            $css .= '['.self::MARK."=\"$mark\"]::before{{$declarations}}";
        }

        return $css;
    }

    /** @return list<string> */
    public function counters(): array
    {
        return array_keys($this->counters);
    }

    private static function language(Element $element): ?string
    {
        for ($node = $element; $node !== null; $node = $node->parentElement) {
            if ($node->hasAttribute('lang')) {
                return trim($node->getAttribute('lang') ?? '') ?: null;
            }
        }

        return null;
    }

    private static function string(string $text): string
    {
        return '"'.preg_replace_callback('/[\x00-\x1F\x7F"\\\\]/', static fn (array $m): string => sprintf('\\%X ', ord($m[0])), $text).'"';
    }
}

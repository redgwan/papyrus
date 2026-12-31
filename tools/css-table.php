<?php

declare(strict_types=1);

/*
 * Writes docs/css-table.md: for each property, the values Papyrus accepts and the values it ignores,
 * and how many chosen web-platform-tests that use the property pass (docs/adr/0020).
 *
 *   php tools/css-table.php           writes the file
 *   php tools/css-table.php --check   writes nothing; exits 1 if the file is not what this writes
 *
 * Each value is rendered on a test element. It is accepted when that gives no warning and the
 * declaration is kept. A property whose accepted values all give the same PDF is marked, so that
 * one that is read but never used cannot pass for a supported one. The values are in
 * tools/css-table/values.php.
 */

require dirname(__DIR__).'/vendor/autoload.php';

use Papyrus\Css\Compiler;
use Papyrus\Css\Parser;
use Papyrus\Css\Properties;
use Papyrus\Css\RuleSet;
use Papyrus\Css\Shorthands;
use Papyrus\Diagnostics\Warnings;
use Papyrus\Document;
use Papyrus\Tests\Wpt\Source;
use Papyrus\Tests\Wpt\TestList;

/** Well-known properties that Papyrus does not support, which authors use often */
const UNSUPPORTED = [
    'columns', 'column-count', 'column-width', 'column-gap', 'column-rule', 'column-fill',
    'text-shadow', 'word-spacing', 'font-variant', 'hyphens',
    'tab-size', 'flex', 'flex-direction', 'flex-wrap', 'flex-grow', 'flex-shrink', 'flex-basis', 'justify-content',
    'align-items', 'align-self', 'gap', 'row-gap', 'grid-template-columns', 'quotes', 'text-overflow',
    'object-fit', 'aspect-ratio', 'writing-mode', 'font-feature-settings',
    'clip-path', 'filter', 'text-wrap', 'image-orientation',
];

/** Shorthands and aliases that Shorthands::longhands() knows, which are not in Properties::FIELDS */
const SHORTHANDS = [
    'margin', 'padding', 'border', 'border-top', 'border-right', 'border-bottom', 'border-left', 'border-width',
    'border-style', 'border-color', 'border-radius', 'background', 'font', 'list-style', 'text-decoration',
    'page-break-before', 'page-break-after', 'page-break-inside', 'word-wrap', 'overflow',
    'inset', 'inset-block', 'inset-inline',
];

/** Longhands of Properties::FIELDS that are not written in CSS */
const NOT_CSS = ['-x-lang'];

/**
 * Properties whose effect one test element cannot show: counters, running elements, breaks, orphans
 * and widows, clear, and line-break, which needs Chinese, Japanese or Korean text. They are not marked.
 */
const UNSEEN = [
    'counter-reset', 'counter-increment', 'counter-set', 'string-set', 'position', 'break-before', 'break-after',
    'break-inside', 'page-break-before', 'page-break-after', 'page-break-inside', 'orphans', 'widows', 'line-break', 'clear',
    'z-index',
];

/** A 1 x 1 PNG as a data URL, the same one that tools/css-table/values.php tries */
const PICTURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
const IMAGE = 'url("'.PICTURE.'")';

/**
 * The element and extra style for a property whose accepted values all look the same on the usual
 * element: another one that shows them.
 */
const ALTERNATIVE = [
    // An image that is one pixel, so that its size and position show; the gradient would hide them
    'background-size' => ['div', 'background-image:'.IMAGE],
    'background-position' => ['div', 'background-image:'.IMAGE],
    // An auto width leaves room for a right margin, and a narrow box lets a minimum show
    'margin-right' => ['div', 'width:auto'],
    'margin-inline-end' => ['div', 'width:auto'],
    'min-width' => ['div', 'width:5px'],
    'min-height' => ['div', 'height:2px'],
];

/** What a property needs beside it to show its effect, given to the test element with and without it */
const NEEDS = [
    'transform-origin' => 'transform:rotate(10deg)', 'object-position' => 'object-fit:none',
    // Offsets move positioned boxes only
    'top' => 'position:relative', 'right' => 'position:relative', 'bottom' => 'position:relative', 'left' => 'position:relative',
    'inset' => 'position:relative', 'inset-block' => 'position:relative', 'inset-inline' => 'position:relative',
    'inset-block-start' => 'position:relative', 'inset-block-end' => 'position:relative',
    'inset-inline-start' => 'position:relative', 'inset-inline-end' => 'position:relative',
];

/** The element a property applies to, where a plain block would not show its effect */
const CONTEXT = [
    'border-collapse' => 'table', 'border-spacing' => 'table', 'table-layout' => 'table', 'empty-cells' => 'table',
    'caption-side' => 'caption',
    'vertical-align' => 'span',
    'list-style' => 'li', 'list-style-type' => 'li',
    // A picture in a box of its own: a div would show nothing of object-fit
    'object-fit' => 'img', 'object-position' => 'img',
];

/**
 * An element with the style given to it, and the same element without the declaration. $extra is
 * what the property needs to show an effect, given to both, such as a transform for its origin.
 */
function markup(string $context, string $style, string $extra = ''): string
{
    $base = [
        'div' => 'width:120px;padding:4px;border:1px solid;background:linear-gradient(red,blue);font-size:12px',
        'li' => 'border:1px solid;padding:4px',
        'td' => 'border:1px solid;padding:2px',
        'table' => 'width:200px;border:1px solid;border-spacing:2px;border-collapse:separate',
        'caption' => 'border:1px solid;padding:2px',
        'span' => 'font-size:12px',
        'img' => 'width:60px;height:30px;border:1px solid',
    ][$context];
    $attribute = static fn (string $css): string => htmlspecialchars(implode(';', array_filter([$base, $extra, $css], static fn (string $s): bool => $s !== '')), ENT_QUOTES);
    $text = "Hello   wide\n<b>bold</b> <span>span</span> longwordwithoutbreaksinthebox ضيف عربي 3 end";
    // A cell with one line beside three larger ones, so that each vertical alignment shows
    $cell = '<td style="border:1px solid;font-size:24px;vertical-align:baseline">a<br>b<br>c</td>';

    return match ($context) {
        'span' => '<div style="font-size:12px">text <span style="'.$attribute($style).'">span</span> text</div>',
        // The block after it shows a bottom margin, which nothing would show at the end of a page
        'div' => '<div style="'.$attribute($style).'">'.$text.'</div><div>after</div>',
        'li' => '<ul><li style="'.$attribute($style).'">'.$text.'</li></ul>',
        'img' => '<img src="'.PICTURE.'" style="'.$attribute($style).'">',
        'td' => '<table style="width:200px"><tr><td style="'.$attribute($style).'">Hi</td>'.$cell.'</tr></table>',
        'table' => '<table style="'.$attribute($style).'"><tr><td style="border:1px solid">Hello</td><td style="border:1px solid">x<br>y</td></tr>'
            .'<tr><td style="border:1px solid"></td><td style="border:1px solid">z</td></tr></table>',
        'caption' => '<table style="width:200px"><caption style="'.$attribute($style).'">Caption text</caption><tr><td>x</td></tr></table>',
        default => throw new RuntimeException("No test element for $context"),
    };
}

/** @return array{string, list<string>} the PDF, and the warnings */
function render(string $html): array
{
    $result = (new Document($html))->created(new DateTimeImmutable('2000-01-01'))->render();

    return [$result->bytes(), $result->warnings()];
}

/** Whether Papyrus's parser and compiler keep the declaration, rather than dropping it without a word */
function kept(string $name, string $value): bool
{
    $rule = (new Compiler(new Warnings()))->rule((new Parser(new Warnings()))->parseInline("$name: $value"), RuleSet::AUTHOR);

    return $rule->normal !== [] || $rule->important !== [];
}

/**
 * Every property and shorthand the table has a row for, sorted.
 *
 * @return list<string>
 */
function rows(): array
{
    $names = [];
    foreach ([...array_keys(Properties::FIELDS), ...array_keys(Properties::LOGICAL), ...SHORTHANDS, ...UNSUPPORTED] as $name) {
        $names[$name] = true;
    }
    foreach (NOT_CSS as $name) {
        unset($names[$name]);
    }
    // Logical forms of the sides: block and inline, start and end, and for a border its width, style and colour
    foreach (['margin', 'padding', 'border'] as $box) {
        foreach (['block', 'inline'] as $axis) {
            foreach (['', '-start', '-end'] as $side) {
                foreach ($box === 'border' ? ['', '-width', '-style', '-color'] : [''] as $part) {
                    $name = "$box-$axis$side$part";
                    if (Shorthands::longhands($name) !== null) {
                        $names[$name] = true;
                    }
                }
            }
        }
    }
    $names = array_keys($names);
    sort($names, SORT_STRING);

    return $names;
}

/** @return array<string, true> the names of the properties in a test's style sheets and style attributes */
function usedNames(string $html): array
{
    $html = preg_replace('~/\*.*?\*/|<!--(?!\[CDATA).*?-->~s', '', $html) ?? '';
    preg_match_all('~<style\b[^>]*>(.*?)</style>|\sstyle\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~is', $html, $css);
    preg_match_all('/(?<![\w-])([a-z][a-z-]*)\s*:/i', implode(";\n", [...$css[1], ...$css[2], ...$css[3]]), $match);

    return array_fill_keys(array_map(strtolower(...), $match[1]), true);
}

/**
 * For each name, how many judged tests use it in their source or reference, and how many of those pass.
 * A test is judged when it passes or fails (docs/adr/0020).
 *
 * @param  list<string>  $names
 * @return array<string, array{int, int}> passed and judged, by name
 */
function browserTests(array $names): array
{
    $counts = array_fill_keys($names, [0, 0]);
    foreach (TestList::read() as $path => $outcome) {
        if ($outcome !== 'pass' && $outcome !== 'fail') {
            continue;
        }
        $source = new Source(TestList::ROOT, $path);
        $used = usedNames($source->html);
        foreach ($source->references() as [, $reference]) {
            try {
                $used += usedNames((new Source(TestList::ROOT, $reference))->html);
            } catch (RuntimeException) {
                // A reference that is missing counts for nothing; the runner reports it as unsupported.
            }
        }
        foreach ($names as $name) {
            if (isset($used[$name])) {
                [$passed, $judged] = $counts[$name];
                $counts[$name] = [$passed + ($outcome === 'pass' ? 1 : 0), $judged + 1];
            }
        }
    }

    return $counts;
}

$check = in_array('--check', $_SERVER['argv'] ?? [], true);
$values = require __DIR__.'/css-table/values.php';
$names = rows();
$file = dirname(__DIR__).'/docs/css-table.md';

/** @param list<array{value: string, pdf: string}> $accepted */
function distinctPictures(array $accepted): int
{
    return count(array_unique(array_column($accepted, 'pdf')));
}

/**
 * Each value on the element, with its picture when accepted. A value that is not accepted is ignored,
 * partly if the element still differs from $control, the one without the value.
 *
 * @param  list<string>  $values
 * @return array{list<array{value: string, pdf: string}>, list<string>} accepted values, and ignored ones
 */
function trial(string $name, array $values, string $context, string $extra, string $control): array
{
    $accepted = $ignored = [];
    foreach ($values as $value) {
        // The data URL of the example image is shortened in the table, which only needs its type.
        $shown = '`'.str_replace('|', '\|', preg_replace('/url\("data:[^"]*"\)/', 'url(image)', $value) ?? $value).'`';
        // A value the parser or compiler drops needs no rendering to be ignored.
        if (! kept($name, $value)) {
            $ignored[] = $shown;
            continue;
        }
        [$pdf, $warned] = render(markup($context, "$name: $value", $extra));
        if ($warned !== []) {
            $ignored[] = $shown.($pdf !== $control ? ' (partly)' : '');
            continue;
        }
        $accepted[] = ['value' => $shown, 'pdf' => $pdf];
    }

    return [$accepted, $ignored];
}

$controls = [];
$lines = '';
$tests = browserTests($names);
foreach ($names as $name) {
    $values[$name] ?? throw new RuntimeException("tools/css-table/values.php has no values for $name");
    $accepted = $ignored = [];
    // A second element is used where the first cannot tell the accepted values apart.
    foreach ([[CONTEXT[$name] ?? 'div', NEEDS[$name] ?? ''], ALTERNATIVE[$name] ?? null] as $element) {
        if ($element === null) {
            continue;
        }
        [$context, $extra] = $element;
        $control = $controls["$context $extra"] ??= render(markup($context, '', $extra));
        if ($control[1] !== []) {
            throw new RuntimeException("The test element for $name warns: ".implode('; ', $control[1]));
        }
        $trial = trial($name, $values[$name], $context, $extra, $control[0]);
        if ($accepted === [] || distinctPictures($trial[0]) > distinctPictures($accepted)) {
            [$accepted, $ignored] = $trial;
        }
    }
    if ($name === 'vertical-align') {
        // Table cells and text take different values: a value is used if it moves either of them.
        [$cell] = trial($name, $values[$name], 'td', '', '');
        $moved = array_filter($cell, static fn (array $one): bool => $one['pdf'] !== $cell[0]['pdf']);
        $used = [...array_column($accepted, 'value'), ...array_column($moved, 'value')];
        $accepted = array_values(array_filter($cell, static fn (array $one): bool => in_array($one['value'], $used, true)));
        $ignored = array_values(array_diff($ignored, $used));
    }
    $isUnshown = $accepted !== [] && distinctPictures($accepted) === 1 && ! in_array($name, UNSEEN, true);

    [$passed, $judged] = $tests[$name];
    $lines .= sprintf(
        "| `%s`%s | %s | %s | %s |\n",
        $name,
        $isUnshown ? ' †' : '',
        $accepted === [] ? '-' : implode(', ', array_column($accepted, 'value')),
        $ignored === [] ? '-' : implode(', ', $ignored),
        $judged === 0 ? '-' : "$passed / $judged",
    );
}

$text = <<<'MD'
# CSS support table

Generated by `php tools/css-table.php`. Do not edit.
What Papyrus supports, described by hand: [css-support.md](css-support.md). The browser tests are in [wpt-results.md](wpt-results.md).

Only the values listed here were tried, on a small test element. A value is **accepted** when Papyrus reads it and uses it. That does not mean every detail matches a browser. A value is **ignored** when Papyrus leaves it out, nearly always with a warning; "partly" means that it still changes something, because a part of it is used or another value takes its place. All values and their limits are in [css-support.md](css-support.md).

- Some accepted values act like another one: `blink` in `text-decoration` like `none`; `oblique` like `italic`; `hidden` borders like `none` outside collapsed tables; `anywhere` like `break-word` in `overflow-wrap`; all page breaks, `left`, `right` and `always` too, like `page`; `avoid-page` like `avoid`; `column` breaks like `auto`. The bundled fonts have two weights, so `font-weight` gives normal or bold.
- † The accepted values make no difference on the test element. For `background-attachment` that is right: `scroll` is what always happens. Counters, running elements, breaks, `orphans`, `widows`, `clear` and `line-break` were not compared, because one element cannot show them.
- Every supported property also accepts `inherit`, `initial`, `unset` and `revert`, and `!important`; they are not listed. So does `all`.
- Browser tests: "passed / judged" counts the chosen web-platform-tests that use the property in their source or in their reference, of those that passed or failed. A passed test may be about something else. Unsupported and blank tests are not counted. "-" means none was judged.
- Not in this table: `content`, which is set on pseudo-elements, and screen-only properties such as `cursor`, which are dropped without a warning.

The table is in alphabetical order.

| Property | Accepted | Ignored | Browser tests |
|---|---|---|---|

MD;
$text .= $lines;

if ($check) {
    if (@file_get_contents($file) !== $text) {
        fwrite(STDERR, "docs/css-table.md is out of date: run php tools/css-table.php\n");
        exit(1);
    }
    echo "docs/css-table.md is up to date\n";
    exit(0);
}
file_put_contents($file, $text);
echo 'Wrote docs/css-table.md: '.count($names)." properties\n";

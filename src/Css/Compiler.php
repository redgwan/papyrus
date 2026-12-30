<?php

declare(strict_types=1);

namespace Papyrus\Css;

use Papyrus\Budget;
use Papyrus\Diagnostics\Warnings;

/**
 * Turns declarations into longhand entries. Bad values are dropped here, so that an earlier
 * declaration in the cascade takes their place.
 *
 * @phpstan-import-type Entry from CompiledRule
 */
final class Compiler
{
    /** Memory for each token of a value while it is split into parts and computed, at most */
    public const int TOKEN_BYTES = 600;

    private const string KEYWORDS = '/^(?:inherit|initial|unset|revert|revert-layer)$/';

    /** Interactive properties, which mean nothing on paper. */
    private const string SILENT = '/^(?:-(?!x-lang$)|cursor$|transition|animation|outline|user-select$|pointer-events$|scroll-|will-change$)/';

    /** @var array<string, true> Properties that others read, such as those of SVG, without the ones known here */
    public array $silent = [];

    public function __construct(private readonly Warnings $warnings)
    {
    }

    /** @param list<Declaration> $declarations */
    public function rule(array $declarations, int $origin, int $layer = 0, int $layers = 0, int $order = 0): CompiledRule
    {
        $normal = [];
        $important = [];
        foreach ($declarations as $declaration) {
            Budget::check();
            Budget::need(count($declaration->value) * self::TOKEN_BYTES);
            foreach ($this->declaration($declaration) as $name => $entry) {
                // Taken out first, so that the order is that of the declarations that count.
                if ($declaration->important) {
                    unset($important[$name]);
                    $important[$name] = $entry;
                } else {
                    unset($normal[$name]);
                    $normal[$name] = $entry;
                }
            }
        }
        // Bits: origin 61, layer 50-60, specificity 20-49, order 0-19.
        return new CompiledRule(
            $normal,
            $important,
            $origin,
            ($origin << 61) | ($layer << 50) | $order,
            ((1 - $origin) << 61) | (($layers - $layer) << 50) | $order,
        );
    }

    public static function isKeyword(?string $keyword): bool
    {
        return $keyword !== null && preg_match(self::KEYWORDS, $keyword) === 1;
    }

    /** @return array<string, Entry> */
    private function declaration(Declaration $declaration): array
    {
        $name = $declaration->name;
        $value = $declaration->value;
        // Custom properties start with "-" like vendor prefixes, but are not silent.
        if (Values::keyword($value) === 'revert-layer' && (str_starts_with($name, '--') || preg_match(self::SILENT, $name) !== 1)) {
            $this->warnings->add("Ignored unsupported value \"revert-layer\" for \"$name\"");

            return [];
        }
        if (str_starts_with($name, '--')) {
            return [$name => [$value, null]];
        }
        if (preg_match(self::SILENT, $name) === 1 || isset($this->silent[$name])) {
            return [];
        }
        $longhands = Shorthands::longhands($name);
        // Of "position", only running() and "static" are supported.
        $positioned = $name === 'position' && ! $declaration->hasVar && Values::keyword($value) !== 'static'
            && ! self::isKeyword(Values::keyword($value))
            && ($value[0]->type !== 'function' || $value[0]->value !== 'running');
        if ($positioned || ($longhands === null && ! Properties::has($name))) {
            $this->warnings->add("Ignored unsupported CSS property \"$name\"");

            return [];
        }
        if ($name === 'all' && ! self::isKeyword(Values::keyword($value))) {
            if (! $declaration->hasVar) {
                $this->invalid($name, $value);

                return [];
            }
        }
        if ($declaration->hasVar) {
            return array_fill_keys($longhands ?? [$name], [$value, $name]);
        }
        try {
            $values = $longhands === null ? [$name => $value] : Shorthands::expand($name, $value, $this->warnings);
            $entries = [];
            // A context that satisfies every relative unit; its warnings belong to real elements.
            $check = new PropertyContext(new ValueContext(16, 16, 800, 1000), new Warnings());
            foreach ($values as $longhand => $part) {
                if (! self::isKeyword(Values::keyword($part))) {
                    Properties::compute($longhand, $part, $check);
                }
                $entries[$longhand] = [$part, null];
            }

            return $entries;
        } catch (InvalidValue $e) {
            $this->invalid($name, $value, $e->getMessage());

            return [];
        }
    }

    /** @param list<Token> $value */
    public function invalid(string $name, array $value, string $reason = ''): void
    {
        $text = mb_strimwidth(Tokenizer::serialize($value), 0, 60, '...', 'UTF-8');
        $this->warnings->add("Ignored invalid value for \"$name\": $text".($reason === '' ? '' : " ($reason)"));
    }
}
